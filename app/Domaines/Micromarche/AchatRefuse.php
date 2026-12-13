<?php

namespace App\Domaines\Micromarche;

use RuntimeException;

/**
 * Un achat ou un scan du micromarché que les règles refusent. Le message est
 * écrit pour le PG : ce qui s'est passé, puis quoi faire.
 */
class AchatRefuse extends RuntimeException {}
