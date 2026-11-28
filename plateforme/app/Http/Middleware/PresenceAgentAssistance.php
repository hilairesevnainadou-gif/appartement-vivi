<?php

namespace App\Http\Middleware;

use App\Services\AttributionAssistance;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Administration : tout membre actif (pages et rafraîchissements Livewire) est « en ligne » (messagerie interne, assistance).
 * Au plus une écriture par minute ; pour un agent d'assistance disponible, les demandes en attente sans agent lui sont alors distribuées.
 */
class PresenceAgentAssistance
{
    public function __construct(private readonly AttributionAssistance $attribution) {}

    public function handle(Request $request, Closure $next): Response
    {
        $u = $request->user();
        if ($u && (! $u->vu_admin_le || $u->vu_admin_le->lt(now()->subMinute()))) {
            try {
                $u->forceFill(['vu_admin_le' => now()])->saveQuietly();
                if ($u->agent_assistance && $u->assistance_disponible) {
                    $this->attribution->distribuerEnAttente();
                }
            } catch (Throwable $e) {
                report($e);   // la présence ne doit jamais bloquer l'administration
            }
        }

        return $next($request);
    }
}
