<?php

namespace App\Domaines\Argent;

/**
 * Affichage et lecture des montants. En base et dans le code : centimes entiers.
 */
class Montant
{
    /** 1250 → « 12,50 € », -450 → « −4,50 € » */
    public static function formater(int $centimes): string
    {
        $signe = $centimes < 0 ? '−' : '';
        $absolu = abs($centimes);

        return $signe.number_format(intdiv($absolu, 100), 0, ',', ' ').','.str_pad((string) ($absolu % 100), 2, '0', STR_PAD_LEFT).' €';
    }

    /**
     * « 12,50 », « 12.5 », « 12 » → 1250. Renvoie null si illisible.
     * Ne passe jamais par un nombre à virgule (float).
     * Les espaces des milliers sont ignorés, y compris les espaces insécables
     * qu'un téléphone colle (« 1 000,50 »). Au-delà de 9 chiffres avant la
     * virgule, le montant est illisible : il ne tiendrait plus dans un entier.
     */
    public static function lire(string $texte): ?int
    {
        $texte = str_replace([' ', "\u{00A0}", "\u{202F}", "\u{2009}", '€'], '', trim($texte));
        $texte = str_replace(',', '.', $texte);

        if (! preg_match('/^(-?)(\d{1,9})(?:\.(\d{1,2}))?$/', $texte, $m)) {
            return null;
        }

        $centimes = (int) $m[2] * 100 + (int) str_pad($m[3] ?? '0', 2, '0');

        return $m[1] === '-' ? -$centimes : $centimes;
    }
}
