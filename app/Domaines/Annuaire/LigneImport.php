<?php

namespace App\Domaines\Annuaire;

use App\Domaines\Argent\Entite;

/**
 * Une ligne de l'aperçu d'un import de comptes.
 */
final class LigneImport
{
    /** @var list<string> */
    public array $erreurs = [];

    /** @var list<string> */
    public array $avertissements = [];

    /**
     * @param  array<string, string>  $valeurs
     * @param  list<Entite>  $entites
     */
    public function __construct(
        public readonly int $numero,
        public readonly array $valeurs,
        public array $entites = [],
    ) {}

    public function statut(): string
    {
        return $this->erreurs ? 'erreur' : ($this->avertissements ? 'avertissement' : 'ok');
    }

    public function valeur(string $cle): string
    {
        return $this->valeurs[$cle] ?? '';
    }
}
