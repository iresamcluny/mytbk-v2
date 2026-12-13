<?php

namespace App\Domaines\Amphis;

/** Où en est une réservation d'amphi. */
enum StatutReservation: string
{
    case EnAttente = 'en_attente';
    case Confirmee = 'confirmee';
    /** Le gestionnaire l'a déplacée sur un autre créneau : elle compte, la personne est prévenue. */
    case Deplacee = 'deplacee';
    case Annulee = 'annulee';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Confirmee => 'Confirmée',
            self::Deplacee => 'Déplacée',
            self::Annulee => 'Annulée',
        };
    }

    /** Un créneau pris : il bloque le créneau et compte pour la limite par personne. */
    public function occupe(): bool
    {
        return $this !== self::Annulee;
    }

    /** @return list<string> les valeurs qui occupent un créneau, pour les requêtes */
    public static function occupantes(): array
    {
        return [self::EnAttente->value, self::Confirmee->value, self::Deplacee->value];
    }
}
