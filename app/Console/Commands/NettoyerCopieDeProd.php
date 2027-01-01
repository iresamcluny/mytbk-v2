<?php

namespace App\Console\Commands;

use App\Domaines\Migration\NettoyageCopieDeProd;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Site de TEST, après y avoir chargé une copie de la prod. Lancée par
 * deploiement/mytbk-recevoir-copie. Jamais en prod.
 */
class NettoyerCopieDeProd extends Command
{
    protected $signature = 'mytbk:nettoyer-copie-de-prod {--confirmer : Sans cette option, rien n’est changé}';

    protected $description = 'Site de test : retire d’une copie de la prod ce qui pourrait envoyer, encaisser ou connecter';

    public function handle(NettoyageCopieDeProd $nettoyage): int
    {
        if (! $this->option('confirmer')) {
            $this->warn('Rien fait. Cette commande efface les PIN et les connexions : relance avec --confirmer, sur le site de test seulement.');

            return self::FAILURE;
        }

        try {
            foreach ($nettoyage->nettoyer() as $ligne) {
                $this->line($ligne);
            }
        } catch (RuntimeException $erreur) {
            $this->error($erreur->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
