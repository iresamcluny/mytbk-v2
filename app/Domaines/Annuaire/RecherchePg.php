<?php

namespace App\Domaines\Annuaire;

use Illuminate\Database\Eloquent\Builder;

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
 */
class RecherchePg
{
    /** Une fam's tapée telle quelle : « 93 », « 35-36 ». */
    public static function estUneFams(string $texte): bool
    {
        return (bool) preg_match('/^\d+(-\d+)*$/', trim($texte));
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
}
