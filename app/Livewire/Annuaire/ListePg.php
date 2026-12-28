<?php

namespace App\Livewire\Annuaire;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\GestionComptes;
use App\Domaines\Annuaire\Groupe;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Admin iresam : liste des PG, recherche, filtres, et création d'un compte (§ 2.5).
 */
#[Title('Comptes PG')]
class ListePg extends Component
{
    use WithPagination;

    #[Url]
    public string $recherche = '';

    #[Url]
    public string $etat = '';

    #[Url]
    public string $groupe = '';

    // Formulaire « nouveau compte »
    public string $prenom = '';

    public string $nom = '';

    public string $email = '';

    public string $buque = '';

    public string $fams = '';

    public string $promo = '';

    public string $tbk = '';

    public ?string $expire_le = null;

    /** @var list<string> */
    public array $entites = ['1'];

    public function updating(string $propriete): void
    {
        if (in_array($propriete, ['recherche', 'etat', 'groupe'], true)) {
            $this->resetPage();
        }
    }

    public function creer(GestionComptes $comptes): void
    {
        Gate::authorize('gerer-comptes');

        $donnees = $this->validate([
            'prenom' => 'required|string|max:100',
            'nom' => 'required|string|max:100',
            'email' => 'required|email|max:190|unique:pg,email',
            'buque' => 'nullable|string|max:100',
            'fams' => 'nullable|string|max:30',
            'promo' => 'nullable|string|max:10',
            'tbk' => 'nullable|string|max:10',
            'expire_le' => 'nullable|date|after:today',
            'entites' => 'array',
            'entites.*' => 'in:1,2',
        ]);
        unset($donnees['entites']);
        $donnees = array_map(fn ($v) => $v === '' ? null : $v, $donnees);

        $pg = $comptes->creerCompte(
            $donnees,
            array_map(fn ($e) => Entite::from((int) $e), $this->entites),
            Auth::id(),
        );

        $this->reset('prenom', 'nom', 'email', 'buque', 'fams', 'promo', 'tbk', 'expire_le');
        $this->modal('nouveau-compte')->close();
        session()->flash('message', "Compte créé : {$pg->nomAffiche()}. Un mail lui a été envoyé pour choisir son mot de passe.");
    }

    public function render()
    {
        $pgs = Pg::query()
            ->recherche($this->recherche)
            ->when($this->etat, fn ($q) => in_array($this->etat, array_map(fn (Entite $e) => $e->colonneZk(), Entite::cases()), true)
                ? $q->where($this->etat, true)
                : $q->where('etat', $this->etat))
            ->when($this->groupe, fn ($q) => $q->whereHas('groupes', fn ($g) => $g->whereKey($this->groupe)))
            ->orderBy('nom')->orderBy('prenom')
            ->paginate(50);

        return view('ecrans.annuaire.liste-pg', [
            'pgs' => $pgs,
            'etats' => EtatCompte::cases(),
            'comptes' => Entite::cases(),
            'groupes' => Groupe::orderBy('nom')->get(),
        ]);
    }
}
