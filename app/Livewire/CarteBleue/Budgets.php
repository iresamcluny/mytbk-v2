<?php

namespace App\Livewire\CarteBleue;

use App\Domaines\Argent\Montant;
use App\Domaines\CarteBleue\BudgetCb;
use App\Domaines\CarteBleue\CarteBleue;
use App\Domaines\CarteBleue\CarteBleueRefusee;
use App\Domaines\Droits\Permission;
use App\Domaines\Harpags\EcritureCsv;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Les budgets de la carte bleue : prévu, consommé, reste. */
#[Title('Budgets de la carte bleue')]
class Budgets extends Component
{
    use RoleCarteBleue;

    public ?int $enEdition = null;

    public string $intitule = '';

    public string $montant = '';

    public string $debut = '';

    public string $fin = '';

    public ?string $erreur = null;

    public function mount(): void
    {
        $this->roleCb(Permission::GererCarteBleue);
    }

    public function modifier(int $id): void
    {
        $this->roleCb(Permission::GererCarteBleue);
        $b = BudgetCb::findOrFail($id);
        $this->enEdition = $b->id;
        $this->intitule = $b->intitule;
        $this->montant = EcritureCsv::euros($b->montant_centimes);
        $this->debut = $b->debut?->toDateString() ?? '';
        $this->fin = $b->fin?->toDateString() ?? '';
    }

    public function annuler(): void
    {
        $this->reset('enEdition', 'intitule', 'montant', 'debut', 'fin', 'erreur');
    }

    public function enregistrer(CarteBleue $carte): void
    {
        $this->roleCb(Permission::GererCarteBleue);
        $this->erreur = null;
        try {
            $montant = Montant::lire($this->montant);
            if ($montant === null) {
                throw new CarteBleueRefusee('Montant illisible. Exemple : 500,00');
            }
            if ($this->enEdition) {
                $carte->modifierBudget(Auth::user(), BudgetCb::findOrFail($this->enEdition), $this->intitule, $montant, $this->debut ?: null, $this->fin ?: null);
            } else {
                $carte->creerBudget(Auth::user(), $this->intitule, $montant, $this->debut ?: null, $this->fin ?: null);
            }
            $this->annuler();
        } catch (CarteBleueRefusee $e) {
            $this->erreur = $e->getMessage();
        }
    }

    public function basculer(int $id, CarteBleue $carte): void
    {
        $this->roleCb(Permission::GererCarteBleue);
        $carte->basculerBudget(Auth::user(), BudgetCb::findOrFail($id));
    }

    public function render(CarteBleue $carte)
    {
        $this->roleCb(Permission::GererCarteBleue);

        return view('ecrans.carte-bleue.budgets', ['bilan' => $carte->bilanDesBudgets()]);
    }
}
