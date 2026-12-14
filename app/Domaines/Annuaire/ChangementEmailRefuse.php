<?php

namespace App\Domaines\Annuaire;

use RuntimeException;

/** Un changement d'adresse mail refusé ; le message se montre tel quel au PG. */
class ChangementEmailRefuse extends RuntimeException {}
