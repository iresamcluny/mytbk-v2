<?php

namespace App\Livewire\Stock;

use App\Domaines\Caisse\ConsoRefusee;
use App\Domaines\Caisse\GestionConsos;
use App\Domaines\Caisse\Produit;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Stock\ArticleStock;
use App\Domaines\Stock\Conditionnement;
use App\Domaines\Stock\Futs;
use App\Domaines\Stock\MouvementStock;
use App\Domaines\Stock\Stock;
use App\Domaines\Stock\StockRefuse;
use App\Domaines\Stock\TypeMouvementStock;
use App\Livewire\Service\BarDuModeService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Stock d'un bar (§ 5 bis) : l'état (quantités, valeur, alertes), la liste
 * de courses, les articles et leurs conditionnements, les pertes et le
 * journal des mouvements. Logique : App\Domaines\Stock\Stock.
 */
#[Title('Stock')]
class EtatStock extends Component
{
    use BarDuModeService;

    // Fiche article
    #[Locked]
    public ?int $articleEdite = null;

    public string $nom = '';

    public string $unite = '';

    public string $seuil = '';

    public string $futLitres = '';

    public string $nomConditionnement = '';

    public string $unitesConditionnement = '';

    public string $eanConditionnement = '';

    /** @var array<int|string, string> codes-barres saisis pour les conditionnements existants */
    public array $codes = [];

    // Perte
    public string $articlePerte = '';

    public string $quantitePerte = '';

    public string $motifPerte = '';

    // Fût déclaré vide
    public string $articleFutVide = '';

    // Percussion d'un fût
    public string $articlePercussion = '';

    public string $tireuse = '';

    /** @var array<int|string, bool> consos à ajouter au stock : id de la conso => cochée */
    public array $aAjouter = [];

    public function mount(): void
    {
        $this->bar();
    }

    private function bar(): Pians
    {
        return $this->barAutorise(Permission::GererStock);
    }

    /** Les consos de la caisse qui ne retirent rien du stock, cochées sauf les pressions. */
    public function ouvrirAjoutConsos(GestionConsos $consos): void
    {
        $this->resetErrorBag();
        $this->aAjouter = $consos->sansStock($this->bar())
            ->mapWithKeys(fn (Produit $p) => [$p->id => ! $p->ressembleAUnePression()])
            ->all();
        $this->modal('ajout-consos')->show();
    }

    public function ajouterLesConsos(GestionConsos $consos): void
    {
        $choisies = $consos->sansStock($this->bar())->filter(fn (Produit $p) => ! empty($this->aAjouter[$p->id]));
        if ($choisies->isEmpty()) {
            $this->addError('ajoutConsos', 'Coche au moins une conso.');

            return;
        }

        try {
            $ajoutees = $choisies->filter(fn (Produit $p) => $consos->suivreEnStock($p, Auth::user()) !== null)->count();
        } catch (ConsoRefusee $e) {
            $this->addError('ajoutConsos', $e->getMessage());

            return;
        }

        $this->modal('ajout-consos')->close();
        $this->reset('aAjouter');
        session()->flash('message', $ajoutees.' conso'.($ajoutees > 1 ? 's reliées' : ' reliée').' au stock. Compte le stock réel dans « Inventaire ».');
    }

    public function editer(?int $id = null): void
    {
        $article = $id ? $this->articleDuBar($id) : null;
        $this->resetErrorBag();
        $this->articleEdite = $article?->id;
        $this->nom = $article?->nom ?? '';
        $this->unite = $article?->unite ?? '';
        $this->seuil = (string) ($article?->seuil_alerte ?? '');
        $this->futLitres = $article?->fut_volume_cl ? str_replace('.', ',', (string) ($article->fut_volume_cl / 100)) : '';
        $this->codes = $article ? $article->conditionnements->mapWithKeys(fn ($c) => [$c->id => (string) $c->ean])->all() : [];
        $this->reset('nomConditionnement', 'unitesConditionnement', 'eanConditionnement');
        $this->modal('article')->show();
    }

    public function enregistrer(Stock $stock): void
    {
        try {
            // Tout ou rien : un code-barres refusé ne laisse pas un article déjà créé, donc en double au second essai.
            $article = DB::transaction(function () use ($stock) {
                $article = $stock->enregistrerArticle($this->bar(), Auth::user(), [
                    'nom' => $this->nom,
                    'unite' => $this->unite,
                    'seuil_alerte' => (int) $this->seuil,
                    'fut_volume_cl' => trim($this->futLitres) === '' ? null : (int) round((float) str_replace(',', '.', $this->futLitres) * 100),
                ], $this->articleEdite ? $this->articleDuBar($this->articleEdite) : null);

                foreach ($this->codes as $id => $ean) {
                    $c = Conditionnement::where('article_id', $article->id)->find($id);
                    if ($c && (string) $c->ean !== trim($ean)) {
                        $stock->definirCode($c, $ean);
                    }
                }

                if (trim($this->nomConditionnement) !== '') {
                    $stock->ajouterConditionnement($article, $this->nomConditionnement, (int) $this->unitesConditionnement, $this->eanConditionnement);
                }

                return $article;
            });
        } catch (StockRefuse $e) {
            $this->addError('article', $e->getMessage());

            return;
        }

        $this->modal('article')->close();
        session()->flash('message', 'Article enregistré : '.$article->nom.'.');
    }

