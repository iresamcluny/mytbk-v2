<?php

namespace App\Domaines\Stats;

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
     *     heures: array<int, array{quantite: int, centimes: int}>
     * }
     */
    public function pour(Pians $bar, string $debut, string $fin): array
    {
        $entite = $bar->entite;
        [$du, $au] = $this->bornes($debut, $fin);

        $buquages = fn () => Mouvement::de($entite)->getQuery()
            ->from('mouvements as m')
            ->where('m.pians_id', $bar->id)
            ->where('m.type', TypeMouvement::Conso->value)
            ->whereBetween('m.effectue_le', [$du, $au])
            ->whereNotExists(fn (Builder $q) => $q->from('mouvements as a')->whereColumn('a.annule_mouvement_id', 'm.id'));

        $lignes = $buquages()
            ->join('buquage_lignes as l', 'l.mouvement_id', '=', 'm.id')
            ->get(['m.effectue_le', 'l.libelle', 'l.quantite', 'l.prix_unitaire_centimes', 'l.volume_cl']);

        $produits = [];
        $heures = array_fill(0, 24, ['quantite' => 0, 'centimes' => 0]);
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

            $h = (int) Carbon::parse($l->effectue_le)->format('G');
            $heures[$h]['quantite'] += $l->quantite;
            $heures[$h]['centimes'] += $centimes;

            $total += $centimes;
            $cl += $volume;
        }

        return [
            'buquages' => $buquages()->count(),
            'centimes' => $total,
            'centilitres' => $cl,
            'produits' => collect($produits)->sortByDesc('quantite')->values(),
            'heures' => $heures,
        ];
    }

    /** Du jour de début 00:00:00 au jour de fin 23:59:59 (inclus). @return array{0: string, 1: string} */
    public function bornes(string $debut, string $fin): array
    {
        return [
            Carbon::parse($debut)->startOfDay()->toDateTimeString(),
            Carbon::parse($fin)->endOfDay()->toDateTimeString(),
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
