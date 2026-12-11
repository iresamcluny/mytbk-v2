<?php

namespace App\Domaines\Harpags;

use App\Domaines\Annuaire\Pg;

/**
 * Une ligne de l'aperçu d'un import de buquages : OK, avertissement ou erreur.
 */
final class LigneDeLot
{
    /** @var list<string> */
    public array $erreurs = [];

    /** @var list<string> */
    public array $avertissements = [];

    public ?Pg $pg = null;

    public ?int $centimes = null;

    /** @param  array<string, string>  $valeurs */
    public function __construct(
        public readonly int $numero,
        public readonly array $valeurs,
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
