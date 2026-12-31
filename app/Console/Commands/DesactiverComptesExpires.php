<?php

namespace App\Console\Commands;

use App\Domaines\Annuaire\GestionComptes;
use Illuminate\Console\Command;

class DesactiverComptesExpires extends Command
{
    protected $signature = 'mytbk:desactiver-comptes-expires';

    protected $description = 'Désactive les comptes temporaires dont la date d’expiration est passée (fermés le lendemain matin)';

    public function handle(GestionComptes $comptes): int
    {
        $ids = $comptes->desactiverComptesExpires();
        $this->info(count($ids).' compte(s) temporaire(s) désactivé(s).');

        return self::SUCCESS;
    }
}
