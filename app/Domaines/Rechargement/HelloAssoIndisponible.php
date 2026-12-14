<?php

namespace App\Domaines\Rechargement;

use RuntimeException;

/**
 * HelloAsso n'a pas répondu comme prévu (réseau, identifiants refusés…).
 * Le message ne contient jamais de secret ni la réponse brute de l'API.
 */
class HelloAssoIndisponible extends RuntimeException {}
