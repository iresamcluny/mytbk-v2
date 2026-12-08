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

    /** @var array<int, int> nombre de reports à nouveau, par entité */
    public array $reports = [1 => 0, 2 => 0];

    /** @var array<int, int> somme des soldes de l'ancienne base, arrondie au centime, par entité */
    public array $totalAncienCentimes = [1 => 0, 2 => 0];

    /** @var array<int, int> somme des soldes dans le nouveau journal, par entité */
    public array $totalNouveauCentimes = [1 => 0, 2 => 0];

    /** Nombre de soldes qui avaient des fractions de centime (arrondis). */
    public int $soldesArrondis = 0;

    /** @var array<int, int> nombre de comptes repris sous le découvert autorisé, par entité */
    public array $sousLeDecouvert = [1 => 0, 2 => 0];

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
