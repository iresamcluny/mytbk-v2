<?php

namespace App\Domaines\Alcoolemie;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Reglages\Reglages;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;

/**
 * L'alcoolémie estimée d'un PG, pour la caisse (§ 2.7).
 *
 * Lit les buquages d'alcool des dernières heures sur les DEUX comptes
 * (Asso et MP : le corps est le même), sans les buquages annulés, et les
 * donne au modèle. Rien n'est gardé : le taux est recalculé à chaque fois.
 *
 * Le poids et le sexe viennent du PG s'il les a renseignés ; sinon les
 * valeurs moyennes des réglages (il n'est pas pénalisé).
 */
class Alcoolemie
{
    public static function actif(): bool
    {
        return (int) Reglages::valeur('alcoolemie.actif') === 1;
    }

    /**
     * @param  list<array{degre_dixiemes: int, volume_cl: ?int, quantite: int}>  $panier  les lignes qu'on s'apprête à servir
     */
    public function statut(Pg $pg, array $panier = [], ?Carbon $maintenant = null): StatutAlcoolemie
    {
        $maintenant ??= now();
        $modele = new ModeleAlcoolemie(ParametresAlcoolemie::depuisReglages());

        return $modele->evaluer(
            $this->boissonsRecentes($pg, $maintenant),
            $maintenant->getTimestamp(),
            $pg->poids_kg,
            $pg->sexe,
            $this->boissonDuPanier($panier, $maintenant),
        );
    }

    /** @return list<Boisson> */
    private function boissonsRecentes(Pg $pg, Carbon $maintenant): array
    {
        $depuis = $maintenant->copy()->subHours((int) Reglages::valeur('alcoolemie.historique_heures'));
        $boissons = [];

        foreach (Entite::cases() as $entite) {
            $lignes = Mouvement::de($entite)->getQuery()
                ->from('mouvements as m')
                ->join('buquage_lignes as l', 'l.mouvement_id', '=', 'm.id')
                ->where('m.pg_id', $pg->id)
                ->where('m.type', TypeMouvement::Conso->value)
                ->where('m.enregistre_le', '>=', $depuis)
                ->where('l.degre_dixiemes', '>', 0)
                ->where('l.volume_cl', '>', 0)
                ->whereNotExists(fn (Builder $q) => $q->from('mouvements as a')->whereColumn('a.annule_mouvement_id', 'm.id'))
                ->get(['m.enregistre_le', 'l.quantite', 'l.volume_cl', 'l.degre_dixiemes']);

            foreach ($lignes as $l) {
                $boissons[] = new Boisson(
                    Carbon::parse($l->enregistre_le)->getTimestamp(),
                    ModeleAlcoolemie::grammes((int) $l->volume_cl, (int) $l->degre_dixiemes, (int) $l->quantite),
                );
            }
        }

        return $boissons;
    }

    /** Le panier compte comme une seule boisson servie maintenant (comme l'ancien site). */
    private function boissonDuPanier(array $panier, Carbon $maintenant): ?Boisson
    {
        $grammes = 0.0;
        foreach ($panier as $l) {
            if (($l['degre_dixiemes'] ?? 0) > 0 && ($l['volume_cl'] ?? 0) > 0 && ($l['quantite'] ?? 0) > 0) {
                $grammes += ModeleAlcoolemie::grammes((int) $l['volume_cl'], (int) $l['degre_dixiemes'], (int) $l['quantite']);
            }
        }

        return $grammes > 0 ? new Boisson($maintenant->getTimestamp(), $grammes) : null;
    }
}
