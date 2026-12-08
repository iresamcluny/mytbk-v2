<?php

namespace App\Domaines\Argent;

use Illuminate\Database\Query\Builder;

/**
 * Ce qu'un PG a consommé depuis la refonte, sur un compte : en euros et en
 * volume. Lecture seule du journal.
 *
 * - Seuls les buquages (TypeMouvement::Conso) comptent, sauf ceux annulés.
 * - Le volume vient du détail des buquages (`buquage_lignes.volume_cl`) :
 *   une conso sans volume (café, impression…) ne compte pas dans les litres.
 * - Les buquages de l'ancien site ne sont pas migrés : le total part de la
 *   refonte.
 */
class TotalConsomme
{
    /** @return array{centimes: int, centilitres: int} */
    public function duPg(Entite $entite, int $pgId): array
    {
        $buquages = Mouvement::de($entite)->getQuery()
            ->from('mouvements as m')
            ->where('m.pg_id', $pgId)
            ->where('m.type', TypeMouvement::Conso->value)
            ->whereNotExists(fn (Builder $q) => $q->from('mouvements as a')->whereColumn('a.annule_mouvement_id', 'm.id'));

        $centimes = -(int) (clone $buquages)->sum('m.montant_centimes');

        $centilitres = (int) (clone $buquages)
            ->join('buquage_lignes as l', 'l.mouvement_id', '=', 'm.id')
            ->sum(Mouvement::de($entite)->getConnection()->raw('l.quantite * COALESCE(l.volume_cl, 0)'));

        return ['centimes' => $centimes, 'centilitres' => $centilitres];
    }

    /** 1250 cl → « 12,5 L » */
    public static function formaterLitres(int $centilitres): string
    {
        return number_format($centilitres / 100, 1, ',', "\u{202F}").' L';
    }
}
