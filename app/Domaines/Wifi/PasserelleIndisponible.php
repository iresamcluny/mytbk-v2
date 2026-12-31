<?php

namespace App\Domaines\Wifi;

use RuntimeException;

/** La passerelle RADIUS n'est pas configurée, ne répond pas ou répond mal. */
class PasserelleIndisponible extends RuntimeException {}
