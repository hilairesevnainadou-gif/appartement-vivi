<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\MessagerieInterne;
use App\Support\PieceJointe;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use UnitEnum;

/**
 * Messagerie interne de l'équipe : la liste des collègues à gauche, la discussion à droite.
 * Toute l'équipe lit ses messages ; écrire demande la permission « messagerie.ecrire ».
 */
class Messagerie extends Page
{
    use WithFileUploads;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleOvalLeftEllipsis;

    protected static ?string $navigationLabel = 'Messagerie interne';

    protected static ?string $title = 'Messagerie interne';

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 0;

    protected string $view = 'filament.pages.messagerie';

    /** Collègue de la discussion ouverte (dans l'adresse : ?avec=12). */
    #[Url]
    public ?int $avec = null;

    public string $texte = '';

    public string $recherche = '';

    /** Fichier joint au prochain message (Livewire). */
    public $fichier = null;

    public static function getNavigationBadge(): ?string
    {
        $u = auth()->user();
        $n = $u ? app(MessagerieInterne::class)->nonLus($u) : 0;

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Messages non lus';
    }

    public function getSubheading(): ?string
    {
        return app(MessagerieInterne::class)->peutEcrire(auth()->user())
            ? 'Échangez avec vos collègues de l’équipe VIVI. Ils sont prévenus dans leur cloche.'
            : 'Vous pouvez lire les messages de vos collègues. Pour leur écrire, demandez la permission « Écrire aux collègues » à un administrateur.';
    }

    public function ouvrir(int $id): void
    {
        $this->avec = $id;
        $this->texte = '';
        $this->fichier = null;
        $this->resetErrorBag();
    }

    public function envoyer(): void
    {
        $this->validate([
            'texte' => ['required_without:fichier', 'nullable', 'string', 'max:'.MessagerieInterne::LONGUEUR_MAX],
            'fichier' => PieceJointe::regles(),
        ], [], ['texte' => 'message', 'fichier' => 'fichier']);
        $destinataire = User::find($this->avec);
        if (! $destinataire) {
            return;
        }
        try {
            app(MessagerieInterne::class)->envoyer(auth()->user(), $destinataire, (string) $this->texte, $this->fichier);
            $this->texte = '';
            $this->fichier = null;
        } catch (AuthorizationException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    protected function getViewData(): array
    {
        $service = app(MessagerieInterne::class);
        $moi = auth()->user();
        $collegue = $this->avec ? $service->membres()->firstWhere('id', $this->avec) : null;
        if ($collegue) {
            $service->marquerLus($moi, $collegue->id);   // ouverte = lue (aussi à chaque rafraîchissement)
        }

        $contacts = $service->contacts($moi);
        if ($this->recherche !== '') {
            $contacts = $contacts->filter(fn ($c) => str_contains(mb_strtolower($c['membre']->name), mb_strtolower($this->recherche)))->values();
        }

        return [
            'moi' => $moi,
            'contacts' => $contacts,
            'collegue' => $collegue,
            'messages' => $collegue ? $service->fil($moi, $collegue->id) : collect(),
            'peutEcrire' => $service->peutEcrire($moi),
        ];
    }

    public static function enLigne(?User $u): bool
    {
        return (bool) $u?->vu_admin_le?->gte(now()->subMinutes(5));
    }
}
