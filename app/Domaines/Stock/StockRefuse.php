<?php

namespace App\Domaines\Stock;

use RuntimeException;

/** Une opération de stock refusée, avec un message à afficher tel quel. */
class StockRefuse extends RuntimeException {}
