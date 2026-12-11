<?php

namespace App\Domaines\Harpags;

/** Où en est une liste de buquage soumise par un bar. */
enum StatutListe: string
{
    case EnAttente = 'en_attente';
    case Validee = 'validee';
    case Refusee = 'refusee';
    /** Retirée par le bar avant la décision des harpag's. */
    case Retiree = 'retiree';
    /** Validée puis annulée d'un bloc par un harpag's. */
    case Annulee = 'annulee';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Validee => 'Validée',
            self::Refusee => 'Refusée',
            self::Retiree => 'Retirée',
            self::Annulee => 'Annulée',
        };
    }
}
