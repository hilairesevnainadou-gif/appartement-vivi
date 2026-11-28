<?php

namespace App\Filament\Resources\Assistance\Pages;

use App\Filament\Resources\Assistance\ConversationResource;
use App\Models\ConversationAssistance;
use App\Services\Assistance;
use App\Support\PieceJointe;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\WithFileUploads;

/** Fil d'une conversation d'assistance et réponse du conseiller. */
class VoirConversation extends Page
{
    use InteractsWithRecord, WithFileUploads;

    protected static string $resource = ConversationResource::class;

    protected string $view = 'filament.pages.conversation-assistance';

    public string $reponse = '';

    /** Fichier joint à la réponse (Livewire). */
    public $fichier = null;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->getRecord()->forceFill(['lu_equipe_le' => now()])->save();
    }

    public function getTitle(): string|Htmlable
    {
        return 'Conversation d’assistance';
    }

    protected function getViewData(): array
    {
        return [
            'conversation' => $this->getRecord(),
            'messages' => $this->getRecord()->messages()->with('auteurCompte')->get(),
            'peutRepondre' => auth()->user()?->can('assistance.gerer') && $this->getRecord()->statut !== ConversationAssistance::RESOLUE,
        ];
    }

    public function repondre(): void
    {
        abort_unless(auth()->user()?->can('assistance.gerer'), 403);
        $this->validate([
            'reponse' => ['required_without:fichier', 'nullable', 'string', 'max:'.Assistance::LONGUEUR_MAX],
            'fichier' => PieceJointe::regles(),
        ], [], ['reponse' => 'réponse', 'fichier' => 'fichier']);

        app(Assistance::class)->repondreEquipe($this->getRecord(), auth()->user(), trim($this->reponse), $this->fichier);
        $this->reponse = '';
        $this->fichier = null;
        $this->getRecord()->refresh();
        Notification::make()->title('Réponse envoyée : la personne est prévenue')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        $gerer = fn () => (bool) auth()->user()?->can('assistance.gerer');

        return [
            ConversationResource::actionPrendre()->after(fn () => $this->getRecord()->refresh()),
            ConversationResource::actionAttribuer()->after(fn () => $this->getRecord()->refresh()),
            Action::make('resoudre')->label('Marquer résolue')->icon(Heroicon::OutlinedCheckCircle)->color('primary')
                ->visible(fn () => $gerer() && $this->getRecord()->statut !== ConversationAssistance::RESOLUE)
                ->requiresConfirmation()->modalHeading('Clore cette conversation ?')
                ->modalDescription('La personne voit que la conversation est close ; un nouveau message ouvrira une autre conversation.')
                ->action(function () {
                    app(Assistance::class)->resoudre($this->getRecord(), auth()->user());
                    Notification::make()->title('Conversation close')->success()->send();
                    $this->redirect(ConversationResource::getUrl('index'));
                }),
            Action::make('assistant')->label('Rendre à l’assistant')->icon(Heroicon::OutlinedSparkles)->color('gray')
                ->visible(fn () => $gerer() && $this->getRecord()->statut === ConversationAssistance::EQUIPE)
                ->requiresConfirmation()->modalHeading('Rendre la conversation à l’assistant automatique ?')
                ->modalDescription('Les prochains messages recevront de nouveau une réponse automatique.')
                ->action(function () {
                    $this->getRecord()->forceFill(['statut' => ConversationAssistance::ASSISTANT])->save();
                    Notification::make()->title('Conversation rendue à l’assistant')->success()->send();
                }),
        ];
    }
}
