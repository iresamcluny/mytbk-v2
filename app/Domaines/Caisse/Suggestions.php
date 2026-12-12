<?php

namespace App\Domaines\Caisse;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\BuquageLigne;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Pians\Pians;

/**
 * Ce que la caisse propose pour aller plus vite (§ 5 bis, § 16) :
 *
 * - « Comme d'habitude » : le dernier buquage du client à ce bar ;
 * - « En ce moment » : les consos les plus vendues à cette heure-ci,
 *   sur les 4 dernières semaines.
 */
class Suggestions
{
    /**
     * Le dernier buquage (non annulé) du client à ce bar, avec les consos
     * encore en vente. Vide s'il n'y en a pas.
     *
     * @return list<array{id: int, qte: int}>
     */
    public function commeDHabitude(Pg $client, Pians $bar): array
    {
        $journal = Mouvement::de($bar->entite);

        $dernier = $journal->clone()
            ->where('pg_id', $client->id)
            ->where('pians_id', $bar->id)
            ->where('type', TypeMouvement::Conso)
            ->whereNotIn('id', Mouvement::de($bar->entite)->whereNotNull('annule_mouvement_id')->where('pg_id', $client->id)->select('annule_mouvement_id'))
            ->orderByDesc('id')
            ->first();

        if (! $dernier) {
            return [];
        }

        $enVente = Produit::enVente($bar)->pluck('id')->all();

        return $dernier->lignes()->get()
            ->filter(fn (BuquageLigne $l) => in_array($l->produit_id, $enVente, false))
            ->map(fn (BuquageLigne $l) => ['id' => (int) $l->produit_id, 'qte' => $l->quantite])
            ->values()
            ->all();
    }

    /**
     * Les consos les plus vendues à ce bar dans la même tranche horaire
     * (l'heure actuelle, plus ou moins une heure), sur 28 jours.
     *
     * @return list<int> identifiants des consos
     */
    public function plusVendusMaintenant(Pians $bar, int $combien = 6): array
    {
        $heure = (int) now()->format('G');
        $heures = [($heure + 23) % 24, $heure, ($heure + 1) % 24];

        $ids = BuquageLigne::de($bar->entite)
            ->join('mouvements', 'mouvements.id', '=', 'buquage_lignes.mouvement_id')
            ->where('mouvements.pians_id', $bar->id)
            ->where('mouvements.type', TypeMouvement::Conso)
            ->where('mouvements.effectue_le', '>=', now()->subDays(28))
            ->whereRaw('HOUR(mouvements.effectue_le) IN (?, ?, ?)', $heures)
            ->whereNotNull('buquage_lignes.produit_id')
            ->groupBy('buquage_lignes.produit_id')
            ->orderByRaw('SUM(buquage_lignes.quantite) DESC')
            ->limit($combien * 2)
            ->pluck('buquage_lignes.produit_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // Seulement celles encore en vente.
        $enVente = Produit::enVente($bar)->whereKey($ids)->pluck('id')->all();

        return array_slice(array_values(array_filter($ids, fn ($id) => in_array($id, $enVente, false))), 0, $combien);
    }
}
