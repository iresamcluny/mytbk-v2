<?php

namespace App\Domaines\Argent\Exceptions;

/**
 * Le PG a mis ce compte en mode absence : aucun débit tant qu'il ne l'a pas
 * débloqué lui-même.
 */
class CompteEnAbsence extends OperationRefusee {}
