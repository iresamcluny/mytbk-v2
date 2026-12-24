<?php

namespace App\Domaines\Droits;

/** Pour les modèles qui décident des droits : toute écriture vide AppartenancesEnMemoire. */
trait VideLesDroitsEnMemoire
{
    protected static function bootVideLesDroitsEnMemoire(): void
    {
        static::saved(fn () => app(AppartenancesEnMemoire::class)->oublier());
        static::deleted(fn () => app(AppartenancesEnMemoire::class)->oublier());
    }
}
