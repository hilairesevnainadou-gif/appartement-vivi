<?php

namespace App\Filament\Pages;

use App\Enums\EmplacementPub;
use App\Enums\SourcePub;
use App\Models\FormuleAbonnement;
use App\Services\ModeleEconomique;
use App\Support\ApplicationMobile;
use App\Support\Parametres as ParametresVivi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Réglages de la plateforme modifiables sans toucher au code, rangés en quatre onglets.
 * Les explications secondaires sont dans l'icône (i) des champs, pour garder la page lisible.
 * Ils s'appliquent aux nouvelles réservations ; une réservation déjà payée garde les règles de sa création.
 */
class Parametres extends Page
{
    protected static ?string $title = 'Paramètres de la plateforme';

    protected static ?string $navigationLabel = 'Paramètres';

    protected static ?string $slug = 'parametres';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 2;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('parametres.gerer');
    }

    public function mount(): void
    {
        $this->form->fill(ParametresVivi::tous());
    }

    public function getSubheading(): ?string
    {
        return 'Les changements valent pour les prochaines réservations.';
    }

    /** Explication secondaire : dans l'icône (i) à côté du libellé plutôt que sous le champ. */
    private static function aide(Field $champ, string $texte): Field
    {
        return $champ->hintIcon(Heroicon::OutlinedInformationCircle, $texte);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Tabs::make('Paramètres')
                    ->persistTabInQueryString('onglet')
                    ->extraAttributes(['class' => 'vivi-parametres'])
                    ->columnSpanFull()
                    ->tabs([
                        Tab::make('Commissions')->icon(Heroicon::OutlinedBanknotes)
                            ->columns(['default' => 1, 'xl' => 2])
                            ->schema([Group::make([$this->sectionCommission()]), Group::make([$this->sectionModeleProprietaires(), $this->sectionAbonnements()])]),
                        Tab::make('Réservations')->icon(Heroicon::OutlinedCalendarDays)
                            ->columns(['default' => 1, 'xl' => 2])
                            ->schema([Group::make([$this->sectionReservations(), $this->sectionNotifications()]), Group::make([$this->sectionParrainage()])]),
                        Tab::make('Contact et site')->icon(Heroicon::OutlinedGlobeAlt)
                            ->columns(['default' => 1, 'xl' => 2])
                            ->schema([$this->sectionContact(), $this->sectionReseaux(), $this->sectionListes()]),
                        Tab::make('Application')->icon(Heroicon::OutlinedDevicePhoneMobile)
                            ->schema([$this->sectionApplication(), $this->sectionPublicite()]),
                    ]),
            ]);
    }

    // ── Commissions ─────────────────────────────────────────────────────────

    private function sectionCommission(): Section
    {
        return Section::make('Commission client')->icon(Heroicon::OutlinedReceiptPercent)
            ->description('Ajoutée au prix payé par le client.')
            ->columns(2)
            ->schema([
                TextInput::make('commission_pourcentage')->label('Taux des logements')
                    ->numeric()->minValue(0)->maxValue(50)->step(0.5)->suffix('%')->required(),
                self::aide(Select::make('services_beneficiaire')->label('Services versés à')
                    ->options(['vivi' => 'VIVI', 'proprietaire' => 'Propriétaire'])
                    ->selectablePlaceholder(false)->required(),
                    'Bénéficiaire des services à la carte, par défaut ; une exception est possible dans la fiche du logement.'),
                self::aide(Repeater::make('commission_salles_tranches')->label('Taux des salles par montant')
                    ->table([TableColumn::make('Jusqu’à'), TableColumn::make('Taux')])
                    ->extraAttributes(['class' => 'vivi-tranches'])
                    ->schema([
                        TextInput::make('jusqua')->label('Jusqu’à')->numeric()->minValue(0)->suffix('FCFA')->placeholder('Au-delà'),
                        TextInput::make('pourcentage')->label('Taux')->numeric()->minValue(0)->maxValue(50)->step(0.5)->suffix('%')->required(),
                    ])
                    ->defaultItems(3)->minItems(1)->maxItems(8)->reorderable(false)
                    ->addActionLabel('Ajouter une tranche')->addActionAlignment(Alignment::Start),
                    'Le taux de la tranche s’applique à toute la réservation (location + services). « Jusqu’à » vide : dernière tranche.')
                    ->columnSpanFull(),
            ]);
    }

    /** Abonnement (formules) ou commission sur retrait : règle générale, personnalisable sur la fiche du propriétaire. */
    private function sectionModeleProprietaires(): Section
    {
        $limite = 'Publiables en ligne. 999 = illimité.';

        return Section::make('Propriétaires')->icon(Heroicon::OutlinedHomeModern)
            ->description('Comment VIVI est rémunéré par les propriétaires.')
            ->columns(['default' => 1, 'md' => 2])
            ->schema([
                self::aide(Select::make('modele_defaut')->label('Modèle par défaut')
                    ->options(ModeleEconomique::options())->selectablePlaceholder(false)->required(),
                    'Commission (recommandé) : publication sans abonnement, VIVI garde un pourcentage de chaque retrait ; le propriétaire peut choisir une formule d’abonnement s’il préfère. Abonnement : formule obligatoire pour publier. Exception possible sur la fiche d’un propriétaire (Utilisateurs › modifier).'),
                self::aide(TextInput::make('commission_retrait_taux')->label('Commission sur retrait')
                    ->numeric()->minValue(0)->maxValue(100)->step(0.5)->suffix('%')->required(),
                    'Pour les propriétaires sur commission (par défaut ou individuellement), sauf taux personnalisé.'),
                Fieldset::make('Maximum par propriétaire sur commission')->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        self::aide(TextInput::make('commission_logements_max')->label('Logements')
                            ->integer()->minValue(0)->maxValue(999)->required(), $limite),
                        self::aide(TextInput::make('commission_salles_max')->label('Salles')
                            ->integer()->minValue(0)->maxValue(999)->required(), $limite),
                        self::aide(TextInput::make('commission_gestionnaires_max')->label('Gestionnaires')
                            ->integer()->minValue(0)->maxValue(99)->required(), 'Gestionnaires délégués. 99 = illimité.'),
                    ]),
            ]);
    }

    private function sectionAbonnements(): Section
    {
        $essai = fn ($get) => (bool) $get('essai_actif');
        $promo = fn ($get) => (bool) $get('promo_actif');

        return Section::make('Essai gratuit et promotion')->icon(Heroicon::OutlinedGift)
            ->description('Visibles sur la page Propriétaires et dans l’espace abonnement.')
            ->columns(2)
            ->schema([
                self::aide(Toggle::make('essai_actif')->label('Essai gratuit')->live(),
                    'Une seule fois par propriétaire, avant tout abonnement payé.')->columnSpanFull(),
                TextInput::make('essai_jours')->label('Durée')->integer()->minValue(1)->maxValue(90)->suffix('jours')
                    ->visible($essai)->required($essai),
                Select::make('essai_formule_id')->label('Formule')
                    ->options(fn () => [0 => 'Au choix du propriétaire'] + FormuleAbonnement::where('actif', true)->orderBy('ordre')->pluck('nom', 'id')->all())
                    ->visible($essai)->selectablePlaceholder(false),

                Toggle::make('promo_actif')->label('Remise sur les abonnements')->live()->columnSpanFull(),
                TextInput::make('promo_libelle')->label('Nom de l’offre')->maxLength(60)->placeholder('Offre de lancement')
                    ->visible($promo)->required($promo),
                TextInput::make('promo_pourcentage')->label('Remise')->integer()->minValue(1)->maxValue(100)->suffix('%')
                    ->visible($promo)->required($promo),
                DatePicker::make('promo_debut')->label('Du')->native(false)->displayFormat('d/m/Y')->placeholder('Dès maintenant')
                    ->visible($promo),
                DatePicker::make('promo_fin')->label('Au')->native(false)->displayFormat('d/m/Y')->placeholder('Sans fin')->afterOrEqual('promo_debut')
                    ->visible($promo),
                Toggle::make('promo_nouveaux_seulement')->label('Premier abonnement payé seulement')->columnSpanFull()
                    ->visible($promo),
            ]);
    }

    // ── Réservations ────────────────────────────────────────────────────────

    private function sectionReservations(): Section
    {
        return Section::make('Report et paiement')->icon(Heroicon::OutlinedClock)
            ->columns(2)
            ->schema([
                self::aide(TextInput::make('report_delai_minimum_heures')->label('Report bloqué à moins de')
                    ->integer()->minValue(0)->maxValue(72)->suffix('heures')->required(),
                    'Passé ce délai, seuls le propriétaire ou VIVI peuvent déplacer la réservation.'),
                self::aide(TextInput::make('report_fenetre_jours')->label('Nouvelle date dans les')
                    ->integer()->minValue(1)->maxValue(60)->suffix('jours')->required(),
                    'Comptés à partir de la date prévue au départ.'),
                Select::make('blocage_creneau_minutes')->label('Créneau retenu pendant le paiement')
                    ->options([10 => '10 minutes', 15 => '15 minutes', 20 => '20 minutes', 30 => '30 minutes'])
                    ->selectablePlaceholder(false)->required()->columnSpanFull(),
            ]);
    }

    private function sectionParrainage(): Section
    {
        $actif = fn ($get) => (bool) $get('parrainage_actif');

        return Section::make('Parrainage et bonus')->icon(Heroicon::OutlinedUserPlus)
            ->description('Bonus financé par VIVI, à déduire d’une prochaine réservation.')
            ->columns(2)
            ->schema([
                self::aide(Toggle::make('parrainage_actif')->label('Parrainage actif')->live(),
                    'Le parrain reçoit son bonus au premier séjour de l’ami invité. Désactivé : plus de nouveaux bonus, ceux déjà reçus restent utilisables.')
                    ->columnSpanFull(),
                TextInput::make('parrainage_bonus_parrain')->label('Bonus du parrain')->integer()->minValue(0)->maxValue(100000)->step(500)->suffix('FCFA')
                    ->visible($actif)->required($actif),
                self::aide(TextInput::make('parrainage_bonus_filleul')->label('Bonus de l’ami')->integer()->minValue(0)->maxValue(100000)->step(500)->suffix('FCFA'),
                    'Offert à la création du compte. 0 : aucun.')->visible($actif)->required($actif),
                TextInput::make('parrainage_validite_jours')->label('Validité d’un bonus')->integer()->minValue(7)->maxValue(730)->suffix('jours')
                    ->visible($actif)->required($actif),
                self::aide(TextInput::make('bonus_plafond_pourcentage')->label('Part payable en bonus')->integer()->minValue(1)->maxValue(90)->suffix('%')->required(),
                    'Au plus, sur le total. Le reste est payé par FedaPay.'),
            ]);
    }

    private function sectionNotifications(): Section
    {
        return Section::make('Notifications')->icon(Heroicon::OutlinedBell)
            ->description('Confirmations, rappels et codes envoyés aux clients et propriétaires.')
            ->columns(2)
            ->schema([
                Toggle::make('notifications_sms')->label('Par SMS'),
                Toggle::make('notifications_email')->label('Par email'),
            ]);
    }

    // ── Contact et site ─────────────────────────────────────────────────────

    private function sectionContact(): Section
    {
        return Section::make('Contact')->icon(Heroicon::OutlinedPhone)
            ->description('Pied de page, billets et pages d’aide. Champ vide : masqué.')
            ->columns(2)
            ->schema([
                self::aide(TextInput::make('whatsapp_numero')->label('WhatsApp')->tel()->placeholder('01 97 00 00 00')
                    ->regex('/^[+0-9 .\-()]{8,20}$/'), 'Numéro béninois : +229 est ajouté.'),
                TextInput::make('contact_telephone')->label('Téléphone')->tel()->placeholder('+229 01 97 00 00 00')
                    ->regex('/^[+0-9 .\-()]{8,20}$/'),
                TextInput::make('email_contact')->label('Email')->email()->placeholder('contact@vivi.bj'),
                TextInput::make('contact_adresse')->label('Adresse')->maxLength(160)->placeholder('Quartier, rue, ville'),
                self::aide(TextInput::make('whatsapp_message')->label('Message WhatsApp pré-rempli')->maxLength(200)
                    ->placeholder('Bonjour VIVI, j’ai une question :'), 'Déjà écrit quand le client ouvre WhatsApp ; il peut le modifier.')
                    ->columnSpanFull(),
                Toggle::make('confidentialite_publiee')->label('Publier la politique de confidentialité')
                    ->hint(fn () => new HtmlString('<a href="'.e(route('aide.confidentialite')).'" target="_blank" style="text-decoration:underline">Relire la page</a>'))
                    ->columnSpanFull(),
            ]);
    }

    private function sectionReseaux(): Section
    {
        return Section::make('Réseaux sociaux')->icon(Heroicon::OutlinedShare)
            ->description('Lien vide : l’icône n’apparaît pas.')
            ->schema(collect(ParametresVivi::RESEAUX)->map(fn ($r, $cle) => TextInput::make('reseau_'.$cle)
                ->label($r[0])->prefixIcon(Heroicon::OutlinedLink)->maxLength(300)->placeholder('https://…')
                ->rule('nullable')->rule('regex:#^https?://\S+$#i')
                ->validationMessages(['regex' => 'Adresse complète attendue : https://…']))->values()->all());
    }

    private function sectionListes(): Section
    {
        return Section::make('Listes')->icon(Heroicon::OutlinedListBullet)
            ->columnSpanFull()
            ->columns(['default' => 1, 'md' => 2])
            ->schema([
                TagsInput::make('villes')->label('Villes ouvertes à la réservation')
                    ->placeholder('Ajouter une ville puis Entrée')->required(),
                TagsInput::make('modes_reglement')->label('Modes de règlement des retraits')
                    ->placeholder('Ajouter un mode puis Entrée')->required(),
            ]);
    }

    // ── Application ─────────────────────────────────────────────────────────

    /** Liens de téléchargement de l'application affichés sur le site (accueil et pied de page). */
    private function sectionApplication(): Section
    {
        $lien = fn (string $cle, string $exemple) => TextInput::make($cle)->maxLength(500)->placeholder($exemple)
            ->rule('regex:#^(https?://|/)\S+$#i')->validationMessages(['regex' => 'Adresse complète (https://…) ou chemin du site (/telechargements/…).']);
        $affiche = fn ($get) => (bool) $get('app_afficher');
        $apk = 'public/'.ApplicationMobile::FICHIER_APK;

        return Section::make('Téléchargement de l’application')->icon(Heroicon::OutlinedArrowDownTray)
            ->description('Lien vide : le bouton affiche « Bientôt disponible ».')
            ->columns(['default' => 1, 'md' => 2, 'xl' => 4])
            ->schema([
                Toggle::make('app_afficher')->label('Afficher les boutons sur le site')->live()->columnSpanFull(),
                self::aide($lien('app_apk_lien', 'https://…/vivi.apk')->label('APK Android'),
                    is_file(public_path(ApplicationMobile::FICHIER_APK)) ? "Vide : le fichier déposé ($apk) est proposé." : "Ou déposez le fichier dans $apk et laissez vide.")
                    ->visible($affiche),
                TextInput::make('app_apk_version')->label('Version')->maxLength(20)->placeholder('1.0.0')->visible($affiche),
                $lien('app_play_store', 'https://play.google.com/…')->label('Google Play')->visible($affiche),
                $lien('app_app_store', 'https://apps.apple.com/…')->label('App Store')->visible($affiche),
            ]);
    }

    /** Publicité de l'application : une ligne par espace. */
    private function sectionPublicite(): Section
    {
        $active = fn ($get) => (bool) $get('pub_active');
        $admob = fn ($get) => (bool) $get('pub_active') && (bool) $get('admob_actif');

        return Section::make('Publicité dans l’application')->icon(Heroicon::OutlinedMegaphone)
            ->description('Jamais sur le paiement, le billet, le scanner ni les espaces pros. Les annonces se créent dans « Publicités ».')
            ->columns(['default' => 1, 'md' => 2, 'xl' => 4])
            ->schema([
                Toggle::make('pub_active')->label('Afficher la publicité')->live()->columnSpanFull(),
                TextInput::make('pub_frequence_liste')->label('Dans les résultats, 1 toutes les')->integer()->minValue(3)->maxValue(30)->suffix('fiches')
                    ->visible($active)->required($active),
                TextInput::make('pub_plein_ecran_heures')->label('Plein écran, 1 toutes les')->integer()->minValue(1)->maxValue(168)->suffix('heures')
                    ->visible($active)->required($active),
                Toggle::make('admob_actif')->label('Google AdMob')->live()->inline(false)->visible($active),
                self::aide(Toggle::make('admob_test')->label('Mode test AdMob')->inline(false),
                    'À laisser activé jusqu’à la mise en ligne : les annonces de test ne rapportent rien.')->visible($admob),
                self::aide(TextInput::make('admob_editeur')->label('Identifiant éditeur AdMob')->placeholder('pub-0000000000000000')
                    ->regex('/^pub-\d{16}$/')->validationMessages(['regex' => 'Format attendu : pub- suivi de 16 chiffres.']),
                    'AdMob › Paramètres. Sert à la page /app-ads.txt demandée par Google.')
                    ->visible($admob)->columnSpan(['md' => 2]),
                Grid::make(['default' => 1, 'md' => 2])->columnSpanFull()->visible($active)
                    ->schema(collect(EmplacementPub::cases())->flatMap(fn (EmplacementPub $e) => [
                        self::aide(Select::make("pub_emplacements.{$e->value}.source")->label($e->getLabel())
                            ->options(SourcePub::class)->selectablePlaceholder(false)->required(),
                            'Taille de l’image : '.$e->tailleEnClair()),
                        self::aide(TextInput::make("pub_emplacements.{$e->value}.admob")->label('Bloc AdMob')
                            ->placeholder('ca-app-pub-0000000000000000/0000000000')
                            ->regex('#^ca-app-pub-\d{16}/\d{10}$#')->validationMessages(['regex' => 'Format attendu : ca-app-pub-…/… (bloc d’annonces, pas l’identifiant de l’application).']),
                            'Format à choisir dans AdMob : '.$e->formatAdmobEnClair())
                            ->visible($admob),
                    ])->all()),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('enregistrer')
                ->footer([
                    // Barre collée en bas de l'écran, comme sur les autres formulaires
                    Actions::make([
                        Action::make('enregistrer')->label('Enregistrer')->submit('enregistrer')->keyBindings(['mod+s']),
                    ])->sticky($this->areFormActionsSticky())->key('form-actions'),
                ]),
        ]);
    }

    public function enregistrer(): void
    {
        $valeurs = $this->form->getState();
        if (isset($valeurs['pub_emplacements'])) {
            // Les blocs AdMob masqués (AdMob désactivé) ne sont pas dans le formulaire : on les garde
            $valeurs['pub_emplacements'] = array_replace_recursive(ParametresVivi::get('pub_emplacements'), $valeurs['pub_emplacements']);
        }
        ParametresVivi::enregistrer($valeurs);
        $this->form->fill(ParametresVivi::tous());

        Notification::make()
            ->title('Paramètres enregistrés')
            ->body('Ils s’appliquent aux prochaines réservations.')
            ->success()
            ->send();
    }
}
