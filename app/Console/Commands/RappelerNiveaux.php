<?php

namespace App\Console\Commands;

use App\Domaines\Droits\EcheancesDesNiveaux;
use Illuminate\Console\Command;

class RappelerNiveaux extends Command
{
    protected $signature = 'mytbk:rappeler-niveaux';

    protected $description = 'Envoie aux chef² les rappels de vérification des niveaux';

    public function handle(EcheancesDesNiveaux $echeances): int
    {
        $this->info($echeances->rappeler().' rappel(s) envoyé(s).');

        return self::SUCCESS;
    }
}
