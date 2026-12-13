<?php

namespace App\Domaines\Commandes;

/**
 * Où en est une commande (§ 5) : de « à faire » à « retirée » au comptoir,
 * ou « annulée » (remboursée).
 */
enum StatutCommande: string
{
    case AFaire = 'a_faire';
    case EnPreparation = 'en_preparation';
    case Prete = 'prete';
    case Retiree = 'retiree';
    case Annulee = 'annulee';

    public function libelle(): string
    {
        return match ($this) {
            self::AFaire => 'À faire',
            self::EnPreparation => 'En préparation',
            self::Prete => 'Prête',
            self::Retiree => 'Retirée',
            self::Annulee => 'Annulée',
        };
    }

    /** Le verbe du bouton qui fait passer à l'étape suivante. */
    public function verbeSuivant(): ?string
    {
        return match ($this) {
            self::AFaire => 'Lancer',
            self::EnPreparation => 'Prête',
            self::Prete => 'Retirée',
            default => null,
        };
    }

    public function suivant(): ?self
    {
        return match ($this) {
            self::AFaire => self::EnPreparation,
            self::EnPreparation => self::Prete,
            self::Prete => self::Retiree,
            default => null,
        };
    }

    public function precedent(): ?self
    {
        return match ($this) {
            self::EnPreparation => self::AFaire,
            self::Prete => self::EnPreparation,
            self::Retiree => self::Prete,
            default => null,
        };
    }

    /** Une commande en cours est une commande que le client attend encore. */
    public function enCours(): bool
    {
        return in_array($this, [self::AFaire, self::EnPreparation, self::Prete], true);
    }

    /** @return list<self> */
    public static function enCoursListe(): array
    {
        return [self::AFaire, self::EnPreparation, self::Prete];
    }
}
