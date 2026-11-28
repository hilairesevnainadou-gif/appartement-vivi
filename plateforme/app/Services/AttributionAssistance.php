<?php

namespace App\Services;

use App\Enums\Role;
use App\Filament\Resources\Assistance\ConversationResource;
use App\Models\ConversationAssistance;
use App\Models\User;
use App\Notifications\NotificationEquipe;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Attribution des demandes d'assistance aux agents.
 *
 *  - L'administrateur désigne les agents d'assistance (membres de l'équipe qui ont accès à l'administration).
 *  - Un agent est « en ligne » s'il est disponible et actif dans l'administration depuis moins de 5 minutes.
 *  - Une demande transmise à l'équipe va à l'agent en ligne qui a le moins de conversations en cours
 *    (à égalité : celui qui en a reçu une le moins récemment). Il est prévenu dans sa cloche.
 *  - Sans agent en ligne, la demande attend : elle est attribuée au premier agent qui se connecte ;
 *    entre-temps, toute l'équipe concernée est prévenue.
 *  - L'administrateur peut attribuer ou réattribuer une conversation à la main.
 */
class AttributionAssistance
{
    public const EN_LIGNE_MINUTES = 5;

    /** Agents désignés, avec le nombre de conversations en cours (charge). */
    public function agents(): Builder
    {
        return User::query()->where('agent_assistance', true)->where('actif', true)
            ->withCount(['conversationsAssistanceEnCours as charge']);
    }

    /** @return Collection<int, User> agents en ligne, du moins chargé au plus chargé */
    public function agentsEnLigne(): Collection
    {
        return $this->agents()
            ->where('assistance_disponible', true)
            ->where('vu_admin_le', '>=', now()->subMinutes(self::EN_LIGNE_MINUTES))
            ->get()
            ->sortBy(fn (User $u) => [$u->charge, $this->derniereAttribution($u)])
            ->values();
    }

    public function estEnLigne(User $u): bool
    {
        return $u->agent_assistance && $u->assistance_disponible && $u->vu_admin_le?->gte(now()->subMinutes(self::EN_LIGNE_MINUTES));
    }

    /** Attribue à l'agent en ligne le moins chargé ; null si personne n'est en ligne. */
    public function attribuerAuto(ConversationAssistance $c): ?User
    {
        $agent = $this->agentsEnLigne()->first();

        return $agent ? $this->attribuer($c, $agent) : null;
    }

    /** Attribution (automatique ou par l'administrateur) : l'agent est prévenu dans sa cloche. */
    public function attribuer(ConversationAssistance $c, User $agent, ?User $par = null): User
    {
        $c->forceFill(['agent_id' => $agent->id, 'attribuee_le' => now()])->save();

        if (! $par || $par->id !== $agent->id) {
            $this->prevenir($agent, 'Conversation attribuée : '.($c->utilisateur?->name ?? 'un utilisateur'),
                ($par ? 'Attribuée par '.$par->prenom().'. ' : '').Str::limit((string) $c->messages()->where('auteur', 'utilisateur')->reorder('id', 'desc')->value('texte'), 120),
                $c);
        }

        return $agent;
    }

    /** Demandes en attente sans agent : réparties entre les agents en ligne (appelé quand un agent se connecte). */
    public function distribuerEnAttente(): int
    {
        $n = 0;
        $attente = ConversationAssistance::attendEquipe()->whereNull('agent_id')->oldest('equipe_demandee_le')->limit(20)->get();
        foreach ($attente as $c) {
            if (! $this->attribuerAuto($c)) {
                break;
            }
            $n++;
        }

        return $n;
    }

    /**
     * Désigne les agents d'assistance (écran de l'administrateur). Ils reçoivent la permission de répondre ;
     * un agent retiré la perd (sauf si son rôle la lui donne déjà).
     *
     * @param  list<int>  $ids
     */
    public function designer(array $ids): void
    {
        Permissions::synchroniser();
        $eligibles = $this->eligibles()->keyBy('id');
        $ids = collect($ids)->map(fn ($id) => (int) $id)->filter(fn ($id) => $eligibles->has($id));

        foreach ($eligibles as $u) {
            $designe = $ids->contains($u->id);
            if ($designe === (bool) $u->agent_assistance) {
                continue;
            }
            $u->forceFill(['agent_assistance' => $designe])->save();
            $designe ? $u->givePermissionTo(['assistance.voir', 'assistance.gerer']) : $u->revokePermissionTo(['assistance.voir', 'assistance.gerer']);
        }
    }

    /** Membres de l'équipe qui peuvent devenir agents : comptes actifs ayant un rôle de l'administration. */
    public function eligibles(): Collection
    {
        $rolesSite = array_map(fn (Role $r) => $r->value, Permissions::ROLES_DU_SITE);

        return User::where('actif', true)
            ->whereHas('roles', fn (Builder $q) => $q->whereNotIn('name', $rolesSite))
            ->with(['roles', 'permissions'])->orderBy('name')->get();
    }

    private function derniereAttribution(User $u): int
    {
        $date = ConversationAssistance::where('agent_id', $u->id)->max('attribuee_le');

        return $date ? (int) strtotime((string) $date) : 0;
    }

    private function prevenir(User $agent, string $titre, string $texte, ConversationAssistance $c): void
    {
        try {
            $agent->notify(new NotificationEquipe($titre, $texte,
                ConversationResource::getUrl('view', ['record' => $c], panel: 'admin'),
                'heroicon-o-chat-bubble-left-right', 'warning', 'Répondre'));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
