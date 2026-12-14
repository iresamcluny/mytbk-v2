<?php

namespace App\Domaines\Annonces;

/** Où en est une annonce : écrite, en ligne, ou retirée (on peut la remettre). */
enum StatutAnnonce: string
{
    case Brouillon = 'brouillon';
    case Publiee = 'publiee';
    case Retiree = 'retiree';

    public function libelle(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Publiee => 'Publiée',
            self::Retiree => 'Retirée',
        };
    }
}
