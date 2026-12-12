<?php

namespace App\Domaines\Stock;

use App\Domaines\Argent\BuquageLigne;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\Produit;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Où en sont les fûts d'un bar (étape 4). Un bar peut avoir plusieurs sortes
 * de fûts en même temps (blonde, IPA…) : chacun est un article de stock avec
 * un volume, et les consos (pression, pinte) disent de quel fût elles sortent.
 *
 * Calcul, sans rien stocker de plus :
 *   en perce = (fûts percutés, sans les percussions annulées) × volume d'un fût
 *   servi    = volume des consos liées vendues depuis la première de ces percussions
 *   restant  = en perce − servi
 * Un buquage annulé ne compte pas, donc le fût « se remplit » à l'annulation.
 * Un restant négatif veut dire que le fût suivant est déjà entamé.
 */
class Futs
{
    /**
     * etat : « vide » (fût à changer), « bas » (sous le seuil), « ok », ou « aucun » (aucun fût en perce).
     *
     * @return Collection<int, array{article: ArticleStock, restantCl: ?int, pourcent: ?int, etat: string, enReserve: int}>
     */
    public function etat(Pians $bar): Collection
    {
        $articles = ArticleStock::where('pians_id', $bar->id)->where('actif', true)->whereNotNull('fut_volume_cl')->orderBy('nom')->get();
        if ($articles->isEmpty()) {
            return collect();
        }

        $stock = app(Stock::class)->quantites($bar);
        $annules = MouvementStock::whereNotNull('annule_mouvement_stock_id')->select('annule_mouvement_stock_id');
        $seuil = (int) Reglages::valeur('stock.fut_alerte_pourcent');

        return $articles->map(function (ArticleStock $a) use ($bar, $stock, $annules, $seuil) {
            $percussions = MouvementStock::where('article_id', $a->id)
                ->where('type', TypeMouvementStock::Percussion)
                ->whereNotIn('id', $annules)
                ->orderBy('created_at')
                ->get();

            $enReserve = max(0, $stock[$a->id] ?? 0);
            if ($percussions->isEmpty()) {
                return ['article' => $a, 'restantCl' => null, 'pourcent' => null, 'etat' => 'aucun', 'enReserve' => $enReserve];
            }

            $total = $percussions->count() * $a->fut_volume_cl;
            $restant = $total - $this->serviCl($bar, $a, $percussions->first()->created_at);
            $pourcent = (int) round(max(0, min($restant, $a->fut_volume_cl)) / $a->fut_volume_cl * 100);
            $etat = $restant <= 0 ? 'vide' : ($pourcent <= $seuil ? 'bas' : 'ok');

            return ['article' => $a, 'restantCl' => $restant, 'pourcent' => $pourcent, 'etat' => $etat, 'enReserve' => $enReserve];
        });
    }

    /**
     * Les fûts à percuter avant de buquer ce panier : ceux dont une conso est
     * dans le panier, qui n'ont aucun fût en perce (ou dont le fût est fini)
     * et dont il reste au moins un fût en stock.
     *
     * @param  list<array{id: int, qte: int}>  $panier
     * @return Collection<int, array{article: ArticleStock, restantCl: ?int, pourcent: ?int, etat: string, enReserve: int}>
     */
    public function aPercuter(Pians $bar, array $panier): Collection
    {
        $ids = array_map(fn ($l) => (int) ($l['id'] ?? 0), $panier);
        $futIds = Produit::where('pians_id', $bar->id)->whereIn('id', $ids)->whereNotNull('fut_article_id')->pluck('fut_article_id')->unique();
        if ($futIds->isEmpty()) {
            return collect();
        }

        return $this->etat($bar)
            ->filter(fn ($l) => $futIds->contains($l['article']->id) && in_array($l['etat'], ['aucun', 'vide'], true) && $l['enReserve'] >= 1)
            ->values();
    }

    /** Volume (cl) des consos liées au fût, vendues depuis cette date, buquages annulés exclus. */
    private function serviCl(Pians $bar, ArticleStock $fut, $depuis): int
    {
        $produits = Produit::where('fut_article_id', $fut->id)->pluck('id');
        if ($produits->isEmpty()) {
            return 0;
        }

        $connexion = BuquageLigne::de($bar->entite);

        return (int) $connexion->getQuery()
            ->from('buquage_lignes as l')
            ->join('mouvements as m', 'm.id', '=', 'l.mouvement_id')
            ->where('m.pians_id', $bar->id)
            ->where('m.type', TypeMouvement::Conso->value)
            ->where('m.enregistre_le', '>=', $depuis)
            ->whereIn('l.produit_id', $produits)
            ->whereNotExists(fn (Builder $q) => $q->from('mouvements as a')->whereColumn('a.annule_mouvement_id', 'm.id'))
            ->sum($connexion->getConnection()->raw('l.quantite * COALESCE(l.volume_cl, 0)'));
    }

    /** 1250 cl → « 12,5 L » */
    public static function formater(int $centilitres): string
    {
        return number_format(max(0, $centilitres) / 100, 1, ',', "\u{202F}").' L';
    }
}
