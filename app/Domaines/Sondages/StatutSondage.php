<?php

namespace App\Domaines\Sondages;

/**
 * Où en est un sondage. « En cours » et « terminé » ne sont pas des statuts :
 * un sondage publié est en cours jusqu'à sa date de clôture (Sondage::estOuvert).
 */
enum StatutSondage: string
{
    case Brouillon = 'brouillon';
    /** Envoyé à ceux qui ont le droit de publier. */
    case Propose = 'propose';
    case Publie = 'publie';
    /** Refusé avec une raison : le créateur peut corriger et reproposer. */
    case Refuse = 'refuse';
    /** Annulé après publication, avec une raison. Les votes restent dans l'historique. */
    case Annule = 'annule';

    public function libelle(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Propose => 'À valider',
            self::Publie => 'Publié',
            self::Refuse => 'Refusé',
            self::Annule => 'Annulé',
        };
    }

    /** Le créateur peut encore changer le contenu. */
    public function modifiable(): bool
    {
        return in_array($this, [self::Brouillon, self::Refuse], true);
    }
}
