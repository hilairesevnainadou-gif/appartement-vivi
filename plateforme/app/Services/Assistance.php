<?php

namespace App\Services;

use App\Models\ConversationAssistance;
use App\Models\MessageAssistance;
use App\Models\User;
use App\Notifications\NotificationEquipe;
use App\Notifications\ReponseAssistance;
use App\Support\PieceJointe;
use App\Support\Equipe;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Assistance intégrée (site et application) : une conversation ouverte par personne.
 *  1. l'assistant automatique (AssistantVivi) répond aux questions courantes ;
 *  2. sur demande, ou après deux questions sans réponse, la conversation passe à l'équipe VIVI (administration) ;
 *  3. le conseiller répond depuis l'administration ; la personne est prévenue (notification, push, email) ;
 *  4. résolue, la conversation est close ; un nouveau message en ouvre une autre.
 */
class Assistance
{
    public const LONGUEUR_MAX = 2000;

    private const SANS_REPONSE = 'Je n’ai pas de réponse sûre';

    public function __construct(private readonly AssistantVivi $assistant, private readonly AttributionAssistance $attribution) {}

    /** Conversation en cours de la personne, créée avec le message d'accueil si besoin. */
    public function conversation(User $u): ConversationAssistance
    {
        $c = ConversationAssistance::where('user_id', $u->id)->where('statut', '!=', ConversationAssistance::RESOLUE)->latest('id')->first();
        if ($c) {
            return $c;
        }

        $c = ConversationAssistance::create([
            'user_id' => $u->id,
            'statut' => ConversationAssistance::ASSISTANT,
            'profil' => $u->estProprietaireOuGestionnaire() ? 'proprietaire' : 'client',
            'dernier_message_le' => now(),
        ]);
        $accueil = $this->assistant->accueil($u);
        $this->ajouter($c, MessageAssistance::ASSISTANT, $accueil['texte'], $accueil['suggestions']);

        return $c;
    }

    /**
     * Message de la personne ; renvoie les nouveaux messages (le sien et la réponse éventuelle de l'assistant).
     *
     * @return Collection<int, MessageAssistance>
     */
    public function envoyer(User $u, string $texte, ?UploadedFile $fichier = null): Collection
    {
        $texte = trim($texte);
        $c = $this->conversation($u);
        $nouveaux = collect([$this->ajouter($c, MessageAssistance::UTILISATEUR, $texte, null, $u, $fichier)]);
        $c->forceFill(['lu_utilisateur_le' => now()])->save();

        if ($c->avecEquipe()) {
            $this->prevenirEquipe($c, $texte !== '' ? $texte : 'Fichier : '.$fichier?->getClientOriginalName());

            return $nouveaux;
        }

        // Fichier seul : l'assistant ne lit pas les fichiers, il propose un conseiller
        if ($texte === '') {
            $nouveaux->push($this->ajouter($c, MessageAssistance::ASSISTANT,
                'J’ai bien reçu votre fichier. Je ne peux pas l’ouvrir moi-même : un conseiller de l’équipe VIVI pourra le consulter. Dites-moi ce dont vous avez besoin, ou demandez un conseiller.',
                [AssistantVivi::CONSEILLER]));

            return $nouveaux;
        }

        $r = $this->assistant->repondre($texte, $u);
        $dejaIncompris = ! $r['compris'] && str_starts_with((string) $c->messages()->where('auteur', MessageAssistance::ASSISTANT)->reorder('id', 'desc')->value('texte'), self::SANS_REPONSE);

        if ($r['equipe'] || $dejaIncompris) {
            $nouveaux->push($this->passerAEquipe($c, $dejaIncompris
                ? 'Je n’ai toujours pas la réponse : je transmets votre question à l’équipe VIVI. Un conseiller vous répond ici, et vous serez prévenu par notification.'
                : $r['texte']));
        } else {
            $nouveaux->push($this->ajouter($c, MessageAssistance::ASSISTANT, $r['texte'], $r['suggestions']));
        }

        return $nouveaux;
    }

