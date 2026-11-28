<?php

namespace App\Http\Controllers;

use App\Models\MessageAssistance;
use App\Services\Assistance;
use App\Services\AssistantVivi;
use App\Support\PieceJointe;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Page « Assistance » du site (clients et propriétaires) : conversation avec l'assistant VIVI puis l'équipe.
 * Fonctionne sans JavaScript (formulaire classique) ; avec JavaScript, envoi et nouveaux messages en direct.
 */
class AssistanceController extends Controller
{
    public function __construct(private readonly Assistance $assistance) {}

    public function index(Request $request): View
    {
        $c = $this->assistance->conversation($request->user());
        $this->assistance->marquerLu($c);

        return view('espace.assistance', [
            'conversation' => $c,
            'messages' => $c->messages()->with('auteurCompte')->get(),
        ]);
    }

    /** Nouveaux messages après ?apres=id (rafraîchissement automatique de la page). */
    public function messages(Request $request): JsonResponse
    {
        $c = $this->assistance->conversation($request->user());
        $messages = $c->messages()->with('auteurCompte')->where('id', '>', (int) $request->query('apres', 0))->get();
        if ($messages->isNotEmpty()) {
            $this->assistance->marquerLu($c);
        }

        return response()->json(['statut' => $c->statut, 'messages' => $messages->map->enTableau()->values()]);
    }

    public function envoyer(Request $request): JsonResponse|RedirectResponse
    {
        $donnees = $request->validate([
            'texte' => ['required_without:fichier', 'nullable', 'string', 'max:'.Assistance::LONGUEUR_MAX],
            'fichier' => PieceJointe::regles(),
        ], [], ['texte' => 'message', 'fichier' => 'fichier']);
        $texte = trim((string) ($donnees['texte'] ?? ''));

        // Le bouton « Parler à un conseiller » envoie ce texte : la conversation passe directement à l'équipe
        $nouveaux = $this->assistance->envoyer($request->user(), $texte, $request->file('fichier'));

        return $request->expectsJson()
            ? response()->json(['statut' => $this->assistance->conversation($request->user())->statut, 'messages' => $nouveaux->map(fn (MessageAssistance $m) => $m->load('auteurCompte')->enTableau())->values()])
            : redirect()->route('assistance')->withFragment('fin');
    }

    /** Passage direct à un conseiller (bouton en haut de la conversation). */
    public function conseiller(Request $request): JsonResponse|RedirectResponse
    {
        $c = $this->assistance->conversation($request->user());
        $nouveaux = collect();
        if (! $c->avecEquipe()) {
            $nouveaux = $this->assistance->envoyer($request->user(), AssistantVivi::CONSEILLER);
        }

        return $request->expectsJson()
            ? response()->json(['statut' => $c->fresh()->statut, 'messages' => $nouveaux->map->enTableau()->values()])
            : redirect()->route('assistance')->withFragment('fin');
    }
}
