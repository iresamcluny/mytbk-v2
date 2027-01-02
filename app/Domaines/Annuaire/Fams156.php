<?php

namespace App\Domaines\Annuaire;

use Illuminate\Support\HtmlString;

/**
 * La fam's 156 s'écrit avec la police Kremlin, partout où un PG s'affiche.
 *
 * - `fams()` : un texte qui n'est qu'une fam's (« 156 », « 92-156 »).
 * - `phrase()` : une phrase où un PG est nommé. Le 156 n'y est une fam's que
 *   s'il est suivi d'un tabagn's et d'une prom's (« Machin 156 Cl225 ») : un
 *   montant ou une quantité de 156 garde la police du site.
 *
 * Les deux rendent du HTML déjà échappé, à afficher avec {{ }}. Pour le nom
 * d'un PG, la vue appelle `$pg->nomEnHtml()` ; `nomAffiche()` reste le texte
 * simple (attributs, exports, mails). La police et la classe « fams-156 » sont
 * dans app.css ; la même règle existe en JavaScript (resources/js/fams-156.js).
 */
class Fams156
{
    private const DANS_UNE_FAMS = '/(?<!\d)(?<fams>156)(?!\d)/';

    private const DANS_UNE_PHRASE = '/(?<![\p{L}\p{N}])(?:\d+ ?- ?)*(?<fams>156)(?=(?: ?- ?\d+)* \p{L}{1,4}\d{2,3}(?!\d))/u';

    public static function fams(?string $fams, ?string $recherche = null): HtmlString
    {
        return self::ecrire((string) $fams, self::DANS_UNE_FAMS, $recherche);
    }

    public static function phrase(?string $texte, ?string $recherche = null): HtmlString
    {
        return self::ecrire((string) $texte, self::DANS_UNE_PHRASE, $recherche);
    }

    /** Chaque morceau est échappé (e()) : aucun HTML venu d'un nom ne passe. */
    private static function ecrire(string $texte, string $motif, ?string $recherche): HtmlString
    {
        preg_match_all($motif, $texte, $trouves, PREG_OFFSET_CAPTURE);
        $debuts = array_column($trouves['fams'] ?? [], 1);

        $html = '';
        $place = 0;
        foreach (RecherchePg::morceaux($texte, $recherche) as [$morceau, $surligne]) {
            $fin = $place + strlen($morceau);
            $ecrit = '';
            // Une recherche « 15 » ne surligne qu'une partie du 156 : chaque partie garde la police.
            foreach ($debuts as $debut) {
                $de = max($debut, $place);
                $a = min($debut + 3, $fin);
                if ($de < $a) {
                    $ecrit .= e(substr($texte, $place, $de - $place)).'<span class="fams-156">'.substr($texte, $de, $a - $de).'</span>';
                    $place = $a;
                }
            }
            $ecrit .= e(substr($texte, $place, $fin - $place));
            $place = $fin;
            $html .= $surligne ? '<mark class="surligne">'.$ecrit.'</mark>' : $ecrit;
        }

        return new HtmlString($html);
    }
}
