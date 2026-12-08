<?php

namespace App\Domaines\Argent\Exceptions;

use RuntimeException;

/**
 * Une règle d'argent refuse l'opération. Le message est fait pour être
 * affiché tel quel (en français, sans détail technique).
 */
class OperationRefusee extends RuntimeException {}
