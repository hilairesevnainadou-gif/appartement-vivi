<?php

namespace App\Services;

use App\Enums\Role;
use App\Filament\Pages\Messagerie;
use App\Models\MessageInterne;
use App\Models\User;
use App\Notifications\NotificationEquipe;
use App\Support\PieceJointe;
use App\Support\Permissions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Messagerie interne de l'équipe VIVI (administration).
 *  - Les membres de l'équipe sont les comptes actifs qui ont accès à l'administration.
 *  - Écrire à un collègue demande la permission « messagerie.ecrire » (Administration › Rôles et permissions) ;
 *    sans elle, on lit ses messages reçus sans pouvoir répondre.
 *  - Le destinataire est prévenu dans sa cloche (une alerte par collègue tant qu'il n'a pas lu).
 */
class MessagerieInterne
{
    public const PERMISSION = 'messagerie.ecrire';

    public const LONGUEUR_MAX = 4000;

    /** @return Collection<int, User> membres de l'équipe (accès à l'administration), triés par nom */
    public function membres(): Collection
    {
        $roles = Role::equipeVivi();   // noms des rôles (administrateur, caissière)

        return User::where('actif', true)
            ->where(fn (Builder $q) => $q->whereHas('roles', fn (Builder $r) => $r->whereIn('name', $roles))
                ->orWhereHas('roles.permissions', fn (Builder $p) => $p->where('name', Permissions::ACCES_ADMINISTRATION))
                ->orWhereHas('permissions', fn (Builder $p) => $p->where('name', Permissions::ACCES_ADMINISTRATION)))
            ->with('roles')->orderBy('name')->get();
    }

    public function peutEcrire(?User $u): bool
    {
        return (bool) $u?->can(self::PERMISSION);
    }

    public function envoyer(User $de, User $a, string $texte, ?UploadedFile $fichier = null): MessageInterne
    {
        $texte = trim($texte);
        if (! $this->peutEcrire($de)) {
            throw new AuthorizationException('Vous n’avez pas la permission d’écrire à vos collègues.');
        }
        if ($de->id === $a->id || ! $this->membres()->contains('id', $a->id)) {
            throw new AuthorizationException('Ce destinataire ne fait pas partie de l’équipe.');
        }
        if ($texte === '' && ! $fichier) {
            throw new \InvalidArgumentException('Le message est vide.');
        }

        // Une seule alerte tant que le destinataire n'a pas lu les messages précédents de ce collègue
        $dejaAlerte = MessageInterne::where('expediteur_id', $de->id)->where('destinataire_id', $a->id)->whereNull('lu_le')->exists();

        $message = MessageInterne::create([
            'expediteur_id' => $de->id,
            'destinataire_id' => $a->id,
            'texte' => Str::limit($texte, self::LONGUEUR_MAX, ''),
        ] + ($fichier ? PieceJointe::ranger($fichier, 'messagerie') : []));

        if (! $dejaAlerte) {
            try {
                $a->notify(new NotificationEquipe('Message de '.$de->name, ($texte !== '' ? Str::limit($texte, 140) : 'Fichier : '.$message->fichier_nom),
                    Messagerie::getUrl(['avec' => $de->id], panel: 'admin'), 'heroicon-o-chat-bubble-oval-left-ellipsis', 'primary', 'Lire'));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $message;
    }

    /** Fil entre deux membres (les plus récents, dans l'ordre chronologique). */
    public function fil(User $moi, int $avec, int $limite = 200): Collection
    {
        return MessageInterne::entre($moi->id, $avec)->latest('id')->limit($limite)->get()->reverse()->values();
    }

    public function marquerLus(User $moi, int $de): void
    {
        MessageInterne::where('expediteur_id', $de)->where('destinataire_id', $moi->id)->whereNull('lu_le')->update(['lu_le' => now()]);
    }

    public function nonLus(User $moi): int
    {
        return MessageInterne::where('destinataire_id', $moi->id)->whereNull('lu_le')->count();
    }

    /**
     * Collègues avec le dernier message échangé et le nombre de non lus, les conversations récentes d'abord.
     *
     * @return Collection<int, array{membre: User, dernier: ?MessageInterne, non_lus: int}>
     */
    public function contacts(User $moi): Collection
    {
        $nonLus = MessageInterne::where('destinataire_id', $moi->id)->whereNull('lu_le')
            ->selectRaw('expediteur_id, count(*) as n')->groupBy('expediteur_id')->pluck('n', 'expediteur_id');

        $derniers = MessageInterne::where('expediteur_id', $moi->id)->orWhere('destinataire_id', $moi->id)
            ->latest('id')->limit(500)->get()
            ->unique(fn (MessageInterne $m) => $m->expediteur_id === $moi->id ? $m->destinataire_id : $m->expediteur_id)
            ->keyBy(fn (MessageInterne $m) => $m->expediteur_id === $moi->id ? $m->destinataire_id : $m->expediteur_id);

        return $this->membres()->reject(fn (User $u) => $u->id === $moi->id)
            ->map(fn (User $u) => ['membre' => $u, 'dernier' => $derniers->get($u->id), 'non_lus' => (int) ($nonLus[$u->id] ?? 0)])
            ->sortBy([
                fn ($a, $b) => ($b['dernier']?->id ?? 0) <=> ($a['dernier']?->id ?? 0),
                fn ($a, $b) => strcasecmp($a['membre']->name, $b['membre']->name),
            ])
            ->values();
    }
}
