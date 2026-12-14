<?php

namespace App\Domaines\Argent;

/**
 * Les moyens de recharger un compte « à l'ancienne », par une personne qui
 * en a la permission (§ 3.2) : le liquide, le chèque, le virement, et la
 * carte bancaire encaissée par les harpag's. Le rechargement en ligne
 * (HelloAsso) n'en fait pas partie : il crédite seul (canal « prestataire »),
 * après relecture du paiement chez HelloAsso.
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

    /** Ce qu'on demande comme référence à l'écran (null = pas de référence). */
    public function libelleReference(): ?string
    {
        return match ($this) {
            self::Cheque => 'N° du chèque et banque',
            self::Virement => 'Date et libellé du virement',
            self::CbHarpags => 'N° du ticket du TPE (facultatif)',
            self::Liquide => null,
        };
    }

    /** Une référence est-elle obligatoire ? Oui pour le chèque et le virement : la compta les rapproche. */
    public function referenceObligatoire(): bool
    {
        return in_array($this, [self::Cheque, self::Virement], true);
    }

    /**
     * Le moyen d'un mouvement de rechargement à l'ancienne, ou null si ce
     * mouvement n'en est pas un (une conso, un rechargement HelloAsso…).
     */
    public static function depuisMouvement(Mouvement $mouvement): ?self
    {
        foreach (self::cases() as $moyen) {
            if ($mouvement->type === $moyen->type() && $mouvement->canal === $moyen->canal()) {
                return $moyen;
            }
        }

        return null;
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
