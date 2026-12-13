<?php

namespace App\Console\Commands;

use App\Domaines\Rgpd\PurgeDonnees;
use Illuminate\Console\Command;

class PurgerDonnees extends Command
{
    protected $signature = 'mytbk:purger-donnees';

    protected $description = 'Efface ce qui a dépassé sa durée de conservation (IP de l’historique, fichiers d’import, liens expirés, PDF d’amphi)';

    public function handle(PurgeDonnees $purge): int
    {
        $r = $purge->purger();
        $this->info("{$r['ip']} adresse(s) IP effacée(s), {$r['imports']} fichier(s) d’import vidé(s), {$r['liens']} lien(s) expiré(s) supprimé(s), {$r['amphis']} PDF d’amphi effacé(s), {$r['sondages']} sondage(s) purgé(s).");

        return self::SUCCESS;
    }
}
