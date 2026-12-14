<?php

namespace App\Domaines\Droits;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Toutes les modifications de rôles passent par ici (§ 2.1 et 2.1 bis).
 *
 * Garde-fous (validés le 02/12/2026) :
 * - un chef² ne donne que des permissions qu'il a lui-même dans ce rôle,
 *   et seulement parmi celles que l'I-Resam autorise pour ce rôle ;
 * - certaines permissions ne se délèguent jamais (Permission::delegable) ;
 * - un rôle a toujours au moins un chef² : un chef² ne part pas sans successeur ;
 * - l'I-Resam peut retirer la gestion déléguée d'un rôle ;
 * - chaque changement est noté dans l'historique (qui, quoi, quand).
 *
 * Chaque méthode reçoit l'auteur de l'action, et vérifie qu'il en a le droit.
 */
class GestionRoles
{
    // --- Réservé aux admins iresam ---------------------------------------

    /**
     * Crée un rôle avec un premier niveau « chef² » et son premier chef².
     *
     * @param  list<Permission>  $permissionsAutorisees
     */
    public function creerRole(
        Pg $auteur,
        string $nom,
        array $permissionsAutorisees,
        Pg $premierChef,
        ?Pians $pians = null,
        ?Entite $entite = null,
        ?string $description = null,
        string $nomNiveauChef = 'chef²',
    ): Role {
        $this->exigerAdmin($auteur);

        return DB::transaction(function () use ($auteur, $nom, $permissionsAutorisees, $premierChef, $pians, $entite, $description, $nomNiveauChef) {
            $codes = $this->codes($permissionsAutorisees);

            $role = Role::create([
                'nom' => $nom,
                'slug' => $this->slugLibre($nom),
                'description' => $description,
                'pians_id' => $pians?->id,
                'entite' => $entite,
                'permissions_autorisees' => $codes,
                'gestion_deleguee' => true,
            ]);

            $chef = $role->niveaux()->create([
                'nom' => $nomNiveauChef,
                'rang' => 1,
                'est_chef' => true,
                'permissions' => $codes,
            ]);

            $role->membres()->create(['pg_id' => $premierChef->id, 'niveau_id' => $chef->id]);

            Historique::noter('role.cree', $role, [
                'permissions_autorisees' => $codes,
                'premier_chef' => $premierChef->id,
            ], $auteur->id);

            return $role;
        });
    }

    /** @param  list<Permission>  $permissions */
    public function changerPermissionsAutorisees(Pg $auteur, Role $role, array $permissions): void
    {
        $this->exigerAdmin($auteur);

        $codes = $this->codes($permissions);

        DB::transaction(function () use ($role, $codes, $auteur) {
            $ancien = $role->permissions_autorisees;
            $role->update(['permissions_autorisees' => $codes]);

            // Un niveau ne peut pas garder une permission qui n'est plus autorisée.
            // Quand la gestion est déléguée, les chef² reçoivent aussitôt les
            // permissions nouvellement autorisées : sinon ils ne pourraient pas
            // les redonner (« tu ne l'as pas toi-même »).
            $nouvelles = array_values(array_diff($codes, $ancien));
            foreach ($role->niveaux as $niveau) {
                $gardees = array_intersect($niveau->permissions, $codes);
                if ($role->gestion_deleguee && $niveau->est_chef) {
                    $gardees = array_merge($gardees, $nouvelles);
                }
                $niveau->update(['permissions' => array_values(array_unique($gardees))]);
            }

            Historique::noter('role.permissions_autorisees', $role, ['avant' => $ancien, 'apres' => $codes], $auteur->id);
        });
    }

    public function definirGestionDeleguee(Pg $auteur, Role $role, bool $active): void
    {
        $this->exigerAdmin($auteur);

        $role->update(['gestion_deleguee' => $active]);
        Historique::noter($active ? 'role.gestion_deleguee_activee' : 'role.gestion_deleguee_retiree', $role, [], $auteur->id);
    }

    // --- Admin iresam, ou chef² du rôle si la gestion est déléguée -------

    public function peutGerer(Pg $auteur, Role $role): bool
    {
        if ($auteur->estAdminIresam()) {
            return true;
        }

        return $role->gestion_deleguee && $this->estChef($auteur, $role);
    }

