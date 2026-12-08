<?php

namespace App\Domaines\Argent;

use InvalidArgumentException;

/**
 * Une ligne d'un buquage à enregistrer : « 2 × Kro à 2,50 € ».
 * Montants en centimes entiers. Voir NouvelleEcriture::$lignes.
 */
final class LigneBuquage
{
    public function __construct(
        public readonly ?int $produitId,
        public readonly string $libelle,
        public readonly int $quantite,
        public readonly int $prixUnitaireCentimes,
        public readonly int $degreDixiemes = 0,
        public readonly ?int $volumeCl = null,
    ) {
        if ($quantite < 1) {
            throw new InvalidArgumentException('Une ligne de buquage a au moins une conso.');
        }
        if ($prixUnitaireCentimes < 0) {
            throw new InvalidArgumentException('Un prix ne peut pas être négatif.');
        }
    }

    public function totalCentimes(): int
    {
        return $this->quantite * $this->prixUnitaireCentimes;
    }
}
