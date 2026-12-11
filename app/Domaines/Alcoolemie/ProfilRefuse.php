<?php

namespace App\Domaines\Alcoolemie;

use RuntimeException;

/** Un changement de poids ou de sexe refusé : le message est montré au PG. */
class ProfilRefuse extends RuntimeException {}
