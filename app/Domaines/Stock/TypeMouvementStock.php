<?php

namespace App\Domaines\Stock;

/**
 * Pourquoi le stock d'un article a bougé (§ 5 bis).
 */
enum TypeMouvementStock: string
{
    case Reception = 'reception';
    case Vente = 'vente';
    case RetourVente = 'retour_vente';
    case Inventaire = 'inventaire';
    case Perte = 'perte';
    case Percussion = 'percussion';
    case FutVide = 'fut_vide';
    case Annulation = 'annulation';

    public function libelle(): string
    {
        return match ($this) {
            self::Reception => 'Réception',
            self::Vente => 'Vente',
            self::RetourVente => 'Buquage annulé',
            self::Inventaire => 'Écart d’inventaire',
            self::Perte => 'Casse ou perte',
            self::Percussion => 'Fût percuté',
            self::FutVide => 'Fût déclaré vide',
            self::Annulation => 'Erreur de saisie corrigée',
        };
    }
}
