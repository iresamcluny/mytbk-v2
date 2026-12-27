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
            'demarrage;dur=%.1f, page;dur=%.1f, base;dur=%.1f;desc="%d requetes", premiere-requete;dur=%.1f, php;desc="%s"',
            defined('LARAVEL_START') ? ($debut - LARAVEL_START) * 1000 : 0,
            ($fin - $debut) * 1000,
            $duree,
            $requetes,
            $premiere ?? 0,
            $this->etatDePhp(),
        ));

        return $reponse;
    }

    /** Ce qui ralentit PHP sans se voir : cache OPcache plein ou éteint, Xdebug. */
    private function etatDePhp(): string
    {
        $etat = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
        $xdebug = extension_loaded('xdebug') ? 'oui' : 'non';

        if (! $etat || ! ($etat['opcache_enabled'] ?? false)) {
            return "opcache eteint ou illisible, xdebug $xdebug";
        }

        return sprintf(
            'opcache %d/%d Mo, %d scripts, plein %s, xdebug %s',
            $etat['memory_usage']['used_memory'] / 1048576,
            ($etat['memory_usage']['used_memory'] + $etat['memory_usage']['free_memory'] + $etat['memory_usage']['wasted_memory']) / 1048576,
            $etat['opcache_statistics']['num_cached_scripts'],
            $etat['cache_full'] ? 'oui' : 'non',
            $xdebug,
        );
    }
}
