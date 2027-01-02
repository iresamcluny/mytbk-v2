<?php

namespace App\Livewire\Droits;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\RecherchePg;
use App\Domaines\Argent\Entite;
use App\Domaines\Droits\DroitRefuse;
use App\Domaines\Droits\Echeances;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Niveau;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\RepetitionRappel;
use App\Domaines\Droits\Role;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Gestion d'un rôle (§ 2.1 bis) : niveaux, membres, passation.
 * Ouverte aux admins iresam, au chef² du rôle (si la gestion est déléguée) et
 * à « Gérer les rôles des autres ».
 * Toutes les règles sont dans GestionRoles : ici, on ne fait qu'afficher et
 * transmettre.
 */
#[Title('Gestion du rôle')]
class GestionRole extends Component
{
    public Role $role;

    // Niveau en cours d'édition (null = nouveau niveau)
    #[Locked]
    public ?int $niveauEdite = null;

    public string $nomNiveau = '';

    /** @var list<string> */
    public array $permissionsNiveau = [];

    public string $expireLe = '';

    public string $rappelLe = '';

    public string $repetition = '';

    // Ajout d'un membre
    public string $recherche = '';

    public ?int $pgChoisi = null;

    public string $niveauPourNouveau = '';

    // Ajout en lot
    public string $rechercheLot = '';

    /** @var list<int> */
    public array $selectionLot = [];

    public string $promoLot = '';

    public string $niveauPourLot = '';

    // Passation
    public string $rechercheSuccesseur = '';

    public ?int $successeurChoisi = null;

    public string $niveauPourAncien = '';

    /** @var list<string> */
    public array $permissionsAutorisees = [];

    // Bar (ou service) et entité du rôle ; vide = aucun
    public string $piansId = '';

    public string $entite = '';

    public function mount(Role $role): void
    {
        Gate::authorize('gerer-role', $role);
        $this->role = $role;
        $this->permissionsAutorisees = $role->permissions_autorisees;
        $this->piansId = (string) $role->pians_id;
        $this->entite = (string) $role->entite?->value;
    }

    // --- Niveaux ----------------------------------------------------------

    public function editerNiveau(?int $id = null): void
    {
        $this->niveauEdite = $id;
        $niveau = $id ? $this->niveauDuRole($id) : null;
        $this->nomNiveau = $niveau?->nom ?? '';
        $this->permissionsNiveau = $niveau?->permissions ?? [];
        $this->expireLe = $niveau?->expire_le?->format('Y-m-d') ?? '';
        $this->rappelLe = $niveau?->rappel_le?->format('Y-m-d') ?? '';
        $this->repetition = $niveau?->rappel_repetition?->value ?? '';
        $this->modal('niveau')->show();
    }

    public function enregistrerNiveau(GestionRoles $roles): void
    {
        $this->validate(['nomNiveau' => 'required|string|max:60']);
        $permissions = Permission::depuisCodes($this->permissionsNiveau);

        $echeances = new Echeances($this->expireLe ?: null, $this->rappelLe ?: null, RepetitionRappel::tryFrom($this->repetition));

        $this->agir(function () use ($roles, $permissions, $echeances) {
            if ($this->niveauEdite) {
                $roles->modifierNiveau(Auth::user(), $this->niveauDuRole($this->niveauEdite), $this->nomNiveau, $permissions, $echeances);
            } else {
                $roles->creerNiveau(Auth::user(), $this->role, $this->nomNiveau, $permissions, echeances: $echeances);
            }
            $this->modal('niveau')->close();
        });
    }

    public function supprimerNiveau(int $id, GestionRoles $roles): void
    {
        $this->agir(fn () => $roles->supprimerNiveau(Auth::user(), $this->niveauDuRole($id)));
    }

    // --- Membres ----------------------------------------------------------

    public function choisirPg(int $id): void
    {
        $this->pgChoisi = $id;
        $this->recherche = Pg::findOrFail($id)->nomAffiche();
    }

    public function ajouterMembre(GestionRoles $roles): void
    {
        $this->validate(['pgChoisi' => 'required|exists:pg,id', 'niveauPourNouveau' => 'required'], [
            'pgChoisi.required' => 'Choisis un PG dans la liste.',
            'niveauPourNouveau.required' => 'Choisis un niveau.',
        ]);

        $this->agir(function () use ($roles) {
            $roles->ajouterMembre(Auth::user(), $this->role, Pg::findOrFail($this->pgChoisi), $this->niveauDuRole((int) $this->niveauPourNouveau));
            $this->reset('recherche', 'pgChoisi');
        });
    }

    public function ajouterALaSelection(int $id): void
    {
        if (! in_array($id, $this->selectionLot, true)) {
            $this->selectionLot[] = Pg::findOrFail($id)->id;
        }
        $this->rechercheLot = '';
    }

    public function retirerDeLaSelection(int $id): void
    {
        $this->selectionLot = array_values(array_diff($this->selectionLot, [$id]));
    }

    public function viderLaSelection(): void
    {
        $this->selectionLot = [];
    }

    /** Met toute la promo dans la sélection : on la relit, on retire ceux qu'on ne veut pas, puis on valide. */
    public function ajouterLaPromoALaSelection(GestionRoles $roles): void
    {
        $this->validate(['promoLot' => 'required|string|max:10'], ['promoLot.required' => 'Choisis une promo.']);
        $ids = $roles->pgsDeLaPromo($this->promoLot)->pluck('id')->all();
        $this->selectionLot = array_values(array_unique(array_merge($this->selectionLot, $ids)));
    }

