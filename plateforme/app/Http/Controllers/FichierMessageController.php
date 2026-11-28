<?php

namespace App\Http\Controllers;

use App\Models\MessageAssistance;
use App\Models\MessageInterne;
use App\Support\PieceJointe;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fichier joint à un message, par lien signé (middleware « signed ») : le lien n'est donné qu'aux personnes de la conversation
 * et expire au bout de quelques heures (PieceJointe::VALIDITE_LIEN_MINUTES).
 */
class FichierMessageController extends Controller
{
    public function __invoke(string $espace, int $message): Response
    {
        $m = match ($espace) {
            'assistance' => MessageAssistance::findOrFail($message),
            'messagerie' => MessageInterne::findOrFail($message),
            default => abort(404),
        };

        return PieceJointe::servir($m);
    }
}
