<?php

namespace App\Domaines\Rechargement;

use App\Domaines\Argent\Entite;
use App\Domaines\Argent\TypeMouvement;

/**
 * Les façons de recharger un compte (étape 7). Chaque mode dit quel type de
 * mouvement il écrit dans le journal et sur quelle entité il est permis.
 */
enum ModeRechargement: string
{
    /** Paiement en ligne par le PG lui-même (contrat seulement : pas d'appel réel pour l'instant). */
    case HelloAsso = 'helloasso';
    case Liquide = 'liquide';
    case Cheque = 'cheque';
    case Virement = 'virement';
    /** Le PG paie par carte auprès des harpag's (terminal de paiement), pas la carte bleue de l'asso. */
    case CbHarpags = 'cb_harpags';

    public function libelle(): string
    {
        return match ($this) {
            self::HelloAsso => 'HelloAsso (en ligne)',
            self::Liquide => 'Liquide',
            self::Cheque => 'Chèque',
            self::Virement => 'Virement',
            self::CbHarpags => 'CB chez les harpag\'s',
        };
    }

    public function typeMouvement(): TypeMouvement
    {
        return match ($this) {
            self::HelloAsso, self::CbHarpags => TypeMouvement::RechargeCb,
            self::Liquide => TypeMouvement::ApproEspeces,
            self::Cheque => TypeMouvement::ApproCheque,
            self::Virement => TypeMouvement::ApproVirement,
        };
    }

    /** Saisi à la main par une personne (à l'ancienne) ? Sinon, c'est un paiement en ligne. */
    public function estManuel(): bool
    {
        return $this !== self::HelloAsso;
    }

    /** Un chèque, un virement ou un paiement en ligne se retrouvent par leur référence : elle est obligatoire. */
    public function referenceObligatoire(): bool
    {
        return in_array($this, [self::Cheque, self::Virement, self::HelloAsso], true);
    }

    /** @return list<Entite> */
    public function entitesAutorisees(): array
    {
        return array_values(array_filter(
            Entite::cases(),
            fn (Entite $e) => in_array($e, $this->typeMouvement()->entitesAutorisees(), true),
        ));
    }
}
