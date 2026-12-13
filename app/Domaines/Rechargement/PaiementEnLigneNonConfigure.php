<?php

namespace App\Domaines\Rechargement;

use App\Domaines\Argent\Exceptions\OperationRefusee;

/** Remplaçant tant que HelloAsso n'est pas branché : refuse proprement. */
class PaiementEnLigneNonConfigure implements PaiementEnLigne
{
    public function demarrer(int $pgId, int $montantCentimes): string
    {
        throw new OperationRefusee('Le rechargement en ligne n\'est pas encore ouvert.');
    }
}
