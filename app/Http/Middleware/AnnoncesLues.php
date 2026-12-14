<?php

namespace App\Http\Middleware;

use App\Domaines\Annonces\Annonces;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tant que le PG n'a pas lu une annonce IMPORTANTE en ligne, la prochaine page
 * qu'il ouvre est la page « annonces/a-lire » (comme la charte). Une fois
 * « J'ai lu » cliqué, il continue là où il allait.
 *
 * - Seulement les pages qu'on ouvre (GET) : jamais un envoi de formulaire.
 * - Jamais la caisse ni le service burger : un bar en plein service n'est pas
 *   interrompu (comme pour la charte). L'annonce attendra la page suivante.
 */
class AnnoncesLues
{
    /**
     * Routes qu'on n'interrompt pas : la caisse et le service burger, et les
     * images (celles de la page « à lire » elle-même passent par ici).
     */
    private const EXEMPTEES = ['service.caisse', 'service.recharger-qr', 'service.commandes.*', 'caisse', 'caisse.*', 'annonces.image'];

    public function handle(Request $request, Closure $next): Response
    {
        $pg = $request->user();

        if ($pg
            && $request->isMethod('GET')
            && ! $request->expectsJson()
            && ! $request->routeIs(...self::EXEMPTEES)
            && app(Annonces::class)->aDesAnnoncesALire($pg)) {
            return redirect()->guest(route('annonces.a-lire'));
        }

        return $next($request);
    }
}
