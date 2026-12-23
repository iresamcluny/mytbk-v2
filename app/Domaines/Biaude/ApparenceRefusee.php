<?php

namespace App\Domaines\Biaude;

use RuntimeException;

/** Une apparence qu'on ne peut pas enregistrer ; le message est lisible par le PG. */
class ApparenceRefusee extends RuntimeException {}
