<?php

namespace App\Services;

use App\Models\User;
use App\Support\Parametres;
use Illuminate\Support\Str;

/**
 * Assistant automatique de l'assistance VIVI : répond tout de suite aux questions courantes
 * (annulation, report, paiement, QR Code, commission, retraits, abonnement, publication…),
 * à partir des règles réglées dans les Paramètres. Sans réponse sûre, il propose un conseiller.
 *
 * Pas d'intelligence artificielle ni de service extérieur : des mots-clés et des réponses rédigées.
 */
class AssistantVivi
{
    public const CONSEILLER = 'Parler à un conseiller';

    /**
     * Message d'accueil d'une nouvelle conversation.
     *
     * @return array{texte: string, suggestions: list<string>}
     */
    public function accueil(User $u): array
    {
        $prenom = trim((string) strtok((string) $u->name, ' '));

        return [
            'texte' => 'Bonjour'.($prenom !== '' ? ' '.$prenom : '').' ! Je suis l’assistant VIVI. Posez votre question ici : '
                .'je réponds tout de suite aux questions courantes, et un conseiller de l’équipe prend le relais si besoin.',
            'suggestions' => $this->suggestionsDeDepart($u),
        ];
    }

    /** @return list<string> */
    public function suggestionsDeDepart(User $u): array
    {
        return $u->estProprietaireOuGestionnaire()
            ? ['Comment retirer mon argent ?', 'Abonnement et commission', 'Publier un logement', 'Scanner un QR Code', self::CONSEILLER]
            : ['Annuler une réservation', 'Changer de date', 'Moyens de paiement', 'Où est mon QR Code ?', self::CONSEILLER];
    }

    /**
     * Réponse à un message. « equipe » vrai : la personne demande un conseiller (ou l'assistant ne sait pas répondre
     * après plusieurs essais, décidé par App\Services\Assistance).
     *
     * @return array{texte: ?string, suggestions: list<string>, equipe: bool, compris: bool}
     */
    public function repondre(string $message, User $u): array
    {
        $t = ' '.Str::of($message)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->trim().' ';
        $pro = $u->estProprietaireOuGestionnaire();

        foreach ($this->intentions($pro, $u) as [$motsCles, $reponse]) {
            foreach ($motsCles as $mot) {
                if (str_contains($t, ' '.$mot)) {
                    $r = is_callable($reponse) ? $reponse() : $reponse;

                    return ['texte' => $r[0], 'suggestions' => $r[1] ?? [], 'equipe' => $r[2] ?? false, 'compris' => true];
                }
            }
        }

        return [
            'texte' => 'Je n’ai pas de réponse sûre à cette question. Voulez-vous qu’un conseiller VIVI vous réponde ? '
                .'Vous pouvez aussi reformuler en quelques mots (par exemple « annulation », « paiement », « retrait »).',
            'suggestions' => [self::CONSEILLER, ...array_slice($this->suggestionsDeDepart($u), 0, 3)],
            'equipe' => false,
            'compris' => false,
        ];
    }

