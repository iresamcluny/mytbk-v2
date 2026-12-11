<?php

namespace App\Domaines\CarteBleue;

use RuntimeException;

/** Une règle de la carte bleue refuse l'opération ; le message est lisible tel quel par l'utilisateur. */
class CarteBleueRefusee extends RuntimeException {}
