<?php

namespace App\Console\Commands;

use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\TotalConsomme;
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
        {--annuaire= : Annuaire de l’ancien MyTBK (boquettes-data.php ou son JSON)}
        {--foys= : Slug du pian’s qui reçoit les fûts de l’ancienne appli du foy’s}
        {--volume-fut-cl= : Volume (en cl) des fûts dont la désignation n’en donne pas}
        {--fuseau=Europe/Paris : Fuseau des dates de l’ancienne base (celui de son serveur)}
        {--confirmer : Enregistrer pour de vrai (sans cette option : essai à blanc)}';

    protected $description = 'Reprend les PG, les pian\'s, les soldes et l\'historique de l\'ancienne base buqueurv5 (et, en option, l\'annuaire de MyTBK et les fûts du foy\'s)';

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

        $annuaire = null;
        if ($chemin = $this->option('annuaire')) {
            if (! is_readable($chemin)) {
                $this->error("Fichier introuvable : $chemin");

                return self::FAILURE;
            }
            $annuaire = file_get_contents($chemin);
        }

        $foys = $this->option('foys') ?: null;
        $volume = $this->option('volume-fut-cl') !== null ? (int) $this->option('volume-fut-cl') : null;

        $this->info($essai ? 'Essai à blanc : rien ne sera enregistré.' : 'Migration réelle.');

        try {
            $rapport = $migration->executer($essai, $csv, null, $annuaire, $foys, $volume, (string) $this->option('fuseau'));
        } catch (RuntimeException $erreur) {
            $this->error($erreur->getMessage().' Rien n’a été enregistré.');

            return self::FAILURE;
        }

        $this->table(['', 'Nombre'], [
            ["Pian's créés", $rapport->piansCrees],
            ['PG créés', $rapport->pgCrees],
            ['avec leur ancienne connexion', $rapport->connexionsReprises],
            ['dont bloqués (ZK)', $rapport->pgBloques],
            ['dont sans alcool', $rapport->pgSansAlcool],
            ['PG complétés par le CSV', $rapport->pgCompletesParCsv],
            ['Soldes arrondis au centime', $rapport->soldesArrondis],
        ]);

        if ($annuaire !== null) {
            $this->table(['Annuaire de l’ancien MyTBK', 'Nombre'], [
                ['Rôles créés (boquettes)', $rapport->rolesCrees],
                ['Rôles déjà existants, réutilisés', $rapport->rolesExistants],
                ['Niveaux créés (boul\'ss)', $rapport->niveauxCrees],
                ['Membres ajoutés', $rapport->membresAjoutes],
                ['Déjà membres', $rapport->annuaireDejaMembres],
                ['Personnes sans PG (non reprises)', $rapport->annuaireSansPg],
                ['Personnes ambiguës (non reprises)', $rapport->annuaireAmbigus],
                ['Téléphones repris', $rapport->telephonesRepris],
                ['Téléphones invalides (non repris)', $rapport->telephonesInvalides],
                ['Prénoms et noms complétés', $rapport->nomsCompletes],
            ]);
        }

        if ($foys !== null) {
            $this->table(['Fûts du foy\'s', 'Nombre'], [
                ['Types de fûts repris', $rapport->futsCrees],
                ['Fûts pleins repris en stock', $rapport->futsEnStock],
                ['Types ignorés (Vide, Rien)', $rapport->futsIgnores],
                ['Sans volume (à renseigner à la main)', $rapport->futsSansVolume],
                ['Sans inventaire (stock 0)', $rapport->futsSansInventaire],
                ['Stock négatif ramené à 0', $rapport->futsStockNegatif],
                ['Couleurs reprises sur des consos', $rapport->couleursReprises],
                ['Couleurs invalides ignorées', $rapport->couleursIgnorees],
                ['Consos liées à leur fût', $rapport->consosLieesAuxFuts],
            ]);
        }

        $lignes = [];
        foreach (Entite::cases() as $entite) {
            $lignes[] = [
                $entite->libelle(),
                $rapport->reports[$entite->value],
                $rapport->sousLeDecouvert[$entite->value],
                Montant::formater($rapport->sommeAncienneBaseCentimes[$entite->value]),
                Montant::formater($rapport->totalAncienCentimes[$entite->value]),
                Montant::formater($rapport->totalNouveauCentimes[$entite->value]),
            ];
        }
        $this->table(['Entité', 'Reports à nouveau', 'Sous le découvert', 'Somme de l’ancienne base (SQL)', 'Total repris (arrondi)', 'Total nouveau journal'], $lignes);

        $historique = [];
        foreach (Entite::cases() as $entite) {
            $historique[] = [
                $entite->libelle(),
                $rapport->historiqueLignes[$entite->value],
                Montant::formater($rapport->historiqueDepenseCentimes[$entite->value]),
                TotalConsomme::formaterLitres(intdiv($rapport->historiqueVolumeMl[$entite->value], 10)),
            ];
        }
        $this->table(['Historique repris', 'Lignes', 'Dépensé', 'Litres'], $historique);
        $this->line("Lignes lues : {$rapport->historiqueLues}, sans PG (non reprises) : {$rapport->historiqueSansPg}, sans pian's (reprises sur l'Asso) : {$rapport->historiqueSansBar}.");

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
