<?php

namespace App\Domaines\Migration;

use App\Domaines\Argent\Entite;

/**
 * Ce que la migration de l'ancien Buqueur a fait (ou ferait, en essai à
 * blanc). Uniquement des comptes et des totaux : pas de nom ni de solde
 * individuel, pour pouvoir le copier sans risque dans une PR ou un message.
 */
final class RapportMigration
{
    public int $piansCrees = 0;

    public int $pgCrees = 0;

    public int $pgBloques = 0;

    public int $pgSansAlcool = 0;

    public int $pgCompletesParCsv = 0;

    /** PG qui peuvent se connecter avec leur ancien identifiant et mot de passe. */
    public int $connexionsReprises = 0;

    // Annuaire de l'ancien MyTBK (--annuaire)
    public int $rolesCrees = 0;

    public int $rolesExistants = 0;

    public int $niveauxCrees = 0;

    public int $membresAjoutes = 0;

    public int $annuaireDejaMembres = 0;

    /** Personnes de l'annuaire sans PG correspondant (buque + fam's), non reprises. */
    public int $annuaireSansPg = 0;

    /** Personnes de l'annuaire qui correspondent à plusieurs PG, non reprises. */
    public int $annuaireAmbigus = 0;

    public int $telephonesRepris = 0;

    public int $telephonesInvalides = 0;

    public int $nomsCompletes = 0;

    // Fûts du foy's (--foys)
    public int $futsCrees = 0;

    public int $futsIgnores = 0;

    /** Total de fûts pleins repris en stock. */
    public int $futsEnStock = 0;

    public int $futsSansVolume = 0;

    public int $futsSansInventaire = 0;

    public int $futsStockNegatif = 0;

    public int $couleursReprises = 0;

    public int $couleursIgnorees = 0;

    public int $consosLieesAuxFuts = 0;

    /** @var array<int, int> nombre de reports à nouveau, par entité */
    public array $reports = [1 => 0, 2 => 0];

    /** @var array<int, int> somme des soldes de l'ancienne base, arrondie au centime, par entité */
    public array $totalAncienCentimes = [1 => 0, 2 => 0];

    /** @var array<int, int> somme calculée par l'ancienne base elle-même (SUM en SQL), en centimes : contrôle indépendant */
    public array $sommeAncienneBaseCentimes = [1 => 0, 2 => 0];

    /** @var array<int, int> somme des soldes dans le nouveau journal, par entité */
    public array $totalNouveauCentimes = [1 => 0, 2 => 0];

    /** Nombre de soldes qui avaient des fractions de centime (arrondis). */
    public int $soldesArrondis = 0;

    /** @var array<int, int> nombre de comptes repris sous le découvert autorisé, par entité */
    public array $sousLeDecouvert = [1 => 0, 2 => 0];

    // Historique des buquages (anciens_buquages)
    public int $historiqueLues = 0;

    /** Lignes d'un PG qui n'existe plus dans l'ancienne base : non reprises. */
    public int $historiqueSansPg = 0;

    /** Lignes d'un pian's disparu : reprises sur l'Asso, sans nom de bar. */
    public int $historiqueSansBar = 0;

    /** @var array<int, int> */
    public array $historiqueLignes = [1 => 0, 2 => 0];

    /** @var array<int, int> */
    public array $historiqueDepenseCentimes = [1 => 0, 2 => 0];

    /** @var array<int, int> */
    public array $historiqueVolumeMl = [1 => 0, 2 => 0];

    /** @var list<string> points à vérifier à la main (sans donnée personnelle) */
    public array $avertissements = [];

    public function totauxIdentiques(): bool
    {
        foreach (Entite::cases() as $entite) {
            if ($this->totalAncienCentimes[$entite->value] !== $this->totalNouveauCentimes[$entite->value]) {
                return false;
            }
        }

        return true;
    }
}
