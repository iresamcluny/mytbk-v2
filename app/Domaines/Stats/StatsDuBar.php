<?php

namespace App\Domaines\Stats;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Harpags\EcritureCsv;
use App\Domaines\Pians\Pians;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Les stats d'un bar sur une période (§ 5) : ce qui s'est vendu, par conso
 * et par heure, avec les litres. Lecture seule du journal.
 *
 * - Seuls les buquages (TypeMouvement::Conso) du bar comptent, sauf ceux
 *   annulés.
 * - Le détail vient de `buquage_lignes` : le nom et le prix sont ceux du
 *   moment de la vente, même si la conso a changé depuis.
 * - Les litres ne comptent que les consos qui ont un volume.
 * - Les dates sont inclusives (du premier jour 00:00 au dernier jour 23:59).
 */
class StatsDuBar
{
    /**
     * @return array{
     *     buquages: int, centimes: int, centilitres: int,
     *     produits: Collection<int, array{libelle: string, quantite: int, centimes: int, centilitres: int}>,
     *     heures: array<int, array{quantite: int, centimes: int}>,
     *     parHeure: array{totaux: array<int, int>, lignes: list<array{libelle: string, heures: array<int, int>, total: int}>, de: int, a: int, max: int, pic: ?array{heure: int, quantite: int, libelle: string, part: int}}
     * }
     */
    public function pour(Pians $bar, string $debut, string $fin): array
    {
        $buquages = fn () => $this->buquages($bar->entite, $debut, $fin)->where('m.pians_id', $bar->id);

        $lignes = $buquages()
            ->join('buquage_lignes as l', 'l.mouvement_id', '=', 'm.id')
            ->get(['m.effectue_le', 'l.libelle', 'l.quantite', 'l.prix_unitaire_centimes', 'l.volume_cl']);

        $produits = [];
        $heures = array_fill(0, 24, ['quantite' => 0, 'centimes' => 0]);
        $croise = [];
        $heuresLocales = [];
        $total = 0;
        $cl = 0;

        foreach ($lignes as $l) {
            $centimes = $l->quantite * $l->prix_unitaire_centimes;
            $volume = $l->quantite * (int) $l->volume_cl;

            $p = $produits[$l->libelle] ?? ['libelle' => $l->libelle, 'quantite' => 0, 'centimes' => 0, 'centilitres' => 0];
            $p['quantite'] += $l->quantite;
            $p['centimes'] += $centimes;
            $p['centilitres'] += $volume;
            $produits[$l->libelle] = $p;

            // L'heure est celle de l'école, pas l'UTC de la base. Convertie une fois par heure de la période,
            // pas une fois par vente : une année d'un bar en compte des dizaines de milliers.
            $h = $heuresLocales[substr($l->effectue_le, 0, 13)] ??= (int) Horloge::local(Carbon::parse($l->effectue_le))->format('G');
            $heures[$h]['quantite'] += $l->quantite;
            $heures[$h]['centimes'] += $centimes;
            $croise[$l->libelle][$h] = ($croise[$l->libelle][$h] ?? 0) + $l->quantite;

            $total += $centimes;
            $cl += $volume;
        }

        return [
            'buquages' => $buquages()->count(),
            'centimes' => $total,
            'centilitres' => $cl,
            'produits' => collect($produits)->sortByDesc('quantite')->values(),
            'heures' => $heures,
            'parHeure' => $this->parHeure($croise),
        ];
    }

    /**
     * Les ventes d'une entité sur une période, tous bars confondus, sans les
     * annulées (table « m »). C'est la règle commune aux stats d'un bar et au
     * suivi de tous les bars par les harpag's.
     */
    public function buquages(Entite $entite, string $debut, string $fin): Builder
    {
        return Mouvement::de($entite)->getQuery()
            ->from('mouvements as m')
            ->whereNotNull('m.pians_id')
            ->where('m.type', TypeMouvement::Conso->value)
            ->whereBetween('m.effectue_le', $this->bornes($debut, $fin))
            ->whereNotExists(fn (Builder $q) => $q->from('mouvements as a')->whereColumn('a.annule_mouvement_id', 'm.id'));
    }

    /**
     * Quoi se boit à chaque heure : une ligne par conso (les plus vendues, le
     * reste regroupé en « Autres »), une colonne par heure, de la première à
     * la dernière heure où il s'est vendu quelque chose.
     *
     * @param  array<string, array<int, int>>  $croise  libellé → heure → quantité
     */
    public function parHeure(array $croise, int $lignesMax = 8): array
    {
        $lignes = [];
        foreach ($croise as $libelle => $parHeure) {
            $heures = array_replace(array_fill(0, 24, 0), $parHeure);
            $lignes[] = ['libelle' => (string) $libelle, 'heures' => $heures, 'total' => array_sum($heures)];
        }
        usort($lignes, fn ($a, $b) => $b['total'] <=> $a['total']);

        if (count($lignes) > $lignesMax) {
            $reste = array_slice($lignes, $lignesMax - 1);
            $autres = array_fill(0, 24, 0);
            foreach ($reste as $r) {
                foreach ($r['heures'] as $h => $q) {
                    $autres[$h] += $q;
                }
            }
            $lignes = array_slice($lignes, 0, $lignesMax - 1);
            $lignes[] = ['libelle' => 'Autres', 'heures' => $autres, 'total' => array_sum($autres)];
        }

        $parHeureTotal = array_fill(0, 24, 0);
        foreach ($lignes as $l) {
            foreach ($l['heures'] as $h => $q) {
                $parHeureTotal[$h] += $q;
            }
        }
        $actives = array_keys(array_filter($parHeureTotal));
        $pic = null;
        if ($actives) {
            $heurePic = array_search(max($parHeureTotal), $parHeureTotal, true);
            $top = collect($lignes)->sortByDesc(fn ($l) => $l['heures'][$heurePic])->first();
            $pic = ['heure' => $heurePic, 'quantite' => $parHeureTotal[$heurePic], 'libelle' => $top['libelle'], 'part' => $top['heures'][$heurePic]];
        }

        return [
            'lignes' => $lignes,
            'totaux' => $parHeureTotal,
            'de' => $actives ? min($actives) : 0,
            'a' => $actives ? max($actives) : 0,
            'max' => max(1, ...array_map(fn ($l) => max($l['heures']), $lignes ?: [['heures' => [0]]])),
            'pic' => $pic,
        ];
    }

    /** Du jour de début 00:00 au jour de fin 23:59:59 (inclus), à l'heure de l'école, en instants UTC comme la base. @return array{0: string, 1: string} */
    public function bornes(string $debut, string $fin): array
    {
        return [
            Horloge::debutDuJour($debut)->toDateTimeString(),
            Horloge::finDuJour($fin)->toDateTimeString(),
        ];
    }

    /** Le CSV des ventes par conso, pour Excel ou LibreOffice. */
    public function csv(array $stats): string
    {
        $csv = EcritureCsv::entete(['Conso', 'Quantité', 'Montant (€)', 'Litres']);
        foreach ($stats['produits'] as $p) {
            $csv .= EcritureCsv::ligne([
                $p['libelle'],
                $p['quantite'],
                EcritureCsv::euros($p['centimes']),
                number_format($p['centilitres'] / 100, 2, ',', ''),
            ]);
        }

        return $csv;
    }
}
