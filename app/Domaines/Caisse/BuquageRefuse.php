<?php

namespace App\Domaines\Caisse;

use RuntimeException;

/**
 * La caisse refuse un buquage ou une annulation (compte ZK, conso refusée,
 * pas serveur de ce bar…). Message affichable tel quel au serveur.
 */
class BuquageRefuse extends RuntimeException {}
