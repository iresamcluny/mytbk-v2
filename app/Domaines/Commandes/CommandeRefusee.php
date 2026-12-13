<?php

namespace App\Domaines\Commandes;

use RuntimeException;

/** Une règle du module Commandes refuse l'opération ; le message s'affiche tel quel à l'écran. */
class CommandeRefusee extends RuntimeException {}
