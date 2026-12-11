<?php

namespace App\Domaines\Contestations;

use RuntimeException;

/** Une règle des contestations refuse l'opération ; le message est lisible tel quel par l'utilisateur. */
class ContestationRefusee extends RuntimeException {}
