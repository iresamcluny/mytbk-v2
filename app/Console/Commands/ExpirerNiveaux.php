<?php

namespace App\Console\Commands;

use App\Domaines\Droits\EcheancesDesNiveaux;
use Illuminate\Console\Command;

class ExpirerNiveaux extends Command
{
    protected $signature = 'mytbk:expirer-niveaux';

    protected $description = 'Retire du rôle les membres des niveaux dont la date d’expiration est passée';

    public function handle(EcheancesDesNiveaux $echeances): int
    {
        $this->info($echeances->expirer().' membre(s) sorti(s) d’un rôle.');

        return self::SUCCESS;
    }
}
