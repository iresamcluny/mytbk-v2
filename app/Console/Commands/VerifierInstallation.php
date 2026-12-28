<?php

namespace App\Console\Commands;

use App\Domaines\Installation\VerificationInstallation;
use Illuminate\Console\Command;

/**
 * Dit ce qui manque à l'installation d'un serveur (clés, https, bases, file,
 * cron, dossiers, mail, comptes de démo, soldes). Lecture seule.
 * Code de sortie 1 s'il y a au moins une ERREUR (pour un script ou une alerte).
 * Guide : docs/guides/ouvrir-le-site-en-production.md.
 */
class VerifierInstallation extends Command
{
    protected $signature = 'mytbk:verifier-installation
        {--test : Site de test : APP_ENV, APP_DEBUG et les comptes de démo ne sont pas des erreurs}';

    protected $description = 'Contrôle l’installation du serveur avant l’ouverture (lecture seule) : dit ce qui manque';

    public function handle(VerificationInstallation $verification): int
    {
        $lignes = $verification->controler((bool) $this->option('test'));

        foreach ($lignes as [$niveau, $quoi, $detail]) {
            $this->line(sprintf('[%s] %s : %s', $niveau, $quoi, $detail));
        }

        $erreurs = count(array_filter($lignes, fn (array $l) => $l[0] === VerificationInstallation::ERREUR));
        $aVoir = count(array_filter($lignes, fn (array $l) => $l[0] === VerificationInstallation::A_VOIR));

        if ($erreurs > 0) {
            $this->error("$erreurs erreur(s) à corriger avant d'ouvrir le site, $aVoir point(s) à voir.");

            return self::FAILURE;
        }

        $this->info("Installation prête : aucune erreur, $aVoir point(s) à voir.");

        return self::SUCCESS;
    }
}
