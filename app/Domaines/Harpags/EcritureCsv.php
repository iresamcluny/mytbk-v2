<?php

namespace App\Domaines\Harpags;

use App\Domaines\Argent\Montant;

/**
 * Écriture des exports CSV (§ 3.5) : UTF-8 avec BOM, séparateur « ; »,
 * virgule décimale, pour s'ouvrir directement dans Excel ou LibreOffice.
 */
class EcritureCsv
{
    public static function entete(array $colonnes): string
    {
        return "\u{FEFF}".self::ligne($colonnes);
    }

    /** @param  list<string|int|null>  $valeurs */
    public static function ligne(array $valeurs): string
    {
        return implode(';', array_map(fn ($v) => self::cellule((string) $v), $valeurs))."\r\n";
    }

    /** 1250 → « 12,50 » et -450 → « -4,50 » : un nombre que le tableur sait additionner. */
    public static function euros(int $centimes): string
    {
        return str_replace(['−', ' €', ' '], ['-', '', ''], Montant::formater($centimes));
    }

    /** Protège une cellule : guillemets, et pas de formule si le texte commence par = + - @. */
    public static function cellule(string $texte): string
    {
        // Un nombre (« -25,00 ») n'est pas une formule : on le laisse tel quel pour que le tableur l'additionne.
        $estUnNombre = (bool) preg_match('/^-?\d+(,\d+)?$/', $texte);

        if ($texte !== '' && ! $estUnNombre && str_contains('=+-@', $texte[0])) {
            $texte = "'".$texte;
        }

        return '"'.str_replace('"', '""', $texte).'"';
    }
}
