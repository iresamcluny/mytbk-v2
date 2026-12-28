<?php

namespace App\Domaines\Annuaire;

use App\Domaines\Reglages\Reglages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * La recherche d'un PG, la même dans toutes les barres de recherche du site
 * (caisse, commandes, rechargement, annuaire, comptes, harpag's…).
 *
 * - Un texte : chaque mot doit se trouver dans la buque, le prénom, le nom,
 *   la fam's, la prom's (ou le mail, si on le demande).
 * - Un numéro seul (« 93 ») est une fam's : s'il existe un PG avec la fam's
 *   93 (ou une fam's double qui contient 93, comme 92-93), on ne montre que
 *   lui, ou eux s'il y en a un par prom's. Le 193 et le 930 ne sortent que
 *   si personne n'a la fam's 93.
 * - « 93 224 » : la fam's 93 de la prom's 224 ; « 93 Cl224 » aussi.
 *
 * Toute recherche montre d'abord le tabagn's du réglage
 * « annuaire.tbk_en_premier » (Cl, Cluny), de la prom's la plus récente à
 * la plus ancienne, puis les autres tabagn's de la même façon.
 */
class RecherchePg
{
    /** Une fam's tapée telle quelle : « 93 », « 35-36 ». */
    public static function estUneFams(string $texte): bool
    {
        return (bool) preg_match('/^\d+(-\d+)*$/', trim($texte));
    }

    /** 0 pour un PG du tabagn's montré en premier, 1 pour les autres. */
    public static function rangTbk(Pg $pg): int
    {
        $premier = self::tbkEnPremier();

        return $premier !== '' && Str::lower(trim((string) $pg->tbk)) === $premier ? 0 : 1;
    }

    /** L'ordre commun, en PHP : le tabagn's en premier, puis la prom's la plus récente. */
    public static function comparer(Pg $a, Pg $b): int
    {
        return (self::rangTbk($a) <=> self::rangTbk($b)) ?: ((int) $b->promo <=> (int) $a->promo);
    }

    private static function tbkEnPremier(): string
    {
        return Str::lower(trim((string) Reglages::valeur('annuaire.tbk_en_premier')));
    }

    /**
     * Assez de texte pour lancer la recherche : deux caractères, ou un
     * numéro de fam's (« 7 » est une vraie fam's).
     */
    public static function assezLongue(?string $texte): bool
    {
        $texte = trim((string) $texte);

        return mb_strlen($texte) >= 2 || self::estUneFams($texte);
    }

    public static function appliquer(Builder $requete, ?string $texte, bool $avecEmail = true): Builder
    {
        $texte = trim((string) $texte);
        if ($texte === '') {
            return $requete;
        }

        // Le même ordre en SQL, posé ici pour passer avant le tri et la limite de l'appelant.
        $requete->orderByRaw('CASE WHEN tbk = ? THEN 0 ELSE 1 END', [self::tbkEnPremier()])
            ->orderByRaw('CAST(promo AS UNSIGNED) DESC');

        if (self::estUneFams($texte)) {
            // On cherche dans la liste déjà filtrée (comptes actifs, entité…) :
            // la fam's exacte d'abord, le reste seulement s'il n'y en a pas.
            $exacte = fn (Builder $q) => self::fams($q, $texte);
            if ((clone $requete)->where($exacte)->exists()) {
                return $requete->where($exacte);
            }
        }

        $mots = preg_split('/\s+/', $texte) ?: [];
        $plusieursMots = count($mots) > 1;

        return $requete->where(function (Builder $q) use ($mots, $plusieursMots, $avecEmail) {
            foreach ($mots as $mot) {
                $q->where(function (Builder $q) use ($mot, $plusieursMots, $avecEmail) {
                    if ($plusieursMots && self::estUneFams($mot)) {
                        // Avec d'autres mots, un numéro est une fam's ou une prom's exacte.
                        self::fams($q, $mot);
                        $q->orWhere('promo', $mot);

                        return;
                    }
                    if ($plusieursMots && preg_match('/^([a-z]+)(\d+)$/i', $mot, $m)) {
                        // « Cl224 » : le tabagn's et la prom's, comme dans « Buque 93 Cl224 ».
                        $q->where(fn (Builder $q) => $q->where('tbk', $m[1])->where('promo', $m[2]));
                    }
                    // « ’ » du téléphone et « ' » du clavier : l'une trouve l'autre (« _ » = un caractère quelconque).
                    $mot = str_replace(["'", '’'], '_', $mot);
                    $q->orWhere('buque', 'like', "%$mot%")
                        ->orWhere('fams', 'like', "%$mot%")
                        ->orWhere('prenom', 'like', "%$mot%")
                        ->orWhere('nom', 'like', "%$mot%")
                        ->orWhere('promo', 'like', "%$mot%");
                    if ($avecEmail) {
                        $q->orWhere('email', 'like', "%$mot%");
                    }
                });
            }
        });
    }

    /**
     * La fam's exacte. Un numéro trouve aussi les fam's doubles qui le
     * contiennent (« 36 » trouve « 35-36 ») ; une fam's double tapée en
     * entier ne trouve qu'elle. Les espaces autour du tiret sont ignorés.
     */
    private static function fams(Builder $q, string $fams): void
    {
        $colonne = "REPLACE(fams, ' ', '')";

        $q->orWhere(function (Builder $q) use ($colonne, $fams) {
            $q->whereRaw("$colonne = ?", [$fams]);
            if (! str_contains($fams, '-')) {
                $q->orWhereRaw("$colonne like ?", [$fams.'-%'])
                    ->orWhereRaw("$colonne like ?", ['%-'.$fams])
                    ->orWhereRaw("$colonne like ?", ['%-'.$fams.'-%']);
            }
        });
    }

    /**
     * Pour surligner ce que la recherche a trouvé : le texte coupé en morceaux,
     * chacun marqué « trouvé » ou non. Sans accent, majuscule ni apostrophe,
     * comme la recherche : « foys » surligne « Foy’s », « zebu » surligne « Zébu ».
     *
     * @return list<array{0: string, 1: bool}>
     */
    public static function morceaux(?string $texte, ?string $recherche): array
    {
        $texte = (string) $texte;
        $caracteres = mb_str_split($texte);
        $mots = array_filter(array_map(fn ($m) => self::simplifier($m), preg_split('/\s+/', trim((string) $recherche)) ?: []));
        if ($texte === '' || $mots === []) {
            return $texte === '' ? [] : [[$texte, false]];
        }

        // Le texte simplifié, et pour chacun de ses caractères, sa place dans le texte d'origine.
        $simple = '';
        $origine = [];
        foreach ($caracteres as $i => $caractere) {
            foreach (str_split(self::simplifier($caractere)) as $octet) {
                $simple .= $octet;
                $origine[] = $i;
            }
        }

        $trouve = array_fill(0, count($caracteres), false);
        foreach ($mots as $mot) {
            $depart = 0;
            while ($simple !== '' && ($position = strpos($simple, $mot, $depart)) !== false) {
                for ($i = $origine[$position]; $i <= $origine[$position + strlen($mot) - 1]; $i++) {
                    $trouve[$i] = true;
                }
                $depart = $position + strlen($mot);
            }
        }

        $morceaux = [];
        foreach ($caracteres as $i => $caractere) {
            if ($morceaux !== [] && $morceaux[array_key_last($morceaux)][1] === $trouve[$i]) {
                $morceaux[array_key_last($morceaux)][0] .= $caractere;
            } else {
                $morceaux[] = [$caractere, $trouve[$i]];
            }
        }

        return $morceaux;
    }

    /** Minuscules sans accent ni apostrophe (« Foy’s » → « foys »). */
    private static function simplifier(string $texte): string
    {
        return str_replace(["'", '’'], '', Str::lower(Str::ascii($texte)));
    }
}
