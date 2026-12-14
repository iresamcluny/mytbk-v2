<?php

namespace App\Domaines\Notifications;

use RuntimeException;

/** Abonnement aux notifications poussées refusé (message lisible par le PG). */
class AbonnementRefuse extends RuntimeException {}