    /** @param  list<Permission>  $permissions */
    public function creerNiveau(Pg $auteur, Role $role, string $nom, array $permissions, bool $estChef = false): Niveau
    {
        $this->exigerGestion($auteur, $role);
        $codes = $this->verifierPermissionsDonnables($auteur, $role, $permissions);

        $niveau = $role->niveaux()->create([
            'nom' => $nom,
            'rang' => ((int) $role->niveaux()->max('rang')) + 1,
            'est_chef' => $estChef,
            'permissions' => $codes,
        ]);

        $this->donnerAuxChefs($auteur, $role, $codes);

        Historique::noter('role.niveau_cree', $role, ['niveau' => $nom, 'permissions' => $codes], $auteur->id);

        return $niveau;
    }

    /** @param  list<Permission>  $permissions */
    public function modifierNiveau(Pg $auteur, Niveau $niveau, string $nom, array $permissions): void
    {
        $role = $niveau->role;
        $this->exigerGestion($auteur, $role);
        $codes = $this->verifierPermissionsDonnables($auteur, $role, $permissions);

        $avant = ['nom' => $niveau->nom, 'permissions' => $niveau->permissions];
        $niveau->update(['nom' => $nom, 'permissions' => $codes]);
        $this->donnerAuxChefs($auteur, $role, $codes);

        Historique::noter('role.niveau_modifie', $role, ['niveau_id' => $niveau->id, 'avant' => $avant, 'apres' => ['nom' => $nom, 'permissions' => $codes]], $auteur->id);
    }

    public function supprimerNiveau(Pg $auteur, Niveau $niveau): void
    {
        $role = $niveau->role;
        $this->exigerGestion($auteur, $role);

        if ($niveau->membres()->exists()) {
            throw new DroitRefuse('Ce niveau a encore des membres : change-les de niveau avant de le supprimer.');
        }
        if ($niveau->est_chef && $role->niveaux()->where('est_chef', true)->count() === 1) {
            throw new DroitRefuse('Un rôle garde toujours un niveau chef².');
        }

        $niveau->delete();
        Historique::noter('role.niveau_supprime', $role, ['niveau' => $niveau->nom], $auteur->id);
    }

    public function ajouterMembre(Pg $auteur, Role $role, Pg $pg, Niveau $niveau): MembreRole
    {
        $this->exigerGestion($auteur, $role);
        $this->exigerNiveauDuRole($role, $niveau);
        $this->exigerPeutDonnerNiveau($auteur, $role, $niveau);

        if ($role->membres()->where('pg_id', $pg->id)->exists()) {
            throw new DroitRefuse("{$pg->nomAffiche()} est déjà dans ce rôle.");
        }

        $membre = $role->membres()->create(['pg_id' => $pg->id, 'niveau_id' => $niveau->id]);
        Historique::noter('role.membre_ajoute', $role, ['pg_id' => $pg->id, 'niveau' => $niveau->nom], $auteur->id);

        return $membre;
    }

    /**
     * Ajoute plusieurs PG d'un coup au même niveau. Ceux qui sont déjà dans le
     * rôle, ou dont le compte n'est plus actif, sont passés (et comptés à part).
     *
     * @param  iterable<Pg>  $pgs
     * @return array{ajoutes: int, deja: int, inactifs: int}
     */
    public function ajouterMembres(Pg $auteur, Role $role, iterable $pgs, Niveau $niveau): array
    {
        $this->exigerGestion($auteur, $role);
        $this->exigerNiveauDuRole($role, $niveau);
        $this->exigerPeutDonnerNiveau($auteur, $role, $niveau);

        return DB::transaction(function () use ($auteur, $role, $pgs, $niveau) {
            $compte = ['ajoutes' => 0, 'deja' => 0, 'inactifs' => 0];
            $ids = [];
            $dejaMembres = $role->membres()->pluck('pg_id')->all();

            foreach ($pgs as $pg) {
                if ($pg->anonymise_le !== null || $pg->etat !== EtatCompte::Actif) {
                    $compte['inactifs']++;
                } elseif (in_array($pg->id, $dejaMembres, true)) {
                    $compte['deja']++;
                } else {
                    $role->membres()->create(['pg_id' => $pg->id, 'niveau_id' => $niveau->id]);
                    $dejaMembres[] = $pg->id;
                    $ids[] = $pg->id;
                    $compte['ajoutes']++;
                }
            }

            if ($ids !== []) {
                Historique::noter('role.membres_ajoutes', $role, ['pg_ids' => $ids, 'niveau' => $niveau->nom], $auteur->id);
            }

            return $compte;
        });
    }

