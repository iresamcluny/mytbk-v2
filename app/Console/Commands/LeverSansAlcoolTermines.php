<?php

namespace App\Console\Commands;

use App\Domaines\Annuaire\SansAlcool;
use Illuminate\Console\Command;

class LeverSansAlcoolTermines extends Command
{
    protected $signature = 'mytbk:lever-sans-alcool-termines';

    protected $description = 'Remet « avec alcool » les comptes dont la durée de « sans alcool » est finie';

    public function handle(SansAlcool $sansAlcool): int
    {
        $this->info(count($sansAlcool->leverLesTermines()).' « sans alcool » levé(s) à la fin de leur durée.');

        return self::SUCCESS;
    }
}
