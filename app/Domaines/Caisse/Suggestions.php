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
 * - « Comme d'habitude » : le dernier buquage du client à ce bar.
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
}
