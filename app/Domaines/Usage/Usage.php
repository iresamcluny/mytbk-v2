<?php

namespace App\Domaines\Usage;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Navigation\PageParente;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Mesure d'usage ANONYME : combien de fois une page est ouverte, un bouton
 * cliqué, un choix fait dans « Mon accueil ». Pour savoir quoi mettre en avant
 * ou en retrait.
 *
 * - Un compteur par jour, par type et par clé (table `usage_compteurs`) :
 *   jamais de PG, de session, d'adresse IP ni d'heure précise. Ce n'est donc pas
 *   une donnée personnelle (voir docs/rgpd.md) : pas de bandeau cookies.
 * - Jamais bloquant : une erreur de comptage ne casse pas la page.
 * - Réglages : `usage.actif` (1 = on compte), `usage.conservation_jours`.
 */
class Usage
{
    public const PAGE = 'page';

    public const CLIC = 'clic';

    public const CHOIX = 'choix';

    /** Nombre maximum de clés de clic différentes par jour : un robot ne remplit pas la base. */
    private const CLES_CLIC_MAX = 300;

    public function compter(string $type, string $cle): void
    {
        $cle = mb_substr($cle, 0, 80);
        if (! (bool) Reglages::valeur('usage.actif') || ! $this->cleValable($cle)) {
            return;
        }

        try {
            $jour = Horloge::aujourdhui();

            if ($type === self::CLIC
                && ! DB::table('usage_compteurs')->where(['jour' => $jour, 'type' => $type, 'cle' => $cle])->exists()
                && DB::table('usage_compteurs')->where(['jour' => $jour, 'type' => $type])->count() >= self::CLES_CLIC_MAX) {
                return;
            }

            DB::table('usage_compteurs')->upsert(
                [['jour' => $jour, 'type' => $type, 'cle' => $cle, 'total' => 1]],
                ['jour', 'type', 'cle'],
                ['total' => DB::raw('total + 1')],
            );
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Lettres minuscules, chiffres et . _ - : / seulement (une clé n'est jamais un texte libre). */
    public function cleValable(string $cle): bool
    {
        return (bool) preg_match('#^[a-z0-9][a-z0-9._:/_-]{0,79}$#', $cle);
    }

    /**
     * Les totaux d'un type sur une période (jours de l'école, inclus), du plus au moins utilisé.
     * Pour les pages, celles qui existent mais n'ont aucune visite apparaissent avec 0.
     *
     * @return array<string, int> clé => total
     */
    public function classement(string $type, string $debut, string $fin): array
    {
        $totaux = DB::table('usage_compteurs')
            ->where('type', $type)->whereBetween('jour', [$debut, $fin])
            ->groupBy('cle')->selectRaw('cle, SUM(total) as total')
            ->pluck('total', 'cle')->map(fn ($t) => (int) $t)->all();

        if ($type === self::PAGE) {
            foreach (array_merge(['accueil'], array_keys(PageParente::TABLE)) as $page) {
                $totaux[$page] ??= 0;
            }
        }

        arsort($totaux);

        return $totaux;
    }

    /**
     * Le total par semaine (lundi → dimanche) d'un type, sur une période.
     *
     * @return array<string, int> lundi de la semaine (Y-m-d) => total
     */
    public function parSemaine(string $type, string $debut, string $fin): array
    {
        $semaines = [];
        foreach (DB::table('usage_compteurs')->where('type', $type)->whereBetween('jour', [$debut, $fin])
            ->groupBy('jour')->selectRaw('jour, SUM(total) as total')->pluck('total', 'jour') as $jour => $total) {
            $lundi = Horloge::local(Horloge::debutDuJour((string) $jour))->startOfWeek()->format('Y-m-d');
            $semaines[$lundi] = ($semaines[$lundi] ?? 0) + (int) $total;
        }
        ksort($semaines);

        return $semaines;
    }

    /** Efface les compteurs plus vieux que `usage.conservation_jours`. */
    public function purger(): int
    {
        $limite = Horloge::local(now())->subDays((int) Reglages::valeur('usage.conservation_jours'))->format('Y-m-d');

        return DB::table('usage_compteurs')->where('jour', '<', $limite)->delete();
    }
}
