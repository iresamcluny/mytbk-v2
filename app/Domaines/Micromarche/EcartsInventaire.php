<?php

namespace App\Domaines\Micromarche;

use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Stock\Inventaire;
use App\Domaines\Stock\MouvementStock;
use App\Domaines\Stock\Stock;
use App\Domaines\Stock\TypeMouvementStock;
use Illuminate\Support\Collection;

/**
 * Le suivi des écarts d'inventaire du micromarché (§ 5 ter, « contre les
 * oublis et la fraude »).
 *
 * En libre-service, l'écart entre le stock théorique et le stock compté, c'est
 * ce qui n'a pas été scanné : oublis ou vols. Pour chaque inventaire, on
 * compare ce qui manque à ce qui s'est vendu depuis le précédent :
 *
 *   taux = manquants / (articles vendus + manquants)
 *
 * en nombre d'articles, donc sans dépendre des prix. Au-dessus du seuil
 * `micromarche.ecart_alerte_pourcent`, l'écran le signale : « renforce »
 * (inventaires plus fréquents, rappel affiché sur place, présence aux heures
 * de pointe).
 *
 * Lecture seule : les écarts sont les mouvements de stock de type inventaire,
 * jamais modifiés. Les lignes d'un inventaire annulé ne comptent pas. Les
 * écarts sont valorisés au prix d'achat moyen d'aujourd'hui.
 */
class EcartsInventaire
{
    public function __construct(private Stock $stock) {}

    /**
     * Les derniers inventaires, du plus récent au plus ancien.
     *
     * @return Collection<int, array{
     *     inventaire: Inventaire, manquants: int, surplus: int, vendus: int, taux: ?float, alerte: bool,
     *     manquantsCentimes: int, surplusCentimes: int, articles: list<array{nom: string, ecart: int}>
     * }>
     */
    public function releves(Pians $bar, int $limite = 12): Collection
    {
        $inventaires = Inventaire::where('pians_id', $bar->id)->orderByDesc('id')->limit($limite + 1)->get();
        $prix = $this->stock->prixAchatMoyens($bar->id);
        $seuil = (int) Reglages::valeur('micromarche.ecart_alerte_pourcent');

        return $inventaires->take($limite)->values()->map(function (Inventaire $inventaire, int $i) use ($bar, $inventaires, $prix, $seuil) {
            $precedent = $inventaires->get($i + 1);
            $ecarts = $this->ecartsValables($inventaire);

            $manquants = 0;
            $surplus = 0;
            $manquantsCentimes = 0;
            $surplusCentimes = 0;
            $articles = [];
            foreach ($ecarts as $e) {
                $valeur = abs($e->quantite) * ($prix[$e->article_id] ?? 0);
                if ($e->quantite < 0) {
                    $manquants += -$e->quantite;
                    $manquantsCentimes += $valeur;
                } else {
                    $surplus += $e->quantite;
                    $surplusCentimes += $valeur;
                }
                $articles[] = ['nom' => $e->article->nom, 'ecart' => $e->quantite];
            }
            usort($articles, fn ($a, $b) => $a['ecart'] <=> $b['ecart']);

            $vendus = $this->vendusEntre($bar, $precedent?->created_at, $inventaire->created_at);
            $sorties = $vendus + $manquants;
            $taux = $sorties > 0 ? round(100 * $manquants / $sorties, 1) : null;

            return [
                'inventaire' => $inventaire,
                'manquants' => $manquants,
                'surplus' => $surplus,
                'vendus' => $vendus,
                'taux' => $taux,
                'alerte' => $taux !== null && $taux > $seuil,
                'manquantsCentimes' => $manquantsCentimes,
                'surplusCentimes' => $surplusCentimes,
                'articles' => $articles,
            ];
        });
    }

    /**
     * Les articles vendus (net des achats annulés) entre deux dates.
     */
    private function vendusEntre(Pians $bar, $depuis, $jusqua): int
    {
        $somme = MouvementStock::where('pians_id', $bar->id)
            ->whereIn('type', [TypeMouvementStock::Vente->value, TypeMouvementStock::RetourVente->value])
            ->when($depuis, fn ($q) => $q->where('created_at', '>', $depuis))
            ->where('created_at', '<=', $jusqua)
            ->sum('quantite');

        return max(0, -(int) $somme);
    }

    /**
     * Les écarts d'un inventaire qui n'ont pas été annulés.
     *
     * @return Collection<int, MouvementStock>
     */
    private function ecartsValables(Inventaire $inventaire): Collection
    {
        $annules = MouvementStock::whereNotNull('annule_mouvement_stock_id')->select('annule_mouvement_stock_id');

        return $inventaire->ecarts()->whereNotIn('id', $annules)->with('article')->get();
    }
}
