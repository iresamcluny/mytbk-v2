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
    protected $signature = 'mytbk:preparer-test
        {--harpags-asso=* : « buque fam’s » d’un harpag’s / trésorier Asso (option répétable)}
        {--harpags-mp=* : le même côté MP (option répétable)}
        {--retirer : Fin de l’essai : archiver les comptes de démo (sauf l’admin)}';

    protected $description = 'Site de test : crée les comptes de démo et les rôles des bars après la reprise des vraies données';

    public function handle(PreparationDuTest $preparation): int
    {
        try {
            if ($this->option('retirer')) {
                $this->info($preparation->retirer().' comptes de démo retirés (admin@example.test reste).');

                return self::SUCCESS;
            }

            $comptes = $preparation->preparer($this->option('harpags-asso'), $this->option('harpags-mp'));
        } catch (RuntimeException $erreur) {
            $this->error($erreur->getMessage());

            return self::FAILURE;
        }

        $this->info('Mot de passe de ces comptes : '.PreparationDuTest::MOT_DE_PASSE);
        $this->table(['Adresse', 'Ce que le compte permet'], $comptes);
        foreach ($preparation->avertissements() as $avertissement) {
            $this->warn($avertissement);
        }

        return self::SUCCESS;
    }
}
