<?php

namespace App\Domaines\Biaude;

/**
 * Les zones grises de la biaude qu'on peut remplir (« Remplir le gris ») : une
 * couleur ou une image, de couture à couture. Gauche = côté cœur.
 *
 * La clé est gardée dans les apparences enregistrées et reprise dans
 * resources/js/biaude/zones.js, qui dit où est la zone sur le modèle.
 */
class Zones
{
    /** Côté de la biaude => ses zones (clé => nom). */
    public const GROUPES = [
        'Dos' => [
            'depucelage' => 'Dépucelage',
            'dos_gauche' => 'Côté du dos gauche',
            'dos_droit' => 'Côté du dos droit',
        ],
        'Devant' => [
            'pectoral_gauche' => 'Pectoral gauche',
            'pectoral_droit' => 'Pectoral droit',
            'devant_gauche' => 'Devant bas gauche',
            'devant_droit' => 'Devant bas droit',
        ],
    ];

    /** @return array<string, string> toutes les zones, clé => nom */
    public static function noms(): array
    {
        return array_merge(...array_values(self::GROUPES));
    }
}