    /**
     * Intentions dans l'ordre de priorité : [mots-clés (début de mot, sans accents), [texte, suggestions, equipe]].
     *
     * @return list<array{0: list<string>, 1: array|callable}>
     */
    private function intentions(bool $pro, User $u): array
    {
        $taux = Caisse::taux((float) Parametres::get('commission_pourcentage'));
        $delai = (int) Parametres::get('report_delai_minimum_heures');
        $fenetre = (int) Parametres::get('report_fenetre_jours');
        $moyens = implode(', ', (array) config('vivi.paiement.moyens'));
        $lienAnnulation = route('aide.annulation');

        return [
            [['conseiller', 'humain', 'agent vivi', 'quelqu un', 'une personne', 'parler a', 'operateur', 'service client', 'appeler'],
                ['Je transmets votre demande à l’équipe VIVI. Un conseiller vous répond ici, en général dans la journée ; vous serez prévenu par notification.', [], true]],

            [['bonjour', 'bonsoir', 'salut', 'hello', 'coucou'],
                fn () => ['Bonjour ! Comment puis-je vous aider ?', $this->suggestionsDeDepart($u)]],

            [['merci', 'super', 'parfait', 'ok merci', 'd accord'],
                ['Avec plaisir ! Écrivez-moi si vous avez une autre question.', []]],

            // ---------- Propriétaires ----------
            ...($pro ? [
                [['retrait', 'retirer', 'solde', 'mon argent', 'versement', 'virement', 'gains', 'revenu'],
                    fn () => [$this->retraits($u), ['Abonnement et commission', 'Délai de versement', self::CONSEILLER]]],
                [['delai de versement', 'quand vais je recevoir', 'combien de temps'],
                    ['Une demande de retrait est validée par la caisse VIVI, en général sous 24 à 48 h ouvrées. Vous recevez une notification dès que le versement est fait, avec le mode de règlement utilisé.', [self::CONSEILLER]]],
                [['abonnement', 'formule', 'commission', 'tarif vivi', 'combien coute'],
                    fn () => [$this->modele($u), ['Comment retirer mon argent ?', 'Publier un logement', self::CONSEILLER]]],
                [['publier', 'ajouter un logement', 'ajouter une salle', 'nouveau logement', 'annonce', 'mettre en ligne', 'photos'],
                    ['Dans votre espace : Mes logements › Ajouter. Renseignez le type, l’adresse, les tarifs (heure, demi-journée, journée), les créneaux et au moins une photo. L’équipe VIVI vérifie l’annonce avant de la publier.', ['Abonnement et commission', self::CONSEILLER]]],
                [['scanner', 'scan', 'qr', 'arrivee du client', 'code de secours'],
                    ['À l’arrivée du client, ouvrez « Scanner » dans votre espace (site ou application) et visez son QR Code. S’il n’a pas de téléphone, saisissez son code de secours à 6 chiffres. Le séjour démarre et le montant est ajouté à votre solde.', [self::CONSEILLER]]],
                [['gestionnaire', 'gestion confiee', 'confier', 'absent'],
                    ['Vous pouvez ajouter un gestionnaire (il accueille et scanne, sans voir votre solde ni vos tarifs) ou confier toute la gestion à VIVI depuis la fiche du logement. Détails : '.route('proprietaires').'#gestion', [self::CONSEILLER]]],
                [['bloquer', 'indisponible', 'fermer des dates', 'calendrier', 'creneau'],
                    ['Dans votre espace : Calendrier. Choisissez le logement, puis bloquez une date ou une période. Les créneaux de demi-journée se règlent dans la fiche du logement, onglet Tarifs.', [self::CONSEILLER]]],
            ] : []),

            // ---------- Clients (et réponses utiles à tous) ----------
            [['annul', 'rembours'],
                ['À l’heure et à la demi-journée : location et services remboursés jusqu’à 24 h avant l’arrivée. À la journée : jusqu’à 5 jours avant. La commission VIVI ('.$taux.' pour un logement) n’est jamais remboursée. '
                    .'Pour annuler : Mes réservations › la réservation › Annuler. Conditions complètes : '.$lienAnnulation, ['Changer de date', 'Délai de remboursement', self::CONSEILLER]]],
            [['delai de remboursement', 'quand serai je rembourse', 'remboursement pas recu'],
                ['Le remboursement part sur le compte Mobile Money ou la carte utilisés pour payer, sous 24 h à 7 jours. Vous êtes prévenu par SMS ou email.', [self::CONSEILLER]]],
            [['report', 'changer de date', 'changer la date', 'deplacer', 'decaler', 'modifier ma reservation', 'autre date'],
                ['Vous pouvez reporter gratuitement une fois, jusqu’à '.$delai.' h avant l’arrivée, vers une date libre dans les '.$fenetre.' jours. Mes réservations › la réservation › Reporter. Un nouveau QR Code vous est envoyé.', ['Annuler une réservation', self::CONSEILLER]]],
            [['paiement', 'payer', 'mobile money', 'momo', 'moov', 'mtn', 'celtiis', 'carte bancaire', 'fedapay', 'paye pas', 'echec'],
                ['Moyens acceptés : '.$moyens.'. Le paiement est sécurisé par FedaPay ; VIVI ne voit jamais votre code secret. Si un paiement échoue, votre créneau reste bloqué quelques minutes : réessayez depuis la page de paiement.', ['Où est mon QR Code ?', self::CONSEILLER]]],
            [['qr', 'billet', 'code d entree', 'entrer', 'arrivee', 'code de secours', 'cle'],
                ['Votre QR Code est dans Mes réservations › la réservation (site ou application), et dans l’email de confirmation. Présentez-le à l’arrivée ; sans téléphone, donnez le code de secours à 6 chiffres affiché sous le QR Code.', ['Changer de date', self::CONSEILLER]]],
            [['commission', 'frais', 'pourquoi plus cher', 'total'],
                ['La commission VIVI ('.$taux.' pour un logement, un taux selon le montant pour une salle) s’ajoute au prix fixé par le propriétaire. Elle est affichée avant le paiement et n’est pas remboursable.', [self::CONSEILLER]]],
            [['salle', 'fete', 'mariage', 'conference', 'reunion', 'evenement'],
                ['Pour une salle de fêtes, de conférence ou de réunion : Recherche › « Une salle », choisissez la ville, la date et la capacité. La salle se réserve entière, à l’heure, à la demi-journée ou à la journée. '.route('recherche', ['categorie' => 'salle']), [self::CONSEILLER]]],
            [['service', 'petit dejeuner', 'menage', 'decoration', 'chauffeur', 'boisson'],
                ['Les services à la carte (boissons, ménage, décoration, chauffeur, petit-déjeuner…) s’ajoutent au moment de réserver, à l’étape « Composez ». Leurs prix sont fixés par VIVI.', [self::CONSEILLER]]],
            [['connexion', 'connecter', 'code de connexion', 'pas recu le code', 'sms', 'mot de passe'],
                ['VIVI n’utilise pas de mot de passe : vous recevez un code à 6 chiffres par SMS (Bénin) ou par email (international). Pas reçu ? Attendez une minute puis « Renvoyer le code », ou utilisez « Continuer avec Google ».', [self::CONSEILLER]]],
            [['supprimer mon compte', 'supprimer le compte', 'fermer mon compte', 'donnees'],
                ['Mon profil › Supprimer mon compte. Un code de confirmation vous est envoyé. Les réservations à venir doivent d’abord être terminées ou annulées. '.route('aide.suppression'), [self::CONSEILLER]]],
            [['parrain', 'bonus', 'code promo', 'reduction'],
                ['Partagez votre lien de parrainage (Mon compte › Parrainage et bonus) : votre filleul reçoit un bonus à l’inscription, et vous recevez le vôtre à son premier séjour.', [self::CONSEILLER]]],
            [['proprietaire', 'louer mon', 'mettre mon appartement', 'devenir hote'],
                ['Pour publier votre appartement ou votre salle, créez un compte propriétaire : '.route('connexion', ['mode' => 'inscription', 'role' => 'proprietaire']).'. Les conditions sont sur '.route('proprietaires'), [self::CONSEILLER]]],
        ];
    }

    private function retraits(User $u): string
    {
        $modele = app(ModeleEconomique::class);
        $commission = $u->hasRole('proprietaire') && $modele->surCommission($u);

        return 'Chaque séjour démarré (QR Code scanné) s’ajoute à votre solde. Dans votre espace : Revenus › Demander un retrait, choisissez le montant et le compte de réception. '
            .($commission ? 'VIVI retient '.Caisse::taux($modele->taux($u)).' sur chaque retrait ; le montant exact reçu s’affiche avant de confirmer.' : 'Le montant exact reçu s’affiche avant de confirmer.');
    }

    private function modele(User $u): string
    {
        $modele = app(ModeleEconomique::class);
        if ($u->hasRole('proprietaire') && $modele->surCommission($u)) {
            return 'Votre compte est sans abonnement : VIVI retient '.Caisse::taux($modele->taux($u)).' sur chaque retrait. La commission de réservation est payée par le client, en plus de votre prix.';
        }

        return 'Vous payez un abonnement mensuel (Mon abonnement dans votre espace) et gardez le prix de location que vous fixez. La commission de réservation est payée par le client, en plus de votre prix. Formules : '.route('proprietaires').'#formules';
    }
}
