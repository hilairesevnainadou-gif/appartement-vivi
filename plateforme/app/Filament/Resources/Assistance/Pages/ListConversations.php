<?php

namespace App\Filament\Resources\Assistance\Pages;

use App\Filament\Resources\Assistance\ConversationResource;
use App\Models\User;
use App\Services\AttributionAssistance;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListConversations extends ListRecords
{
    protected static string $resource = ConversationResource::class;

    public function getSubheading(): ?string
    {
        $attribution = app(AttributionAssistance::class);
        $enLigne = $attribution->agentsEnLigne()->count();
        $designes = $attribution->agents()->count();

        return 'L’assistant automatique répond aux questions courantes ; les autres demandes vont automatiquement à un agent en ligne. '
            .($designes === 0
                ? 'Aucun agent désigné : toute l’équipe est prévenue.'
                : $enLigne.' agent'.($enLigne > 1 ? 's' : '').' en ligne sur '.$designes.'.');
    }

    protected function getHeaderActions(): array
    {
        $u = auth()->user();
        $attribution = app(AttributionAssistance::class);

        return [
            // Agent : se mettre en pause (plus d'attribution automatique) ou redevenir disponible
            Action::make('disponibilite')
                ->visible(fn () => (bool) $u?->agent_assistance)
                ->label(fn () => $u->assistance_disponible ? 'Me mettre en pause' : 'Me rendre disponible')
                ->icon(fn () => $u->assistance_disponible ? Heroicon::OutlinedPauseCircle : Heroicon::OutlinedPlayCircle)
                ->color(fn () => $u->assistance_disponible ? 'gray' : 'primary')
                ->action(function () use ($u, $attribution) {
                    $u->forceFill(['assistance_disponible' => ! $u->assistance_disponible, 'vu_admin_le' => now()])->saveQuietly();
                    if ($u->assistance_disponible) {
                        $n = $attribution->distribuerEnAttente();
                        Notification::make()->title('Vous êtes disponible'.($n ? ' : '.$n.' demande(s) en attente vous ont été attribuées' : ''))->success()->send();
                    } else {
                        Notification::make()->title('Vous êtes en pause : aucune nouvelle demande ne vous sera attribuée')->send();
                    }
                }),

            // Administrateur : choisir les membres de l'équipe qui répondent à l'assistance
            Action::make('agents')->label('Agents d’assistance')->icon(Heroicon::OutlinedUserGroup)->color('primary')
                ->visible(fn () => ConversationResource::estAdministrateur())
                ->modalHeading('Agents d’assistance')
                ->modalDescription('Les demandes transmises à l’équipe sont attribuées automatiquement à l’agent en ligne qui en a le moins en cours. '
                    .'Seuls les membres ayant un rôle de l’administration peuvent être désignés.')
                ->modalSubmitActionLabel('Enregistrer')
                ->schema(fn () => [
                    CheckboxList::make('agents')->label('Membres de l’équipe')->bulkToggleable()
                        ->options($attribution->eligibles()->mapWithKeys(fn (User $m) => [$m->id => $m->name])->all())
                        ->descriptions($attribution->eligibles()->mapWithKeys(fn (User $m) => [$m->id => collect([
                            $m->getRoleNames()->map(fn ($r) => ucfirst(str_replace('_', ' ', $r)))->implode(', '),
                            $m->agent_assistance ? ($attribution->estEnLigne($m) ? 'en ligne' : ($m->assistance_disponible ? 'hors ligne' : 'en pause')) : null,
                        ])->filter()->implode(' · ')])->all())
                        ->noSearchResultsMessage('Aucun membre')
                        ->helperText('Un agent est « en ligne » quand il a utilisé l’administration dans les 5 dernières minutes.'),
                ])
                ->fillForm(fn () => ['agents' => $attribution->agents()->pluck('id')->all()])
                ->action(function (array $data) use ($attribution) {
                    $attribution->designer($data['agents'] ?? []);
                    $attribution->distribuerEnAttente();
                    Notification::make()->title('Agents d’assistance enregistrés')->success()->send();
                }),
        ];
    }
}
