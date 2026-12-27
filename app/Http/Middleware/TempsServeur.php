<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hors prod seulement : dit où passe le temps du serveur, dans l'en-tête
 * « Server-Timing » (visible dans l'onglet Réseau du navigateur, ou avec
 * « curl -D - »). Des durées et un nombre de requêtes, jamais leur contenu.
 */
class TempsServeur
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->isProduction()) {
            return $next($request);
        }

        $debut = microtime(true);
        $duree = 0.0;
        $requetes = 0;
        $premiere = null;

        DB::listen(function (QueryExecuted $requete) use (&$duree, &$requetes, &$premiere) {
            $duree += $requete->time;
            $requetes++;
            // La première requête comprend souvent l'ouverture de la connexion.
            $premiere ??= $requete->time;
        });

        $reponse = $next($request);
        $fin = microtime(true);

        $reponse->headers->set('Server-Timing', sprintf(
            'demarrage;dur=%.1f, page;dur=%.1f, base;dur=%.1f;desc="%d requetes", premiere-requete;dur=%.1f',
            defined('LARAVEL_START') ? ($debut - LARAVEL_START) * 1000 : 0,
            ($fin - $debut) * 1000,
            $duree,
            $requetes,
            $premiere ?? 0,
        ));

        return $reponse;
    }
}
