<?php

namespace App\Domaines\Annuaire;

enum TypeGroupe: string
{
    case Promo = 'promo';
    case Evenement = 'evenement';
    case Libre = 'libre';

    public function libelle(): string
    {
        return match ($this) {
            self::Promo => 'Promotion',
            self::Evenement => 'Événement',
            self::Libre => 'Libre',
        };
    }
}
