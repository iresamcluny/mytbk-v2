<?php

namespace App\Http\Middleware;

use App\Domaines\Usage\Usage;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Compte, sans savoir qui, les pages ouvertes par un PG connecté (nom de la
 * route). Ni les téléchargements, ni les préchargements, ni les erreurs.
 *
 * On compte après l'envoi de la page (terminate) : le PG n'attend pas cette
 * écriture en base.
 */
class CompterLesPages
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $reponse): void
    {
        $nom = $request->route()?->getName();
        if ($nom !== null
            && $request->isMethod('GET')
            && $request->user() !== null
            && $reponse->getStatusCode() === 200
            && str_starts_with((string) $reponse->headers->get('Content-Type'), 'text/html')
            && ! in_array(strtolower((string) $request->header('Purpose')), ['prefetch'], true)
            && $request->header('Sec-Purpose') === null) {
            app(Usage::class)->compter(Usage::PAGE, $nom);
        }
    }
}
