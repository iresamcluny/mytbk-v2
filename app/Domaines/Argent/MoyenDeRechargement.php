<?php

namespace App\Domaines\Argent;

/**
 * Les moyens de recharger un compte « à l'ancienne », par une personne qui
 * en a la permission (§ 3.2) : le liquide, le chèque, le virement, et la
 * carte bancaire encaissée par les harpag's. Le rechargement en ligne
 * (HelloAsso) et le terminal SumUp viendront avec l'étape 7 : eux seuls
 * créditent automatiquement, après relecture du paiement chez le prestataire.
 */
enum MoyenDeRechargement: string
{
    case Liquide = 'liquide';
    case Cheque = 'cheque';
    case Virement = 'virement';
    case CbHarpags = 'cb_harpags';

    public function libelle(): string
    {
        return match ($this) {
            self::Liquide => 'Liquide',
            self::Cheque => 'Chèque',
            self::Virement => 'Virement',
            self::CbHarpags => 'CB (encaissée par les harpag’s)',
        };
    }

    public function type(): TypeMouvement
    {
        return match ($this) {
            self::Liquide => TypeMouvement::ApproEspeces,
            self::Cheque => TypeMouvement::ApproCheque,
            self::Virement => TypeMouvement::ApproVirement,
            self::CbHarpags => TypeMouvement::RechargeCb,
        };
    }

    public function canal(): Canal
    {
        return match ($this) {
            self::CbHarpags => Canal::Harpags,
            default => Canal::Tresorerie,
        };
    }

    /**
     * Le compte 2 (MP) ne se recharge qu'en liquide (décision du 02/12/2026) ;
     * jamais de CB sur le compte 2.
     *
     * @return list<Entite>
     */
    public function entites(): array
    {
        return match ($this) {
            self::Liquide => [Entite::Asso, Entite::Mp],
            default => [Entite::Asso],
        };
    }
}
