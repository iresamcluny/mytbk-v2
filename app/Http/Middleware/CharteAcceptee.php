<?php

namespace App\Http\Middleware;

use App\Domaines\Rgpd\Charte;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tant que le PG n'a pas accepté la version en cours de la charte (§ 2.7),
 * il est envoyé sur la page de la charte. Ne concerne que le site : la
 * caisse du bar n'a pas de PG connecté et n'est pas touchée.
 */
class CharteAcceptee
{
    public function handle(Request $request, Closure $next): Response
    {
        $pg = $request->user();

        if ($pg && ! app(Charte::class)->aAccepte($pg)) {
            return redirect()->guest(route('charte.accepter'));
        }

        return $next($request);
    }
}
