<?php

namespace App\Filament\Resources\Assistance;

use App\Enums\Role;
use App\Filament\Concerns\AccesParRole;
use App\Filament\Resources\Assistance\Pages\ListConversations;
use App\Filament\Resources\Assistance\Pages\VoirConversation;
use App\Models\ConversationAssistance;
use App\Models\MessageAssistance;
use App\Models\User;
use App\Services\AttributionAssistance;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Assistance : conversations des clients et des propriétaires (site et application) ; l'équipe répond ici. */
class ConversationResource extends Resource
{
    use AccesParRole;

    protected static ?string $model = ConversationAssistance::class;

    protected static ?string $slug = 'assistance';

    protected static ?string $modelLabel = 'conversation';

    protected static ?string $pluralModelLabel = 'Assistance';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $navigationLabel = 'Assistance';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?int $navigationSort = 2;

    protected static array $rolesLecture = [Role::Administrateur];

    protected static array $rolesEcriture = [Role::Administrateur];

    protected static array $actionsInterdites = ['create', 'update', 'delete', 'deleteAny'];

    public static function couleur(string $statut): string
    {
        return match ($statut) { ConversationAssistance::EQUIPE => 'warning', ConversationAssistance::RESOLUE => 'success', default => 'gray' };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['utilisateur', 'dernierMessage', 'agent']))
            ->defaultSort('dernier_message_le', 'desc')
            ->poll('15s')
            ->recordUrl(fn (ConversationAssistance $r) => static::getUrl('view', ['record' => $r]))
            ->columns([
                TextColumn::make('utilisateur.name')->label('Personne')->weight('semibold')->searchable()
                    ->description(fn (ConversationAssistance $r) => $r->profil === 'proprietaire' ? 'Propriétaire' : 'Client'),
                TextColumn::make('statut')->label('État')->badge()
                    ->formatStateUsing(fn (string $state) => ConversationAssistance::STATUTS[$state] ?? $state)
                    ->color(fn (string $state) => static::couleur($state)),
                TextColumn::make('apercu')->label('Dernier message')->wrap()
                    ->getStateUsing(fn (ConversationAssistance $r) => $r->dernierMessage
                        ? ($r->dernierMessage->auteur === MessageAssistance::UTILISATEUR ? '' : '↳ ').Str::limit($r->dernierMessage->texte, 120)
                        : null)
                    ->visibleFrom('md'),
                TextColumn::make('agent.name')->label('Agent')->visibleFrom('lg')
                    ->placeholder(fn (ConversationAssistance $r) => $r->statut === ConversationAssistance::EQUIPE ? 'En attente d’un agent' : '—')
                    ->description(fn (ConversationAssistance $r) => $r->agent ? (app(AttributionAssistance::class)->estEnLigne($r->agent) ? 'En ligne' : 'Hors ligne') : null)
                    ->icon(fn (ConversationAssistance $r) => $r->agent ? 'heroicon-m-user-circle' : null),
                TextColumn::make('dernier_message_le')->label('Dernière activité')->dateTime('d/m/Y H:i')->sortable()
                    ->description(fn (ConversationAssistance $r) => $r->dernier_message_le?->diffForHumans()),
            ])
            ->filters([
                SelectFilter::make('statut')->label('État')->options(ConversationAssistance::STATUTS)->default(ConversationAssistance::EQUIPE),
                SelectFilter::make('profil')->label('Profil')->options(['client' => 'Client', 'proprietaire' => 'Propriétaire']),
                SelectFilter::make('attribution')->label('Attribution')
                    ->options(['miennes' => 'Mes conversations', 'sans_agent' => 'Sans agent'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'miennes' => $query->where('agent_id', auth()->id()),
                        'sans_agent' => $query->whereNull('agent_id'),
                        default => $query,
                    }),
            ])
            ->recordActions([
                Action::make('ouvrir')->label('Ouvrir')->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->url(fn (ConversationAssistance $r) => static::getUrl('view', ['record' => $r])),
                static::actionPrendre(),
                static::actionAttribuer(),
            ])
            ->emptyStateHeading('Aucune conversation')
            ->emptyStateDescription('Les demandes transmises par l’assistant automatique apparaissent ici.')
            ->emptyStateIcon(Heroicon::OutlinedChatBubbleLeftRight);
    }

    public static function estAdministrateur(): bool
    {
        return (bool) auth()->user()?->hasRole(Role::Administrateur->value);
    }

    /** Agent d'assistance : prend une conversation en attente (ou celle d'un collègue absent). */
    public static function actionPrendre(): Action
    {
        return Action::make('prendre')->label('Prendre en charge')->icon(Heroicon::OutlinedHandRaised)->color('primary')
            ->visible(fn (ConversationAssistance $record) => $record->statut !== ConversationAssistance::RESOLUE
                && $record->agent_id !== auth()->id() && (bool) auth()->user()?->agent_assistance && static::peutEcrire())
            ->requiresConfirmation(fn (ConversationAssistance $record) => $record->agent_id !== null)
            ->modalHeading('Prendre cette conversation ?')
            ->modalDescription(fn (ConversationAssistance $record) => $record->agent ? 'Elle est attribuée à '.$record->agent->name.'.' : null)
            ->action(function (ConversationAssistance $record) {
                app(AttributionAssistance::class)->attribuer($record, auth()->user(), auth()->user());
                Notification::make()->title('Conversation prise en charge')->success()->send();
            });
    }

    /** Administrateur : attribue ou réattribue une conversation à un agent d'assistance. */
    public static function actionAttribuer(): Action
    {
        return Action::make('attribuer')->label(fn (ConversationAssistance $record) => $record->agent_id ? 'Réattribuer' : 'Attribuer')
            ->icon(Heroicon::OutlinedUserPlus)->color('gray')
            ->visible(fn (ConversationAssistance $record) => static::estAdministrateur() && $record->statut !== ConversationAssistance::RESOLUE)
            ->modalHeading('Attribuer la conversation')
            ->modalDescription('L’agent choisi est prévenu dans sa cloche. Entre parenthèses : conversations déjà en cours.')
            ->schema(fn () => [
                Select::make('agent_id')->label('Agent d’assistance')->required()->native(false)
                    ->options(static::optionsAgents())
                    ->helperText(static::optionsAgents() === [] ? 'Aucun agent désigné : utilisez « Agents d’assistance » en haut de la liste.' : null),
            ])
            ->fillForm(fn (ConversationAssistance $record) => ['agent_id' => $record->agent_id])
            ->action(function (ConversationAssistance $record, array $data) {
                $agent = User::findOrFail($data['agent_id']);
                app(AttributionAssistance::class)->attribuer($record, $agent, auth()->user());
                Notification::make()->title('Conversation attribuée à '.$agent->name)->success()->send();
            });
    }

    /** @return array<int, string> agents désignés : « Nom · en ligne (2) » */
    public static function optionsAgents(): array
    {
        $attribution = app(AttributionAssistance::class);

        return $attribution->agents()->orderBy('name')->get()
            ->mapWithKeys(fn (User $u) => [$u->id => $u->name.' · '.($attribution->estEnLigne($u) ? 'en ligne' : ($u->assistance_disponible ? 'hors ligne' : 'en pause')).' ('.$u->charge.')'])
            ->all();
    }

    public static function getNavigationBadge(): ?string
    {
        $n = ConversationAssistance::attendEquipe()->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Conversations qui attendent un conseiller';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListConversations::route('/'),
            'view' => VoirConversation::route('/{record}'),
        ];
    }
}
