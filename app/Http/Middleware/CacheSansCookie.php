<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aucun cache entre le serveur et le navigateur (le proxy IIS) ne doit pouvoir
 * donner à un PG le cookie de connexion d'un autre.
 *
 * C'est arrivé le 31/12 : le proxy a gardé des images de la biaude avec le
 * cookie de session de celui qui les avait demandées (« private » ne l'en a pas
 * empêché), et les a resservies à quelqu'un d'autre, qui s'est retrouvé sur
 * son compte.
 *
 * Donc, pour toute réponse qui porte un cookie ou qui vient d'une visite avec
 * session :
 * - un fichier que le navigateur a le droit de garder (« max-age ») part SANS
 *   cookie, et en « private » ;
 * - tout le reste (pages, fichiers sans durée) est en « no-store » : rien ne le
 *   garde, ni proxy ni navigateur.
 *
 * Les fichiers publics sans cookie ni session (scripts de Livewire) ne changent pas.
 */
class CacheSansCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        $reponse = $next($request);

        if (! $request->hasSession() && $reponse->headers->getCookies() === []) {
            return $reponse;
        }

        $cache = $reponse->headers;
        $gardable = (int) $cache->getCacheControlDirective('max-age') > 0 && ! $cache->hasCacheControlDirective('no-store');

        $cache->removeCacheControlDirective('public');
        $cache->removeCacheControlDirective('s-maxage');
        $cache->addCacheControlDirective('private');

        if ($gardable) {
            // La session est déjà enregistrée côté serveur : le navigateur garde son cookie.
            $cache->remove('Set-Cookie');
        } else {
            $cache->addCacheControlDirective('no-store');
        }

        return $reponse;
    }
}
