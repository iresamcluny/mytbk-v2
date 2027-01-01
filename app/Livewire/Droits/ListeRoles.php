<?php

namespace App\Livewire\Droits;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\RecherchePg;
use App\Domaines\Argent\Entite;
use App\Domaines\Droits\DroitRefuse;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use App\Domaines\Pians\Pians;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Admin iresam ou « Gérer les rôles des autres » : liste des rôles et création
 * d'un rôle (§ 2.1). Ce que chacun peut y faire est dans GestionRoles.
 */
#[Title('Rôles')]
class ListeRoles extends Component
{
    public string $nom = '';

    public string $piansId = '';

    public string $entite = '';

    /** @var list<string> */
    public array $permissions = [];

    public string $rechercheChef = '';

    public ?int $chefId = null;

    public function boot(): void
    {
        Gate::authorize('gerer-roles');
    }

    public function choisirChef(int $id): void
    {
        $this->chefId = $id;
        $this->rechercheChef = Pg::findOrFail($id)->nomAffiche();
    }

    public function creer(GestionRoles $roles): void
    {
        $this->validate([
            'nom' => 'required|string|max:100',
            'piansId' => 'nullable|exists:pians,id',
            'entite' => 'nullable|in:1,2',
            'permissions' => 'array',
            'permissions.*' => 'in:'.implode(',', array_column(Permission::cases(), 'value')),
            'chefId' => 'required|exists:pg,id',
        ], ['chefId.required' => 'Choisis le premier chef² du rôle.']);

        try {
            $role = $roles->creerRole(
                Auth::user(),
                $this->nom,
                Permission::depuisCodes($this->permissions),
                Pg::findOrFail($this->chefId),
                $this->piansId ? Pians::find($this->piansId) : null,
                $this->entite ? Entite::from((int) $this->entite) : null,
            );
        } catch (DroitRefuse $e) {
            $this->addError('nom', $e->getMessage());

            return;
        }

        $this->redirectRoute('roles.gestion', $role, navigate: true);
    }

    public function render()
    {
        return view('ecrans.droits.liste-roles', [
            'roles' => Role::with('pians', 'niveaux')->withCount('membres')->orderBy('nom')->get(),
            'pians' => Pians::where('actif', true)->orderBy('nom')->get(),
            'toutesPermissions' => Auth::user()->estAdminIresam()
                ? Permission::cases()
                : array_values(array_filter(Permission::cases(), fn (Permission $p) => $p->delegable())),
            'candidats' => $this->chefId || ! RecherchePg::assezLongue($this->rechercheChef) ? collect() : Pg::recherche($this->rechercheChef)->limit(8)->get(),
        ]);
    }
}
