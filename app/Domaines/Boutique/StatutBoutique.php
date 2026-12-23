<?php

namespace App\Domaines\Boutique;

/** Où en est une commande de l'e-boutique. */
enum StatutBoutique: string
{
    case ATraiter = 'a_traiter';
    case Planifiee = 'planifiee';
    case Livree = 'livree';
    case Annulee = 'annulee';

    public function libelle(): string
    {
        return match ($this) {
            self::ATraiter => 'En attente',
            self::Planifiee => 'Livraison prévue',
            self::Livree => 'Livrée',
            self::Annulee => 'Annulée',
        };
    }

    /** @return list<self> */
    public static function enCours(): array
    {
        return [self::ATraiter, self::Planifiee];
    }
}
