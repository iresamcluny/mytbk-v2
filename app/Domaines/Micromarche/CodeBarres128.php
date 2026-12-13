<?php

namespace App\Domaines\Micromarche;

use InvalidArgumentException;

/**
 * Un code-barres Code 128 (jeu B) en SVG, pour imprimer les codes des
 * articles sans code-barres du micromarché (fruits, vrac, fait maison).
 *
 * Rien à installer : c'est un tableau de 106 motifs et une somme de
 * contrôle. Le Code 128 se lit avec la caméra du téléphone (le moteur du
 * navigateur comme ZXing, voir scan.js) et avec une douchette.
 *
 * Le jeu B couvre les caractères de l'espace au « ~ » : « MMK-12 » en fait
 * partie.
 */
class CodeBarres128
{
    private const DEPART_B = 104;

    private const MODULO = 103;

    /** Fin du code : motif d'arrêt de 13 modules (le dernier est la barre finale). */
    private const ARRET = '1100011101011';

    /** Les 106 motifs de 11 modules (1 = barre, 0 = blanc), indexés par valeur. */
    private const MOTIFS = [
        '11011001100', '11001101100', '11001100110', '10010011000', '10010001100', '10001001100',
        '10011001000', '10011000100', '10001100100', '11001001000', '11001000100', '11000100100',
        '10110011100', '10011011100', '10011001110', '10111001100', '10011101100', '10011100110',
        '11001110010', '11001011100', '11001001110', '11011100100', '11001110100', '11101101110',
        '11101001100', '11100101100', '11100100110', '11101100100', '11100110100', '11100110010',
        '11011011000', '11011000110', '11000110110', '10100011000', '10001011000', '10001000110',
        '10110001000', '10001101000', '10001100010', '11010001000', '11000101000', '11000100010',
        '10110111000', '10110001110', '10001101110', '10111011000', '10111000110', '10001110110',
        '11101110110', '11010001110', '11000101110', '11011101000', '11011100010', '11011101110',
        '11101011000', '11101000110', '11100010110', '11101101000', '11101100010', '11100011010',
        '11101111010', '11001000010', '11110001010', '10100110000', '10100001100', '10010110000',
        '10010000110', '10000101100', '10000100110', '10110010000', '10110000100', '10011010000',
        '10011000010', '10000110100', '10000110010', '11000010010', '11001010000', '11110111010',
        '11000010100', '10001111010', '10100111100', '10010111100', '10010011110', '10111100100',
        '10011110100', '10011110010', '11110100100', '11110010100', '11110010010', '11011011110',
        '11011110110', '11110110110', '10101111000', '10100011110', '10001011110', '10111101000',
        '10111100010', '11110101000', '11110100010', '10111011110', '10111101110', '11101011110',
        '11110101110', '11010000100', '11010010000', '11010011100',
    ];

    /**
     * Les modules du code, en « 1 » (barre) et « 0 » (blanc), sans les marges.
     *
     * @throws InvalidArgumentException si un caractère sort du jeu B
     */
    public static function modules(string $texte): string
    {
        if ($texte === '') {
            throw new InvalidArgumentException('Un code-barres ne peut pas être vide.');
        }

        $valeurs = [self::DEPART_B];
        foreach (str_split($texte) as $caractere) {
            $valeur = ord($caractere) - 32;
            if ($valeur < 0 || $valeur > 94) {
                throw new InvalidArgumentException('Caractère impossible dans un code-barres : '.$caractere);
            }
            $valeurs[] = $valeur;
        }

        // Somme de contrôle : départ + chaque caractère multiplié par sa place, modulo 103.
        $somme = self::DEPART_B;
        foreach (array_slice($valeurs, 1) as $place => $valeur) {
            $somme += ($place + 1) * $valeur;
        }
        $valeurs[] = $somme % self::MODULO;

        return implode('', array_map(fn (int $v) => self::MOTIFS[$v], $valeurs)).self::ARRET;
    }

    /**
     * Le code en SVG : barres noires sur fond blanc (une marge blanche de
     * 10 modules de chaque côté, comme l'exigent les lecteurs).
     * L'image s'adapte à la largeur de son conteneur.
     */
    public static function svg(string $texte, int $hauteur = 60): string
    {
        $modules = self::modules($texte);
        $marge = 10;
        $largeur = strlen($modules) + 2 * $marge;

        $barres = '';
        foreach (self::suites($modules) as [$debut, $longueur]) {
            $barres .= 'M'.($marge + $debut).' 0h'.$longueur.'v'.$hauteur.'h-'.$longueur.'z';
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$largeur.' '.$hauteur.'" preserveAspectRatio="none" role="img" aria-label="Code-barres '.e($texte).'" class="block h-16 w-full">'
            .'<rect width="'.$largeur.'" height="'.$hauteur.'" fill="#fff"/>'
            .'<path d="'.$barres.'" fill="#000"/></svg>';
    }

    /**
     * Les suites de barres : [position, longueur].
     *
     * @return list<array{0: int, 1: int}>
     */
    private static function suites(string $modules): array
    {
        preg_match_all('/1+/', $modules, $trouves, PREG_OFFSET_CAPTURE);

        return array_map(fn (array $t) => [$t[1], strlen($t[0])], $trouves[0]);
    }
}
