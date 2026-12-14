<?php

namespace App\Domaines\Rechargement;

/**
 * Où en est un rechargement en ligne.
 *
 * en_attente → paye (le compte est crédité)
 * en_attente → abandonne (pas payé dans le délai ; un paiement qui arrive
 *              quand même plus tard est crédité et le fait passer à paye)
 */
enum StatutRechargementEnLigne: string
{
    case EnAttente = 'en_attente';
    case Paye = 'paye';
    case Abandonne = 'abandonne';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente du paiement',
            self::Paye => 'Payé, compte crédité',
            self::Abandonne => 'Abandonné',
        };
    }
}
