<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\FormuleAbonnement;
use App\Services\Abonnements;
use App\Support\Parametres;
use Illuminate\View\View;

/** Page publique « Propriétaires » : avantages et formules d'abonnement (paramétrées dans l'administration). */
class ProprietairesController extends Controller
{
    public function __invoke(Abonnements $abonnements): View
    {
        $utilisateur = auth()->user();
        $proprietaire = $utilisateur?->hasRole('proprietaire') ? $utilisateur : null;
        $formules = FormuleAbonnement::where('actif', true)->orderBy('ordre')->orderBy('prix_mensuel')->get();

        // Commission sur retrait (règle générale, ou conditions de ce propriétaire) : mise en avant ;
        // les formules d'abonnement restent proposées en option, sauf si l'administrateur a imposé la commission
        $modele = app(\App\Services\ModeleEconomique::class);
        $surCommission = $proprietaire ? $modele->surCommission($proprietaire) : ! \App\Services\ModeleEconomique::formulesProposees();

        return view('pages.proprietaires', [
            'surCommission' => $surCommission,
            'abonnementEnOption' => $surCommission && $formules->isNotEmpty() && (! $proprietaire || $modele->peutChoisirAbonnement($proprietaire)),
            'tauxRetrait' => $proprietaire && $surCommission ? $modele->taux($proprietaire) : (float) Parametres::get('commission_retrait_taux'),
            'formules' => $formules,
            'tarifs' => $formules->mapWithKeys(fn ($f) => [$f->id => $abonnements->tarif($proprietaire, $f)]),
            'promotion' => $abonnements->promotionEnCours(),
            // Visiteur : l'essai est annoncé s'il est ouvert ; propriétaire : seulement s'il y a droit
            // (pas d'essai gratuit quand la règle est la commission : la publication est déjà sans frais)
            'essai' => $proprietaire ? $abonnements->essaiPossible($proprietaire) : ($utilisateur || $surCommission ? false : (bool) Parametres::get('essai_actif')),
            'essaiJours' => (int) Parametres::get('essai_jours'),
            'essaiFormule' => (int) Parametres::get('essai_formule_id'),
            'commission' => Parametres::commissionPourcentage(),
            'estProprietaire' => (bool) $utilisateur?->hasRole('proprietaire'),
            'abonnementActif' => $utilisateur?->abonnementActif,
            'whatsapp' => Parametres::lienWhatsapp('Bonjour VIVI, je suis propriétaire et j’ai une question sur les abonnements.'),
            'emailContact' => Parametres::get('email_contact'),
        ]);
    }
}
