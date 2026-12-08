<?php

namespace App\Domaines\Exances;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Le compte à rebours des exances, affiché à l'accueil.
 *
 * - L'admin règle la date de l'exance 0 (réglage « exances.date »).
 * - Le compteur est le nombre de jours qui restent avant cette date.
 * - Chaque jour, on fête l'exance des PG des deux dernières prom's du
 *   tabagn's (réglages « exances.tbk » et « exances.nombre_promos ») dont le
 *   numéro de fam's vaut le compteur. Pour une fam's double (« 12-45 »), on
 *   prend le premier numéro.
 * - Le compteur n'apparaît qu'à partir du jour où il atteint la plus grosse
 *   fam's de ces prom's, et disparaît après l'exance 0.
 */
class CalendrierExances
{
    /**
     * @return null|array{compteur: int, date: Carbon, promos: list<string>, pg: Collection<int, Pg>}
     */
    public function duJour(?Carbon $aujourdhui = null): ?array
    {
        $date = Reglages::valeur('exances.date');
        if (! $date) {
            return null;
        }

        // Dates en français (« 15 février 2027 »), quelle que soit la langue de l'appli.
        $date = Carbon::createFromFormat('Y-m-d', $date)->locale('fr')->startOfDay();
        $aujourdhui = ($aujourdhui ?? now())->copy()->startOfDay();
        $compteur = (int) $aujourdhui->diffInDays($date, false);

        $promos = $this->dernieresPromos();
        $pgs = Pg::query()
            ->where('tbk', Reglages::valeur('exances.tbk'))
            ->whereIn('promo', $promos)
            ->where('etat', '!=', EtatCompte::Archive->value)
            ->get()
            ->filter(fn (Pg $pg) => self::numeroDeFams($pg->fams) !== null);

        $plusGrosseFams = (int) $pgs->max(fn (Pg $pg) => self::numeroDeFams($pg->fams));
        if ($compteur < 0 || $compteur > $plusGrosseFams) {
            return null;
        }

        return [
            'compteur' => $compteur,
            'date' => $date,
            'promos' => $promos,
            'pg' => $pgs->filter(fn (Pg $pg) => self::numeroDeFams($pg->fams) === $compteur)
                ->sortBy([['promo', 'asc'], ['buque', 'asc']])
                ->values(),
        ];
    }

    /** « 92 » → 92 ; « 12-45 » → 12 ; vide ou sans chiffre → null. */
    public static function numeroDeFams(?string $fams): ?int
    {
        return preg_match('/^\s*(\d+)/', (string) $fams, $m) ? (int) $m[1] : null;
    }

    /** @return list<string> les dernières prom's présentes au tabagn's (la plus récente en dernier) */
    private function dernieresPromos(): array
    {
        return Pg::query()
            ->where('tbk', Reglages::valeur('exances.tbk'))
            ->whereNotNull('promo')
            ->distinct()
            ->pluck('promo')
            ->filter(fn ($promo) => ctype_digit((string) $promo))
            ->sortDesc(SORT_NUMERIC)
            ->take((int) Reglages::valeur('exances.nombre_promos'))
            ->sort(SORT_NUMERIC)
            ->values()
            ->all();
    }
}
