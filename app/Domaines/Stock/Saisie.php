<?php

namespace App\Domaines\Stock;

/**
 * Comment un mouvement de stock a été saisi : par code-barres, à la main
 * (code abîmé, douchette en panne…) ou automatiquement (vente en caisse).
 */
enum Saisie: string
{
    case Scan = 'scan';
    case Main = 'main';
    case Auto = 'auto';

    public function libelle(): string
    {
        return match ($this) {
            self::Scan => 'scan',
            self::Main => 'saisi à la main',
            self::Auto => 'automatique',
        };
    }
}