    public function retirerConditionnement(int $id): void
    {
        $c = Conditionnement::where('pians_id', $this->bar()->id)->findOrFail($id);
        if ($c->unites === 1 && Conditionnement::where('article_id', $c->article_id)->count() === 1) {
            $this->addError('article', 'Un article garde au moins un conditionnement.');

            return;
        }
        $c->delete();
        unset($this->codes[$id]);
    }

    public function masquer(int $id): void
    {
        $article = $this->articleDuBar($id);
        $article->update(['actif' => false]);
        session()->flash('message', "« {$article->nom} » n’est plus suivi. Son historique reste.");
    }

    public function ouvrirPerte(int $id): void
    {
        $this->articlePerte = (string) $id;
        $this->reset('quantitePerte', 'motifPerte');
        $this->resetErrorBag();
        $this->modal('perte')->show();
    }

    public function enregistrerPerte(Stock $stock): void
    {
        try {
            $stock->perte($this->articleDuBar((int) $this->articlePerte), (int) $this->quantitePerte, $this->motifPerte, Auth::user());
        } catch (StockRefuse $e) {
            $this->addError('perte', $e->getMessage());

            return;
        }
        $this->modal('perte')->close();
        session()->flash('message', 'Perte enregistrée.');
    }

    public function ouvrirPercussion(int $id): void
    {
        $this->articlePercussion = (string) $id;
        $this->tireuse = '';
        $this->resetErrorBag();
        $this->modal('percussion')->show();
    }

    public function ouvrirFutVide(int $id): void
    {
        $this->articleFutVide = (string) $id;
        $this->resetErrorBag();
        $this->modal('fut-vide')->show();
    }

    public function viderFut(Stock $stock, bool $percuterLeSuivant): void
    {
        try {
            $article = $this->articleDuBar((int) $this->articleFutVide);
            $stock->viderFut($article, Auth::user(), $percuterLeSuivant);
        } catch (StockRefuse $e) {
            $this->addError('futVide', $e->getMessage());

            return;
        }
        $this->modal('fut-vide')->close();
        session()->flash('message', $percuterLeSuivant ? "« {$article->nom} » vide, le suivant est percuté." : "« {$article->nom} » déclaré vide. Une erreur ? « Annuler » dans les derniers mouvements.");
    }

    public function percuter(Stock $stock): void
    {
        try {
            $article = $this->articleDuBar((int) $this->articlePercussion);
            $stock->percuter($article, Auth::user(), $this->tireuse);
        } catch (StockRefuse $e) {
            $this->addError('percussion', $e->getMessage());

            return;
        }
        $this->modal('percussion')->close();
        session()->flash('message', "« {$article->nom} » percuté. Une erreur ? « Annuler » dans les derniers mouvements.");
    }

    public function annulerMouvement(int $id, Stock $stock): void
    {
        $mouvement = MouvementStock::where('pians_id', $this->bar()->id)->findOrFail($id);
        try {
            $stock->annuler($mouvement, Auth::user(), 'Corrigé depuis le journal du stock');
            session()->flash('message', 'Mouvement annulé.');
        } catch (StockRefuse $e) {
            session()->flash('erreur', $e->getMessage());
        }
    }

    public function render(Stock $stock, Futs $futs, GestionConsos $consos)
    {
        $bar = $this->bar();
        $etat = $stock->etat($bar);
        $mouvements = MouvementStock::where('pians_id', $bar->id)->with('article', 'auteur')->latest('id')->limit(15)->get();
        // Seulement les annulations des mouvements affichés.
        $annules = MouvementStock::whereIn('annule_mouvement_stock_id', $mouvements->pluck('id'))->pluck('annule_mouvement_stock_id')->all();

        return view('ecrans.stock.etat', [
            'bar' => $bar,
            'etat' => $etat,
            'consosSansStock' => $consos->sansStock($bar),
            'valeurTotale' => $etat->sum('valeur'),
            'futs' => $futs->etat($bar)->keyBy(fn ($l) => $l['article']->id),
            'courses' => $stock->listeDeCourses($bar, $etat),
            'mouvements' => $mouvements,
            'annules' => array_flip($annules),
            'corrigeables' => [TypeMouvementStock::Reception, TypeMouvementStock::Inventaire, TypeMouvementStock::Perte, TypeMouvementStock::Percussion, TypeMouvementStock::FutVide],
            'articleEnCours' => $this->articleEdite ? ArticleStock::with('conditionnements')->find($this->articleEdite) : null,
        ]);
    }

    private function articleDuBar(int $id): ArticleStock
    {
        return ArticleStock::where('pians_id', $this->bar()->id)->with('conditionnements')->findOrFail($id);
    }
}
