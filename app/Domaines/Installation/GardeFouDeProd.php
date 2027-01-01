<?php

namespace App\Domaines\Installation;

use RuntimeException;

/**
 * En prod, les commandes qui vident une base ou y chargent de fausses données
 * sont refusées avant d'avoir rien fait, même avec --force : la base contient
 * l'argent de tout le monde. « En prod » = APP_ENV=production dans le .env.
 */
class GardeFouDeProd
{
    /** Commandes artisan qui effacent des tables ou créent des comptes de démo. */
    public const INTERDITES = [
        'migrate:fresh', 'migrate:refresh', 'migrate:reset', 'db:wipe', 'db:seed', 'mytbk:preparer-test',
        'mytbk:nettoyer-copie-de-prod',
    ];

    public static function verifier(?string $commande): void
    {
        if (app()->isProduction() && in_array($commande, self::INTERDITES, true)) {
            throw new RuntimeException("« $commande » est refusée en prod (APP_ENV=production) : elle efface des données ou crée des comptes de démo. Pour revenir en arrière, restaure une sauvegarde (docs/guides/ouvrir-le-site-en-production.md).");
        }
    }
}
