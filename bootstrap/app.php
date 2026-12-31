<?php

use App\Http\Middleware\AnnoncesLues;
use App\Http\Middleware\CacheSansCookie;
use App\Http\Middleware\CharteAcceptee;
use App\Http\Middleware\CompterLesPages;
use App\Http\Middleware\CompteUtilisable;
use App\Http\Middleware\EntetesDeSecurite;
use App\Http\Middleware\ModuleActif;
use App\Http\Middleware\PosteDeCaisse;
use App\Http\Middleware\RetourAutomatiqueModePg;
use App\Http\Middleware\TempsServeur;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Les proxies de confiance (reverse proxy IIS) sont réglés dans
        // AppServiceProvider, à partir de config/mytbk.php.

        // La notification de HelloAsso arrive sans jeton CSRF : elle est
        // protégée autrement (voir NotificationHelloAssoController).
        // La déconnexion non plus : sur une page restée ouverte trop longtemps, le jeton a
        // expiré et « Se déconnecter » était refusé alors que « Rester connecté » reconnectait
        // aussitôt. Un autre site ne peut pas s'en servir : le cookie de session est « lax ».
        $middleware->validateCsrfTokens(except: ['helloasso/notification', 'logout']);

        // En-têtes de sécurité sur toutes les réponses, pages d'erreur comprises.
        $middleware->append(EntetesDeSecurite::class);

        // Le proxy ne doit jamais resservir à un PG le cookie de connexion d'un autre.
        $middleware->append(CacheSansCookie::class);

        // Hors prod : temps passé par le serveur, dans l'en-tête Server-Timing.
        $middleware->append(TempsServeur::class);

        $middleware->web(append: [
            CompteUtilisable::class,
            CompterLesPages::class,
            RetourAutomatiqueModePg::class,
        ]);

        $middleware->alias([
            'poste.caisse' => PosteDeCaisse::class,
            'charte' => CharteAcceptee::class,
            'annonces.lues' => AnnoncesLues::class,
            'module' => ModuleActif::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
