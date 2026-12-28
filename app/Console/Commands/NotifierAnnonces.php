<?php

namespace App\Console\Commands;

use App\Domaines\Annonces\Annonces;
use Illuminate\Console\Command;

class NotifierAnnonces extends Command
{
    protected $signature = 'mytbk:notifier-annonces';

    protected $description = 'Envoie la notification des annonces planifiées qui viennent d’arriver en ligne';

    public function handle(Annonces $annonces): int
    {
        $this->info($annonces->envoyerLesNotifications().' annonce(s) signalée(s) aux PG visés.');

        return self::SUCCESS;
    }
}
