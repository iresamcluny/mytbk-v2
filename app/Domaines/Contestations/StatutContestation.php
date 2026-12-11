<?php

namespace App\Domaines\Contestations;

/** Où en est une contestation. */
enum StatutContestation: string
{
    case Ouverte = 'ouverte';
    case Acceptee = 'acceptee';
    case Refusee = 'refusee';
    /** Le demandeur l'a retirée avant la réponse. */
    case Retiree = 'retiree';

    public function libelle(): string
    {
        return match ($this) {
            self::Ouverte => 'En attente',
            self::Acceptee => 'Acceptée',
            self::Refusee => 'Refusée',
            self::Retiree => 'Retirée',
        };
    }
}