    public function ajouterLaSelection(GestionRoles $roles): void
    {
        $this->validate(['niveauPourLot' => 'required'], ['niveauPourLot.required' => 'Choisis un niveau.']);
        if ($this->selectionLot === []) {
            session()->flash('erreur', 'La sélection est vide : cherche des PG ou ajoute une promo.');

            return;
        }

        $this->agir(function () use ($roles) {
            $compte = $roles->ajouterMembres(Auth::user(), $this->role, Pg::whereIn('id', $this->selectionLot)->get(), $this->niveauDuRole((int) $this->niveauPourLot));
            $this->selectionLot = [];
            session()->flash('message', "{$compte['ajoutes']} PG ajouté(s)".($compte['deja'] ? ", {$compte['deja']} déjà dans le rôle" : '').($compte['inactifs'] ? ", {$compte['inactifs']} sans compte actif" : '').'.');
        });
    }

    public function changerNiveau(int $pgId, string $niveauId, GestionRoles $roles): void
    {
        $this->agir(fn () => $roles->changerNiveau(Auth::user(), $this->role, Pg::findOrFail($pgId), $this->niveauDuRole((int) $niveauId)));
    }

    public function retirerMembre(int $pgId, GestionRoles $roles): void
    {
        $this->agir(fn () => $roles->retirerMembre(Auth::user(), $this->role, Pg::findOrFail($pgId)));
    }

    // --- Passation --------------------------------------------------------

    public function choisirSuccesseur(int $id): void
    {
        $this->successeurChoisi = $id;
        $this->rechercheSuccesseur = Pg::findOrFail($id)->nomAffiche();
    }

    public function passerLaMain(GestionRoles $roles): void
    {
        $this->validate(['successeurChoisi' => 'required|exists:pg,id'], ['successeurChoisi.required' => 'Choisis ton successeur.']);

        $this->agir(function () use ($roles) {
            $roles->passerLaMain(
                Auth::user(),
                $this->role,
                Pg::findOrFail($this->successeurChoisi),
                $this->niveauPourAncien ? $this->niveauDuRole((int) $this->niveauPourAncien) : null,
            );
            $this->reset('rechercheSuccesseur', 'successeurChoisi', 'niveauPourAncien');
        });

        if (! Gate::allows('gerer-role', $this->role)) {
            $this->redirectRoute('accueil');
        }
    }

    // --- Réglages du rôle (admin iresam ou « Gérer les rôles des autres ») -

    public function basculerGestionDeleguee(GestionRoles $roles): void
    {
        $this->agir(fn () => $roles->definirGestionDeleguee(Auth::user(), $this->role, ! $this->role->gestion_deleguee));
    }

    public function basculerDansAnnuaire(GestionRoles $roles): void
    {
        $this->agir(fn () => $roles->definirDansAnnuaire(Auth::user(), $this->role, ! $this->role->dans_annuaire));
    }

    public function enregistrerPortee(GestionRoles $roles): void
    {
        $this->validate(['piansId' => 'nullable|exists:pians,id', 'entite' => 'nullable|in:1,2']);

        $this->agir(fn () => $roles->changerPortee(
            Auth::user(),
            $this->role,
            $this->piansId ? Pians::findOrFail($this->piansId) : null,
            $this->entite ? Entite::from((int) $this->entite) : null,
        ));
    }

    public function enregistrerPermissionsAutorisees(GestionRoles $roles): void
    {
        $this->agir(fn () => $roles->changerPermissionsAutorisees(Auth::user(), $this->role, Permission::depuisCodes($this->permissionsAutorisees)));
    }

    // ----------------------------------------------------------------------

    private function niveauDuRole(int $id): Niveau
    {
        return $this->role->niveaux()->findOrFail($id);
    }

    /** Lance une action de GestionRoles et affiche son refus éventuel. */
    private function agir(callable $action): void
    {
        try {
            $action();
            session()->flash('message', 'C’est fait.');
            $this->dispatch('enregistre');
        } catch (DroitRefuse $e) {
            session()->flash('erreur', $e->getMessage());
        }
        $this->role->refresh();
    }

    public function render()
    {
        $chercher = fn (?int $choisi, string $texte) => $choisi || ! RecherchePg::assezLongue($texte) ? collect() : Pg::recherche($texte)->limit(8)->get();

        return view('ecrans.droits.gestion-role', [
            'niveauEditeEstChef' => $this->niveauEdite !== null && $this->role->niveaux()->whereKey($this->niveauEdite)->where('est_chef', true)->exists(),
            // Les bars en service, et celui du rôle même s'il a été retiré.
            'bars' => Pians::where('actif', true)->orWhere('id', $this->role->pians_id)->orderBy('nom')->get(),
            'niveaux' => $this->role->niveaux()->withCount('membres')->get(),
            'membres' => $this->role->membres()->with('pg', 'niveau')->get()->sortBy('niveau.rang'),
            'permissionsDuRole' => Permission::depuisCodes($this->role->permissions_autorisees),
            'toutesPermissions' => Auth::user()->estAdminIresam()
                ? Permission::cases()
                : array_values(array_filter(Permission::cases(), fn (Permission $p) => $p->delegable())),
            'peutRegler' => app(GestionRoles::class)->peutReglerLeRole(Auth::user(), $this->role),
            'candidats' => $chercher($this->pgChoisi, $this->recherche),
            'candidatsLot' => ! RecherchePg::assezLongue($this->rechercheLot) ? collect() : Pg::query()->whereNull('anonymise_le')->recherche($this->rechercheLot)->limit(8)->get(),
            'selectionPg' => Pg::whereIn('id', $this->selectionLot)->orderBy('buque')->get(),
            'promos' => app(GestionRoles::class)->promosDisponibles(),
            'candidatsSuccesseur' => $chercher($this->successeurChoisi, $this->rechercheSuccesseur),
            'historique' => Historique::de($this->role)->with('auteur')->limit(50)->get(),
        ]);
    }
}
