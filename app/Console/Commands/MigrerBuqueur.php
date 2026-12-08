<?php

namespace App\Console\Commands;

use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Montant;
use App\Domaines\Migration\MigrationBuqueur;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Reprend l'ancienne base du Buqueur (connexion « buqueur »), une seule fois,
 * à la bascule. Par défaut c'est un ESSAI À BLANC : rien n'est enregistré.
 * Mode d'emploi : docs/guides/migrer-l-ancien-buqueur.md.
 */
class MigrerBuqueur extends Command
{
    protected $signature = 'mytbk:migrer-buqueur
        {--csv= : CSV de complément (buque, fams, promo, prenom, nom, mail)}
        {--confirmer : Enregistrer pour de vrai (sans cette option : essai à blanc)}';

    protected $description = 'Reprend les PG, les pian\'s et les soldes de l\'ancienne base buqueurv5';

    public function handle(MigrationBuqueur $migration): int
    {
        $essai = ! $this->option('confirmer');

        $csv = null;
        if ($chemin = $this->option('csv')) {
            if (! is_readable($chemin)) {
                $this->error("Fichier introuvable : $chemin");

                return self::FAILURE;
            }
            $csv = file_get_contents($chemin);
        }

        $this->info($essai ? 'Essai à blanc : rien ne sera enregistré.' : 'Migration réelle.');

        try {
            $rapport = $migration->executer($essai, $csv);
        } catch (RuntimeException $erreur) {
            $this->error($erreur->getMessage().' Rien n’a été enregistré.');

            return self::FAILURE;
        }

        $this->table(['', 'Nombre'], [
            ["Pian's créés", $rapport->piansCrees],
            ['PG créés', $rapport->pgCrees],
            ['dont bloqués (ZK)', $rapport->pgBloques],
            ['dont sans alcool', $rapport->pgSansAlcool],
            ['PG complétés par le CSV', $rapport->pgCompletesParCsv],
            ['Soldes arrondis au centime', $rapport->soldesArrondis],
        ]);

        $lignes = [];
        foreach (Entite::cases() as $entite) {
            $lignes[] = [
                $entite->libelle(),
                $rapport->reports[$entite->value],
                $rapport->sousLeDecouvert[$entite->value],
                Montant::formater($rapport->totalAncienCentimes[$entite->value]),
                Montant::formater($rapport->totalNouveauCentimes[$entite->value]),
            ];
        }
        $this->table(['Entité', 'Reports à nouveau', 'Sous le découvert', 'Total ancienne base', 'Total nouveau journal'], $lignes);

        foreach ($rapport->avertissements as $avertissement) {
            $this->warn($avertissement);
        }

        if (! $rapport->totauxIdentiques()) {
            $this->error('Les totaux ne correspondent pas : rien n’a été enregistré.');

            return self::FAILURE;
        }

        $this->info($essai ? 'Essai réussi. Relance avec --confirmer pour enregistrer.' : 'Migration enregistrée.');

        return self::SUCCESS;
    }
}
