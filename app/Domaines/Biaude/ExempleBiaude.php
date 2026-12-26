<?php

namespace App\Domaines\Biaude;

/**
 * La biaude montrée à qui n'a encore rien enregistré, et quand on en commence
 * une nouvelle : celle de Leone 133 Cl225, l'auteur de l'outil, à sa demande.
 *
 * Ses images (zados, col, rallonge, mains des poches) ne sont pas ici : ce sont
 * les fichiers d'exemple déposés sur le serveur (FichiersBiaude). Sans eux, la
 * pièce reste vide.
 */
class ExempleBiaude
{
    /** Le bleu du col de prom's, sur les zones grises et les manches. */
    private const BLEU = '#1d2a5c';

    private const PIECES = ['zados', 'col', 'rallonge', 'poche_bas_gauche', 'poche_bas_droite'];

    /** Comme une apparence relue depuis le compte (ApparenceBiaudeController::show). */
    public static function reglages(): array
    {
        $manche = ['coupes' => [], 'tranches' => [self::BLEU]];

        return [
            'moutarde' => [
                'buque' => 'LEONE', 'fams' => '133',
                'policeBuque' => 'Bronco', 'policeFams' => 'Forte',
                'tailleBuque' => 100, 'tailleFams' => 100,
            ],
            'cadrage' => 'remplir',
            'pieces' => array_fill_keys(self::PIECES, Apparences::EXEMPLE),
            'options' => OptionsBiaude::ranger([
                'fanaux' => ['portes' => true],
                'bande' => 'matous',
                'poches' => ['blason' => OptionsBiaude::BLASON_DE_LA_BANDE],
                'zones' => array_fill_keys(array_keys(Zones::noms()), ['couleur' => self::BLEU]),
                'manches' => ['liees' => true, 'gauche' => $manche, 'droite' => $manche],
            ]),
        ];
    }
}
