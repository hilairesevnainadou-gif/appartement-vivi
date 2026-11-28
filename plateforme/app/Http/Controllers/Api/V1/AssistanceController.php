<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ConversationAssistance;
use App\Models\MessageAssistance;
use App\Services\Assistance;
use App\Services\AssistantVivi;
use App\Support\PieceJointe;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Assistance dans l'application (clients et propriétaires), mêmes conversations que le site.
 *  GET  /assistance?apres=id   conversation en cours (tous les messages, ou ceux après « apres »)
 *  POST /assistance/messages   { texte, fichier } (multipart si fichier) : message de la personne, réponse de l'assistant éventuelle
 *  POST /assistance/conseiller passage direct à un conseiller
 */
class AssistanceController extends Controller
{
    public function __construct(private readonly Assistance $assistance) {}

    public function show(Request $request): JsonResponse
    {
        $c = $this->assistance->conversation($request->user());
        $messages = $c->messages()->with('auteurCompte')->where('id', '>', (int) $request->query('apres', 0))->get();
        if ($messages->isNotEmpty()) {
            $this->assistance->marquerLu($c);
        }

        return $this->reponse($c, $messages);
    }

    public function envoyer(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'texte' => ['required_without:fichier', 'nullable', 'string', 'max:'.Assistance::LONGUEUR_MAX],
            'fichier' => PieceJointe::regles(),
        ], [], ['texte' => 'message', 'fichier' => 'fichier']);
        $nouveaux = $this->assistance->envoyer($request->user(), trim((string) ($donnees['texte'] ?? '')), $request->file('fichier'));

        return $this->reponse($this->assistance->conversation($request->user()), $nouveaux, 201);
    }

    public function conseiller(Request $request): JsonResponse
    {
        $c = $this->assistance->conversation($request->user());
        $nouveaux = $c->avecEquipe() ? collect() : $this->assistance->envoyer($request->user(), AssistantVivi::CONSEILLER);

        return $this->reponse($c->fresh(), $nouveaux);
    }

    /** @param  Collection<int, MessageAssistance>  $messages */
    private function reponse(ConversationAssistance $c, Collection $messages, int $code = 200): JsonResponse
    {
        return response()->json(['data' => [
            'id' => $c->id,
            'statut' => $c->statut,
            'statut_libelle' => ConversationAssistance::STATUTS[$c->statut] ?? $c->statut,
            'avec_equipe' => $c->avecEquipe(),
            'messages' => $messages->map(fn (MessageAssistance $m) => $m->loadMissing('auteurCompte')->enTableau())->values(),
        ]], $code);
    }
}
