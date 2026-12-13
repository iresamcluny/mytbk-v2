<?php

namespace App\Domaines\Amphis;

use RuntimeException;

/** Une action sur un amphi, une plage ou une réservation est refusée ; le message est lisible tel quel. */
class AmphiRefuse extends RuntimeException {}
