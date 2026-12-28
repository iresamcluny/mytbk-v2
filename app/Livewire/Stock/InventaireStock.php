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

    /** @var array<int, int> id de l'article => où en était le journal du stock quand il a été compté (une vente faite après n'est pas un écart) */
    #[Locked]
    public array $reperes = [];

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

    /** Un nombre tapé dans « Compté » : compté maintenant. */
    public function updatedComptes(mixed $valeur, ?string $id, Stock $stock): void
    {
        if ($id !== null) {
            $this->reperes[(int) $id] = $stock->repere($this->bar());
        }
    }

    public function scanner(string $code, Stock $stock): void
    {
        $c = $stock->parCode($this->bar(), $code);
        if (! $c) {
            $this->addError('scan', 'Code inconnu : crée l’article dans l’onglet Réception ou État.');

            return;
        }
        if (! $c->article->actif) {
            $this->addError('scan', "« {$c->article->nom} » n’est plus suivi : il le redevient à sa prochaine réception.");

            return;
        }
        $this->resetErrorBag('scan');
        $this->scanUtilise = true;
        $this->comptes[$c->article_id] = (string) ((int) ($this->comptes[$c->article_id] ?? 0) + $c->unites);
        $this->reperes[$c->article_id] = $stock->repere($this->bar());
    }

    public function recommencer(): void
    {
        $this->reset('comptes', 'reperes', 'scanUtilise');
    }

    public function valider(Stock $stock): void
    {
        try {
            $inventaire = $stock->inventorier($this->bar(), Auth::user(), $this->comptes, $this->scanUtilise ? Saisie::Scan : Saisie::Main, $this->reperes);
        } catch (StockRefuse $e) {
            $this->addError('inventaire', $e->getMessage());

            return;
        }

        $this->dernierInventaire = $inventaire->id;
        $this->reset('comptes', 'reperes', 'scanUtilise');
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
            'vendus' => $stock->vendusDepuisLeComptage($bar, $this->reperes),
            'resultat' => $resultat,
            'prix' => $etat->mapWithKeys(fn ($l) => [$l['article']->id => $l['prixAchat']]),
        ]);
    }
}
