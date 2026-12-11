<?php

namespace App\Domaines\Rgpd;

use RuntimeException;

/** L'anonymisation d'un compte est impossible pour l'instant (solde à régler, rôle…). Le message s'affiche tel quel. */
class EffacementRefuse extends RuntimeException {}