    /**
     * Les PG actifs d'une promo (par son numéro, et son tabagn's si on le donne).
     *
     * @return Collection<int, Pg>
     */
    public function pgsDeLaPromo(string $promo, ?string $tbk = null): Collection
    {
        return Pg::query()->whereNull('anonymise_le')->where('etat', EtatCompte::Actif->value)
            ->where('promo', $promo)->when($tbk, fn ($q) => $q->where('tbk', $tbk))
            ->orderBy('buque')->get();
    }

    /** @return list<string> les promos qui ont au moins un PG actif, de la plus récente à la plus ancienne */
    public function promosDisponibles(): array
    {
        return Pg::query()->whereNull('anonymise_le')->where('etat', EtatCompte::Actif->value)
            ->whereNotNull('promo')->where('promo', '!=', '')->distinct()->pluck('promo')
            ->sortByDesc(fn ($p) => (int) $p)->values()->all();
    }

    public function changerNiveau(Pg $auteur, Role $role, Pg $pg, Niveau $niveau): void
    {
        $this->exigerGestion($auteur, $role);
        $this->exigerNiveauDuRole($role, $niveau);
        $this->exigerPeutDonnerNiveau($auteur, $role, $niveau);

        DB::transaction(function () use ($auteur, $role, $pg, $niveau) {
            $membre = $this->membre($role, $pg);
            $ancien = $membre->niveau;

            if ($ancien->est_chef && ! $niveau->est_chef) {
                $this->exigerUnAutreChef($role, $pg);
            }

            $membre->update(['niveau_id' => $niveau->id]);
            Historique::noter('role.membre_niveau', $role, ['pg_id' => $pg->id, 'avant' => $ancien->nom, 'apres' => $niveau->nom], $auteur->id);
        });
    }

    public function retirerMembre(Pg $auteur, Role $role, Pg $pg): void
    {
        $this->exigerGestion($auteur, $role);

        DB::transaction(function () use ($auteur, $role, $pg) {
            $membre = $this->membre($role, $pg);

            if ($membre->niveau->est_chef) {
                $this->exigerUnAutreChef($role, $pg);
            }

            $membre->delete();
            Historique::noter('role.membre_retire', $role, ['pg_id' => $pg->id], $auteur->id);
        });
    }

    /**
     * Passation : le successeur devient chef². L'ancien chef² passe au niveau
     * choisi, ou quitte le rôle si $niveauPourAncien est null.
     */
    public function passerLaMain(Pg $auteur, Role $role, Pg $successeur, ?Niveau $niveauPourAncien = null): void
    {
        if (! $auteur->estAdminIresam() && ! ($role->gestion_deleguee && $this->estChef($auteur, $role))) {
            throw new DroitRefuse('Seul un chef² du rôle ou un admin iresam peut passer la main.');
        }
        // Passer la main, c'est quitter le niveau chef². Sinon ce serait un moyen de nommer
        // un deuxième chef² sans passer par ajouterMembre, qui refuse de donner les
        // permissions qui ne se délèguent pas (trésorerie, buquage libre…).
        if ($niveauPourAncien?->est_chef) {
            throw new DroitRefuse('Passer la main, c’est quitter le niveau chef² : choisis un autre niveau, ou quitte le rôle.');
        }
        if ($successeur->anonymise_le !== null || $successeur->etat !== EtatCompte::Actif) {
            throw new DroitRefuse("{$successeur->nomAffiche()} n'a pas de compte actif : choisis un autre successeur.");
        }

        DB::transaction(function () use ($auteur, $role, $successeur, $niveauPourAncien) {
            $niveauChef = $role->niveaux()->where('est_chef', true)->orderBy('rang')->firstOrFail();

            $role->membres()->updateOrCreate(['pg_id' => $successeur->id], ['niveau_id' => $niveauChef->id]);

            if ($this->estChef($auteur, $role) && $auteur->id !== $successeur->id) {
                $membreAncien = $this->membre($role, $auteur);
                if ($niveauPourAncien) {
                    $this->exigerNiveauDuRole($role, $niveauPourAncien);
                    $membreAncien->update(['niveau_id' => $niveauPourAncien->id]);
                } else {
                    $membreAncien->delete();
                }
            }

            Historique::noter('role.passation', $role, ['successeur' => $successeur->id], $auteur->id);
        });
    }

    // --- Vérifications ---------------------------------------------------

    public function estChef(Pg $pg, Role $role): bool
    {
        return $role->membres()
            ->where('pg_id', $pg->id)
            ->whereHas('niveau', fn ($q) => $q->where('est_chef', true))
            ->exists();
    }

