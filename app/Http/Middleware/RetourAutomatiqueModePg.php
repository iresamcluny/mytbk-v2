<?php

namespace App\Http\Middleware;

use App\Domaines\Droits\ModeService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Retour automatique au mode PG après inactivité en mode service (§ 2.2).
 */
class RetourAutomatiqueModePg
{
    public function __construct(private ModeService $mode) {}

    public function handle(Request $request, Closure $next): Response
    {
        // La caisse interroge le serveur toute seule (copie hors ligne) : ce n'est pas de l'activité.
        if ($request->user() && ! $request->routeIs('caisse.hors-ligne.*') && $this->mode->expirerSiInactif()) {
            session()->flash('message', 'Retour au mode PG après une période d’inactivité.');

            if ($request->routeIs('service.*')) {
                return redirect()->route('accueil');
            }
        }

        return $next($request);
    }
}
