<?php

namespace App\Domaines\Droits;

use RuntimeException;

/** Une règle de gestion des rôles refuse l'action. Message affichable tel quel. */
class DroitRefuse extends RuntimeException {}
