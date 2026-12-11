<?php

namespace App\Domaines\Harpags;

use App\Domaines\Argent\Exceptions\OperationRefusee;

/**
 * Un buquage au nom d'un service est refusé. Le message s'affiche tel quel.
 */
class BuquageServiceRefuse extends OperationRefusee {}
