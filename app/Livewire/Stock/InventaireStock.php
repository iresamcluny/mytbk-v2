<?php

namespace App\Livewire\Stock;

use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Stock\Inventaire;
use App\Domaines\Stock\Saisie;
use App\Domaines\Stock\Stock;
use App\Domaines\Stock\StockRefuse;
use App\Livewire\Service\BarDuModeService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Inventaire (§ 5 bis) : on compte le stock réel, à la main ou en scannant
 * chaque article (un scan ajoute les articles de son conditionnement), puis
 * on valide. Les écarts avec le stock théorique sont enregistrés et valorisés.
 */
#[Title('Inventaire')]
class InventaireStock extends Component
{
    use BarDuModeService;

    /** @var array<int|string, string> id de l'article => quantité comptée */
    public array $comptes = [];

    public bool $scanUtilise = false;

    #[Locked]
    public ?int $dernierInventaire = null;

    public function mount(): void
    {
        $this->bar();
    }

    private function bar(): Pians
    {
        return $this->barAutorise(Permission::GererStock);
    }

    public function scanner(string $code, Stock $stock): void
    {
        $c = $stock->parCode($this->bar(), $code);
        if (! $c) {
            $this->addError('scan', 'Code inconnu : crée l’article dans l’onglet Réception ou État.');

            return;
        }
        $this->resetErrorBag('scan');
        $this->scanUtilise = true;
        $this->comptes[$c->article_id] = (string) ((int) ($this->comptes[$c->article_id] ?? 0) + $c->unites);
    }

    public function recommencer(): void
    {
        $this->reset('comptes', 'scanUtilise');
    }

    public function valider(Stock $stock): void
    {
        try {
            $inventaire = $stock->inventorier($this->bar(), Auth::user(), $this->comptes, $this->scanUtilise ? Saisie::Scan : Saisie::Main);
        } catch (StockRefuse $e) {
            $this->addError('inventaire', $e->getMessage());

            return;
        }

        $this->dernierInventaire = $inventaire->id;
        $this->reset('comptes', 'scanUtilise');
    }

    public function annuler(int $id, Stock $stock): void
    {
        $inventaire = Inventaire::where('pians_id', $this->bar()->id)->findOrFail($id);
        $stock->annulerInventaire($inventaire, Auth::user());
        $this->dernierInventaire = null;
        session()->flash('message', 'Inventaire annulé : le stock est revenu comme avant.');
    }

    public function render(Stock $stock)
    {
        $bar = $this->bar();
        $etat = $stock->etat($bar);
        $resultat = null;

        if ($this->dernierInventaire) {
            $inventaire = Inventaire::with('ecarts.article')->find($this->dernierInventaire);
            $prix = $stock->prixAchatMoyens($bar->id);
            $resultat = [
                'inventaire' => $inventaire,
                'ecarts' => $inventaire->ecarts,
                'valeur' => $inventaire->ecarts->sum(fn ($e) => $e->quantite * ($prix[$e->article_id] ?? 0)),
            ];
        }

        return view('ecrans.stock.inventaire', [
            'bar' => $bar,
            'etat' => $etat,
            'resultat' => $resultat,
            'prix' => $etat->mapWithKeys(fn ($l) => [$l['article']->id => $l['prixAchat']]),
        ]);
    }
}