    /**
     * La conversation passe à l'équipe : elle est attribuée à l'agent en ligne le moins chargé (AttributionAssistance).
     * Sans agent en ligne, elle attend le premier qui se connecte ; toute l'équipe concernée est prévenue.
     */
    public function passerAEquipe(ConversationAssistance $c, ?string $texte = null): MessageAssistance
    {
        $c->forceFill(['statut' => ConversationAssistance::EQUIPE, 'equipe_demandee_le' => now()])->save();
        $agent = $c->agent_id && $c->agent?->agent_assistance && $c->agent->actif ? $c->agent : $this->attribution->attribuerAuto($c);

        $debut = $texte && str_starts_with($texte, 'Je n’ai toujours pas') ? 'Je n’ai toujours pas la réponse. ' : '';
        $message = $this->ajouter($c, MessageAssistance::ASSISTANT, $agent
            ? $debut.$agent->prenom().', de l’équipe VIVI, prend votre demande : la réponse arrive ici, et vous serez prévenu par notification.'
            : $debut.'Je transmets votre demande à l’équipe VIVI. Aucun conseiller n’est en ligne pour le moment : le premier disponible vous répond ici, et vous serez prévenu par notification.');

        if (! $agent) {
            $this->prevenirEquipe($c, (string) $c->messages()->where('auteur', MessageAssistance::UTILISATEUR)->reorder('id', 'desc')->value('texte'), nouvelle: true);
        }

        return $message;
    }

    /** Réponse d'un conseiller depuis l'administration. */
    public function repondreEquipe(ConversationAssistance $c, User $agent, string $texte, ?UploadedFile $fichier = null): MessageAssistance
    {
        $message = $this->ajouter($c, MessageAssistance::EQUIPE, $texte, null, $agent, $fichier);
        $c->forceFill(['statut' => ConversationAssistance::EQUIPE, 'agent_id' => $agent->id, 'lu_equipe_le' => now()])->save();
        $c->utilisateur?->notify(new ReponseAssistance($message));

        return $message;
    }

    /** Conversation terminée : un message le signale à la personne. */
    public function resoudre(ConversationAssistance $c, ?User $agent = null): void
    {
        $this->ajouter($c, MessageAssistance::ASSISTANT,
            'Cette conversation est close'.($agent ? ' par l’équipe VIVI' : '').'. Besoin d’autre chose ? Écrivez simplement un nouveau message.');
        $c->forceFill(['statut' => ConversationAssistance::RESOLUE, 'lu_equipe_le' => now()])->save();
    }

    /** La personne a lu ses messages (ouverture de l'écran). */
    public function marquerLu(ConversationAssistance $c): void
    {
        $c->forceFill(['lu_utilisateur_le' => now()])->save();
    }

    public function ajouter(ConversationAssistance $c, string $auteur, string $texte, ?array $suggestions = null, ?User $par = null, ?UploadedFile $fichier = null): MessageAssistance
    {
        $message = $c->messages()->create([
            'auteur' => $auteur,
            'auteur_id' => $par?->id,
            'texte' => Str::limit(trim($texte), self::LONGUEUR_MAX, ''),
            'suggestions' => $suggestions ?: null,
        ] + ($fichier ? PieceJointe::ranger($fichier, 'assistance/'.$c->id) : []));
        $c->forceFill(['dernier_message_le' => now()])->save();

        return $message;
    }

    /**
     * Nouveau message ou nouvelle demande : l'agent attribué est prévenu dans sa cloche ; sans agent, les administrateurs
     * et les rôles ayant « assistance.voir ». Une alerte par conversation toutes les 10 minutes au plus.
     */
    private function prevenirEquipe(ConversationAssistance $c, string $texte, bool $nouvelle = false): void
    {
        if (! $nouvelle && $c->messages()->where('auteur', MessageAssistance::UTILISATEUR)->where('created_at', '>', now()->subMinutes(10))->count() > 1) {
            return;
        }
        $titre = ($nouvelle ? 'Demande d’assistance : ' : 'Nouveau message : ').($c->utilisateur?->name ?? 'un utilisateur');
        $url = \App\Filament\Resources\Assistance\ConversationResource::getUrl('view', ['record' => $c], panel: 'admin');

        if ($c->agent?->actif) {
            try {
                $c->agent->notify(new NotificationEquipe($titre, Str::limit($texte, 140), $url, 'heroicon-o-chat-bubble-left-right', 'warning', 'Répondre'));
            } catch (Throwable $e) {
                report($e);
            }

            return;
        }
        Equipe::prevenir('assistance.voir', $titre, Str::limit($texte, 140), $url, 'heroicon-o-chat-bubble-left-right', 'warning', 'Répondre');
    }
}
