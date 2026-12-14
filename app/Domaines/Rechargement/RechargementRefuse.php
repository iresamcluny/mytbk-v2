<?php

namespace App\Domaines\Rechargement;

use App\Domaines\Argent\Exceptions\OperationRefusee;

/** Un rechargement en ligne refusé avant d'aller chez HelloAsso (fermé, montant, compte…). */
class RechargementRefuse extends OperationRefusee {}
