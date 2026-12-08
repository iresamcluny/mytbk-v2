<?php

namespace App\Livewire\Annuaire;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\GestionComptes;
use App\Domaines\Annuaire\Groupe;
use App\Domaines\Annuaire\TypeGroupe;
use App\Domaines\Droits\DroitRefuse;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Niveau;
use App\Domaines\Historique\Historique;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Admin iresam : groupes de PG (promo, événement, libre) et actions
 * groupées (§ 2.5) : désactiver ou réactiver toute une promo, ajouter tout un
 * groupe à un rôle.
 */
#[Title('Groupes')]
class Groupes extends Component
{
    public string $nom = '';

    public string $type = 'promo';

    public ?int $groupeChoisi = null;

    public string $motif = '';

    public string $niveauId = '';

    public function creer(): void
    {
        Gate::authorize('gerer-comptes');
        $this->validate([
            'nom' => 'required|string|max:100|unique:groupes,nom',
            'type' => 'required|in:'.implode(',', array_column(TypeGroupe::cases(), 'value')),
        ]);

        $groupe = Groupe::create(['nom' => $this->nom, 'type' => $this->type]);
        Historique::noter('groupe.cree', $groupe);
        $this->reset('nom');
    }

    public function choisir(int $id): void
    {
        $this->groupeChoisi = $id;
        $this->reset('motif', 'niveauId');
    }

    public function changerEtat(string $etat, GestionComptes $comptes): void
    {
        Gate::authorize('gerer-comptes');
        $this->validate(['motif' => 'required|string|max:255'], ['motif.required' => 'Un motif est obligatoire.']);

        $n = $comptes->changerEtatDuGroupe(Groupe::findOrFail($this->groupeChoisi), EtatCompte::from($etat), $this->motif, Auth::id());
        session()->flash('message', "$n compte(s) modifié(s).");
        $this->reset('motif');
    }

    public function ajouterAuRole(GestionRoles $roles): void
    {
        $this->validate(['niveauId' => 'required|exists:niveaux,id']);
        $niveau = Niveau::with('role')->findOrFail($this->niveauId);
        $groupe = Groupe::findOrFail($this->groupeChoisi);

        $ajoutes = 0;
        $erreurs = [];
        foreach ($groupe->membres()->where('etat', EtatCompte::Actif->value)->get() as $pg) {
            try {
                $roles->ajouterMembre(Auth::user(), $niveau->role, $pg, $niveau);
                $ajoutes++;
            } catch (DroitRefuse $e) {
                $erreurs[] = $e->getMessage();
            }
        }

        session()->flash('message', "$ajoutes PG ajouté(s) au rôle {$niveau->role->nom}.".($erreurs ? ' Non ajoutés : '.implode(' ', array_unique($erreurs)) : ''));
    }

    public function render()
    {
        return view('ecrans.annuaire.groupes', [
            'groupes' => Groupe::withCount('membres')->orderBy('type')->orderBy('nom')->get(),
            'types' => TypeGroupe::cases(),
            'niveaux' => Niveau::with('role')->get()->sortBy(fn ($n) => $n->role->nom.$n->rang),
        ]);
    }
}
