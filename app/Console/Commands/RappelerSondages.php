<?php

namespace App\Console\Commands;

use App\Domaines\Sondages\Sondages;
use Illuminate\Console\Command;

class RappelerSondages extends Command
{
    protected $signature = 'mytbk:rappeler-sondages';

    protected $description = 'Prévient les non-votants 24 h avant la clôture, puis ceux dont la conso est bloquée par un sondage obligatoire';

    public function handle(Sondages $sondages): int
    {
        $faits = $sondages->envoyerLesRappels();
        $this->info($faits['rappels'].' rappel(s) « plus que 24 h », '.$faits['blocages'].' annonce(s) de conso bloquée.');

        return self::SUCCESS;
    }
}
