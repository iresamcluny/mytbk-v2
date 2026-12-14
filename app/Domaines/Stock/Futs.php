<?php

namespace App\Domaines\Stock;

use App\Domaines\Argent\BuquageLigne;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\Produit;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Où en sont les fûts d'un bar (étape 4). Un bar peut avoir plusieurs sortes
 * de fûts en même temps (blonde, IPA…) : chacun est un article de stock avec
 * un volume, et les consos (pression, pinte) disent de quel fût elles sortent.
 *
 * Calcul, sans rien stocker de plus : le fût en perce est celui de la
 * dernière percussion, tant qu'on ne l'a pas déclaré vide.
 *   restant = volume d'un fût − volume des consos liées vendues depuis sa percussion
 * Un buquage annulé ne compte pas, donc le fût « se remplit » à l'annulation.
 * Un fût déclaré vide (ou une nouvelle percussion) ferme le fût : ce qui reste
 * théoriquement est l'écart des stats.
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
        $seuil = (int) Reglages::valeur('stock.fut_alerte_pourcent');

        return $articles->map(function (ArticleStock $a) use ($bar, $stock, $seuil) {
            $enReserve = max(0, $stock[$a->id] ?? 0);
            $courant = $this->segments($a)->last();
            if ($courant === null || $courant['fin'] !== null) {
                return ['article' => $a, 'restantCl' => null, 'pourcent' => null, 'etat' => 'aucun', 'enReserve' => $enReserve];
            }

            $restant = $a->fut_volume_cl - $this->serviCl($bar, $a, $courant['debut']);
            $pourcent = (int) round(max(0, min($restant, $a->fut_volume_cl)) / $a->fut_volume_cl * 100);
            $etat = $restant <= 0 ? 'vide' : ($pourcent <= $seuil ? 'bas' : 'ok');

            return ['article' => $a, 'restantCl' => $restant, 'pourcent' => $pourcent, 'etat' => $etat, 'enReserve' => $enReserve];
        });
    }

    /**
     * Les fûts successifs d'un article, du plus ancien au plus récent. Un fût
     * commence à une percussion et finit à la percussion suivante ou quand on
     * le déclare vide (les mouvements annulés ne comptent pas).
     *
     * @return Collection<int, array{debut: Carbon, fin: ?Carbon, fini_par: ?string}> fini_par : « vide », « percussion » ou null (en perce)
     */
    public function segments(ArticleStock $fut): Collection
    {
        $annules = MouvementStock::whereNotNull('annule_mouvement_stock_id')->select('annule_mouvement_stock_id');
        $evenements = MouvementStock::where('article_id', $fut->id)
            ->whereIn('type', [TypeMouvementStock::Percussion, TypeMouvementStock::FutVide])
            ->whereNotIn('id', $annules)
            ->orderBy('id')
            ->get();

        $segments = [];
        foreach ($evenements as $e) {
            $dernier = array_key_last($segments);
            if ($dernier !== null && $segments[$dernier]['fin'] === null) {
                $segments[$dernier]['fin'] = $e->created_at;
                $segments[$dernier]['fini_par'] = $e->type === TypeMouvementStock::FutVide ? 'vide' : 'percussion';
            }
            if ($e->type === TypeMouvementStock::Percussion) {
                $segments[] = ['debut' => $e->created_at, 'fin' => null, 'fini_par' => null];
            }
        }

        return collect($segments);
    }

    /** Y a-t-il un fût en perce (non déclaré vide) pour cet article ? */
    public function enPerce(ArticleStock $fut): bool
    {
        $courant = $this->segments($fut)->last();

        return $courant !== null && $courant['fin'] === null;
    }

    /**
     * Litres par fût sur une période, pour les stats : volume servi (consos
     * liées), fûts percutés, fûts déclarés vides, et l'écart des fûts finis
     * (volume du fût − volume servi : mousse, fond de fût, fuite…).
     *
     * @return Collection<int, array{article: ArticleStock, serviCl: int, percutes: int, vides: int, ecartCl: int}>
     */
    public function stats(Pians $bar, CarbonInterface $du, CarbonInterface $au): Collection
    {
        return ArticleStock::where('pians_id', $bar->id)->whereNotNull('fut_volume_cl')->orderBy('nom')->get()->map(function (ArticleStock $a) use ($bar, $du, $au) {
            $segments = $this->segments($a);
            $dansLaPeriode = $segments->filter(fn ($s) => $s['debut']->between($du, $au));
            $finis = $dansLaPeriode->filter(fn ($s) => $s['fini_par'] === 'vide');

            return [
                'article' => $a,
                'serviCl' => $this->serviCl($bar, $a, $du, $au),
                'percutes' => $dansLaPeriode->count(),
                'vides' => $finis->count(),
                'ecartCl' => (int) $finis->sum(fn ($s) => $a->fut_volume_cl - $this->serviCl($bar, $a, $s['debut'], $s['fin'])),
            ];
        })->filter(fn ($l) => $l['serviCl'] > 0 || $l['percutes'] > 0)->values();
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
    private function serviCl(Pians $bar, ArticleStock $fut, CarbonInterface $depuis, ?CarbonInterface $jusqua = null): int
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
            ->when($jusqua, fn ($q) => $q->where('m.enregistre_le', '<', $jusqua))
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
