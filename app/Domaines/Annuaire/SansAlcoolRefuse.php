<?php

namespace App\Domaines\Annuaire;

use RuntimeException;

/** Un « sans alcool » qu'on n'a pas le droit de poser ou de lever. Le message est montré tel quel. */
class SansAlcoolRefuse extends RuntimeException {}
