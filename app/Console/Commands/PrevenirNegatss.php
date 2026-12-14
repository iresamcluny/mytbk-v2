<?php

namespace App\Console\Commands;

use App\Domaines\Rechargement\AlerteNegatif;
use Illuminate\Console\Command;

class PrevenirNegatss extends Command
{
    protected $signature = 'mytbk:prevenir-negatss {--maintenant : envoie sans attendre l’heure du rappel}';

    protected $description = 'Prévient par mail les PG en négatif avant l’heure de blocage (une fois par soirée)';

    public function handle(AlerteNegatif $alerte): int
    {
        if (! $this->option('maintenant') && ! $alerte->estLHeure()) {
            return self::SUCCESS;
        }

        $this->info($alerte->prevenir().' PG prévenu(s) : compte en négatif.');

        return self::SUCCESS;
    }
}
