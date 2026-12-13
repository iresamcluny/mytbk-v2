<?php

namespace App\Console\Commands;

use App\Domaines\Annuaire\BlocageNegatss;
use Illuminate\Console\Command;

class BloquerNegatss extends Command
{
    protected $signature = 'mytbk:bloquer-negatss {--maintenant : bloque sans attendre l’heure de coupure}';

    protected $description = 'Bloque (ZK) les comptes encore négatifs à l’heure de coupure (3 h par défaut)';

    public function handle(BlocageNegatss $blocage): int
    {
        if (! $this->option('maintenant') && ! $blocage->estLHeure()) {
            return self::SUCCESS;
        }

        $this->info(count($blocage->appliquer()).' compte(s) bloqué(s) : solde négatif à l’heure de coupure.');

        return self::SUCCESS;
    }
}