    /**
     * Les permissions sont-elles autorisées pour le rôle, et l'auteur a-t-il
     * le droit de les donner ?
     *
     * @param  list<Permission>  $permissions
     * @return list<string>
     */
    private function verifierPermissionsDonnables(Pg $auteur, Role $role, array $permissions): array
    {
        $estAdmin = $auteur->estAdminIresam();
        $siennes = $estAdmin ? [] : $this->membre($role, $auteur)->niveau->permissions;

        foreach ($permissions as $permission) {
            if (! $role->autorise($permission)) {
                throw new DroitRefuse("La permission « {$permission->libelle()} » n'est pas autorisée pour ce rôle.");
            }
            if ($estAdmin) {
                continue;
            }
            if (! $permission->delegable()) {
                throw new DroitRefuse("La permission « {$permission->libelle()} » ne se délègue pas : seuls les admins iresam la donnent.");
            }
            if (! in_array($permission->value, $siennes, true)) {
                throw new DroitRefuse("Tu ne peux pas donner « {$permission->libelle()} » : tu ne l'as pas toi-même.");
            }
        }

        return $this->codes($permissions);
    }

    /**
     * Quand un admin donne des permissions à un niveau d'un rôle en gestion
     * déléguée, les chef² les reçoivent aussi : sinon ils ne pourraient pas
     * les redonner (« tu ne l'as pas toi-même »). Un chef² qui modifie un
     * niveau n'accorde jamais rien de plus à personne.
     *
     * @param  list<string>  $codes
     */
    private function donnerAuxChefs(Pg $auteur, Role $role, array $codes): void
    {
        if (! $auteur->estAdminIresam() || ! $role->gestion_deleguee) {
            return;
        }

        // Les permissions qui ne se délèguent jamais restent aux admins.
        $codes = array_values(array_filter($codes, fn (string $c) => Permission::from($c)->delegable()));

        foreach ($role->niveaux()->where('est_chef', true)->get() as $chef) {
            $manquantes = array_values(array_diff($codes, $chef->permissions));
            if ($manquantes !== []) {
                $chef->update(['permissions' => array_values(array_merge($chef->permissions, $manquantes))]);
                Historique::noter('role.chef_recoit_permissions', $role, ['niveau' => $chef->nom, 'permissions' => $manquantes], $auteur->id);
            }
        }
    }

    private function exigerPeutDonnerNiveau(Pg $auteur, Role $role, Niveau $niveau): void
    {
        $this->verifierPermissionsDonnables($auteur, $role, Permission::depuisCodes($niveau->permissions));
    }

    private function exigerAdmin(Pg $auteur): void
    {
        if (! $auteur->estAdminIresam()) {
            throw new DroitRefuse('Réservé aux admins iresam.');
        }
    }

    private function exigerGestion(Pg $auteur, Role $role): void
    {
        if (! $this->peutGerer($auteur, $role)) {
            throw new DroitRefuse($role->gestion_deleguee
                ? 'Seul un chef² du rôle ou un admin iresam peut faire ça.'
                : 'La gestion de ce rôle est réservée aux admins iresam.');
        }
    }

    private function exigerNiveauDuRole(Role $role, Niveau $niveau): void
    {
        if ($niveau->role_id !== $role->id) {
            throw new DroitRefuse('Ce niveau n\'appartient pas à ce rôle.');
        }
    }

    private function exigerUnAutreChef(Role $role, Pg $pg): void
    {
        $autresChefs = $role->membres()
            ->where('pg_id', '!=', $pg->id)
            ->whereHas('niveau', fn ($q) => $q->where('est_chef', true))
            ->count();

        if ($autresChefs === 0) {
            throw new DroitRefuse('Un rôle a toujours au moins un chef² : nomme un successeur avant.');
        }
    }

    private function membre(Role $role, Pg $pg): MembreRole
    {
        $membre = $role->membres()->with('niveau')->where('pg_id', $pg->id)->first();

        if (! $membre) {
            throw new DroitRefuse("{$pg->nomAffiche()} n'est pas dans ce rôle.");
        }

        return $membre;
    }

    /**
     * @param  list<Permission>  $permissions
     * @return list<string>
     */
    private function codes(array $permissions): array
    {
        return array_values(array_unique(array_map(fn (Permission $p) => $p->value, $permissions)));
    }

    private function slugLibre(string $nom): string
    {
        $base = Str::slug($nom) ?: 'role';
        $slug = $base;
        $i = 2;
        while (Role::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
