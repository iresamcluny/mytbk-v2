<?php

namespace App\Console\Commands;

use App\Domaines\Migration\PreparationDuTest;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * À lancer sur le site de TEST, après mytbk:migrer-buqueur : crée les comptes
 * de démo (mot de passe commun) et les rôles des bars. Jamais en prod.
 */
class PreparerTest extends Command
{
    protected $signature = 'mytbk:preparer-test';

    protected $description = 'Site de test : crée les comptes de démo et les rôles des bars après la reprise des vraies données';

    public function handle(PreparationDuTest $preparation): int
    {
        try {
            $comptes = $preparation->preparer();
        } catch (RuntimeException $erreur) {
            $this->error($erreur->getMessage());

            return self::FAILURE;
        }

        $this->info('Mot de passe de ces comptes : '.PreparationDuTest::MOT_DE_PASSE);
        $this->table(['Adresse', 'Ce que le compte permet'], $comptes);

        return self::SUCCESS;
    }
}
