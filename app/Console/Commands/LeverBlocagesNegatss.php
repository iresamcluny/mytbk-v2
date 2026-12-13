<?php

namespace App\Console\Commands;

use App\Domaines\Annuaire\BlocageNegatss;
use Illuminate\Console\Command;

class LeverBlocagesNegatss extends Command
{
    protected $signature = 'mytbk:lever-blocages-negatss';

    protected $description = 'Débloque les comptes bloqués pour solde négatif dont les soldes ne sont plus négatifs';

    public function handle(BlocageNegatss $blocage): int
    {
        $this->info(count($blocage->lever()).' compte(s) débloqué(s) : le solde n’est plus négatif.');

        return self::SUCCESS;
    }
}
