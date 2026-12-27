<?php

namespace App\Domaines\Pians;

use RuntimeException;

/** Le bar ne peut pas être supprimé pour l'instant : le message dit pourquoi. */
class SuppressionRefusee extends RuntimeException {}
