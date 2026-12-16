<?php

namespace App\Domaines\Caisse;

use RuntimeException;

/** Changement de PIN refusé : le précédent est trop récent. */
class PinTropRecent extends RuntimeException {}
