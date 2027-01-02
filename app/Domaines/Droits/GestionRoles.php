<?php

namespace App\Domaines\Droits;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Toutes les modifications de rôles passent par ici (§ 2.1 et 2.1 bis).
 *
 * Garde-fous (validés le 02/12/2026) :
 * - un chef² ne donne que des permissions qu'il a lui-même dans ce rôle,
 *   et seulement parmi celles qu’iresam autorise pour ce rôle ;
 * - certaines permissions ne se délèguent jamais (Permission::delegable) ;
 * - un rôle a toujours au moins un chef² : un chef² ne part pas sans successeur ;
 * - iresam peut retirer la gestion déléguée d'un rôle ;
 * - « Gérer les rôles des autres » ouvre la gestion des rôles dont on ne fait
 *   pas partie, sauf celui des admins iresam. Elle ne donne ni ne touche
 *   aucune permission non délégable, et ne s'applique jamais à soi-même :
 *   personne ne peut s'accorder des droits par ce chemin ;
 * - un niveau chef² n'a pas de date d'expiration (un rôle garde son chef²) ;
 * - chaque changement est noté dans l'historique (qui, quoi, quand).
 *
 * Chaque méthode reçoit l'auteur de l'action, et vérifie qu'il en a le droit.
 */
class GestionRoles
{
    // --- Admin iresam, ou « Gérer les rôles des autres » -----------------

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
        if (! $auteur->estAdminIresam()) {
            if (! $auteur->aLaPermission(Permission::GererRoles)) {
                throw new DroitRefuse('Réservé aux admins iresam et à « Gérer les rôles des autres ».');
            }
            if ($premierChef->id === $auteur->id) {
                throw new DroitRefuse('Tu ne peux pas te nommer toi-même : choisis un autre premier chef².');
            }
            $this->exigerDelegables($permissionsAutorisees);
        }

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
        $this->exigerReglageDuRole($auteur, $role);
        if (! $auteur->estAdminIresam()) {
            $this->exigerDelegables($permissions);
        }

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

    /**
     * Change le bar (ou service) et l'entité d'un rôle : toutes ses permissions
     * valent ensuite là, pour tous ses membres. Les membres, les niveaux et le
     * passé (buquages, lots) ne bougent pas.
     */
    public function changerPortee(Pg $auteur, Role $role, ?Pians $pians, ?Entite $entite): void
    {
        $this->exigerReglageDuRole($auteur, $role);

        if ($pians?->id === $role->pians_id && $entite === $role->entite) {
            return;
        }
        if (($pians || $entite) && in_array(Permission::AdminIresam->value, $this->codesDuRole($role), true)) {
            throw new DroitRefuse('Le rôle des admins iresam reste sans bar ni entité.');
        }
        if ($pians && ! $pians->actif && $pians->id !== $role->pians_id) {
            throw new DroitRefuse("« {$pians->nom} » n'est plus en service.");
        }
        if ($pians && $entite && $pians->entite !== $entite) {
            throw new DroitRefuse("« {$pians->nom} » est en {$pians->entite->libelle()} : choisis l’entité {$pians->entite->libelle()}, ou aucune.");
        }

        $decrire = fn (?Pians $bar, ?Entite $e) => ['bar' => $bar?->nom ?? 'aucun', 'entite' => $e?->libelle() ?? 'aucune'];
        $avant = $decrire($role->pians, $role->entite);

        $role->update(['pians_id' => $pians?->id, 'entite' => $entite]);
        $role->unsetRelation('pians');

        Historique::noter('role.portee', $role, ['avant' => $avant, 'apres' => $decrire($pians, $entite)], $auteur->id);
    }

    public function definirGestionDeleguee(Pg $auteur, Role $role, bool $active): void
    {
        $this->exigerReglageDuRole($auteur, $role);

        $role->update(['gestion_deleguee' => $active]);
        Historique::noter($active ? 'role.gestion_deleguee_activee' : 'role.gestion_deleguee_retiree', $role, [], $auteur->id);
    }

    /** Montrer ou cacher un rôle dans l'annuaire : seul l'affichage change, ni les membres ni les droits. */
    public function definirDansAnnuaire(Pg $auteur, Role $role, bool $affiche): void
    {
        $this->exigerReglageDuRole($auteur, $role);

        $role->update(['dans_annuaire' => $affiche]);
        Historique::noter($affiche ? 'role.affiche_annuaire' : 'role.masque_annuaire', $role, [], $auteur->id);
    }

    // --- Admin iresam, ou chef² du rôle si la gestion est déléguée -------

    public function peutGerer(Pg $auteur, Role $role): bool
    {
        if ($auteur->estAdminIresam()) {
            return true;
        }

        return ($role->gestion_deleguee && $this->estChef($auteur, $role)) || $this->parPermission($auteur, $role);
    }

    /**
     * Les réglages d'un rôle (bar et entité, permissions autorisées, gestion déléguée, annuaire) :
     * admin iresam, ou « Gérer les rôles des autres » sur un rôle qui ne
     * contient aucune permission non délégable.
     */
    public function peutReglerLeRole(Pg $auteur, Role $role): bool
    {
        return $auteur->estAdminIresam()
            || ($this->parPermission($auteur, $role) && ! $this->aDesDroitsReserves($role));
    }

    /** @param  list<Permission>  $permissions */
    public function creerNiveau(Pg $auteur, Role $role, string $nom, array $permissions, bool $estChef = false, ?Echeances $echeances = null): Niveau
    {
        $this->exigerGestion($auteur, $role);
        $codes = $this->verifierPermissionsDonnables($auteur, $role, $permissions);
        if ($estChef && $this->parPermission($auteur, $role) && $this->aDesDroitsReserves($role)) {
            throw new DroitRefuse('Seul un admin iresam ajoute un niveau chef² à ce rôle.');
        }

        $dates = $this->verifierEcheances($echeances ?? new Echeances, $estChef);

        $niveau = $role->niveaux()->create([
            ...$dates,
            'nom' => $nom,
            'rang' => ((int) $role->niveaux()->max('rang')) + 1,
            'est_chef' => $estChef,
            'permissions' => $codes,
        ]);

        $this->donnerAuxChefs($auteur, $role, $codes);

        Historique::noter('role.niveau_cree', $role, ['niveau' => $nom, 'permissions' => $codes, ...array_filter($dates)], $auteur->id);

        return $niveau;
    }

    /**
     * @param  list<Permission>  $permissions
     * @param  ?Echeances  $echeances  null = les dates ne changent pas
     */
    public function modifierNiveau(Pg $auteur, Niveau $niveau, string $nom, array $permissions, ?Echeances $echeances = null): void
    {
        $role = $niveau->role;
        $this->exigerGestion($auteur, $role);
        $this->exigerNiveauTouchable($auteur, $role, $niveau);
        $codes = $this->verifierPermissionsDonnables($auteur, $role, $permissions);

        $dates = $echeances ? $this->verifierEcheances($echeances, $niveau->est_chef, $niveau) : $this->dates($niveau);

        $avant = ['nom' => $niveau->nom, 'permissions' => $niveau->permissions, ...$this->dates($niveau)];
        $niveau->update(['nom' => $nom, 'permissions' => $codes, ...$dates]);
        $this->donnerAuxChefs($auteur, $role, $codes);

        Historique::noter('role.niveau_modifie', $role, ['niveau_id' => $niveau->id, 'avant' => $avant, 'apres' => ['nom' => $nom, 'permissions' => $codes, ...$dates]], $auteur->id);
    }

    public function supprimerNiveau(Pg $auteur, Niveau $niveau): void
    {
        $role = $niveau->role;
        $this->exigerGestion($auteur, $role);
        $this->exigerNiveauTouchable($auteur, $role, $niveau);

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
        $this->exigerPasSoiMeme($auteur, $role, $pg);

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

        $pgs = collect($pgs);
        foreach ($pgs as $pg) {
            $this->exigerPasSoiMeme($auteur, $role, $pg);
        }

        return DB::transaction(function () use ($auteur, $role, $pgs, $niveau) {
            $compte = ['ajoutes' => 0, 'deja' => 0, 'inactifs' => 0];
            $ids = [];
            $dejaMembres = $role->membres()->pluck('pg_id')->all();

            foreach ($pgs as $pg) {
                if ($pg->anonymise_le !== null || ! $pg->estActifSansZk()) {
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
        return Pg::query()->whereNull('anonymise_le')->actifSansZk()
            ->where('promo', $promo)->when($tbk, fn ($q) => $q->where('tbk', $tbk))
            ->orderBy('buque')->get();
    }

    /** @return list<string> les promos qui ont au moins un PG actif, de la plus récente à la plus ancienne */
    public function promosDisponibles(): array
    {
        return Pg::query()->whereNull('anonymise_le')->actifSansZk()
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
            $this->exigerNiveauTouchable($auteur, $role, $ancien);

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
            $this->exigerNiveauTouchable($auteur, $role, $membre->niveau);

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
        if (! $this->peutGerer($auteur, $role)) {
            throw new DroitRefuse('Seul un chef² du rôle ou un admin iresam peut passer la main.');
        }
        if ($this->parPermission($auteur, $role)) {
            $this->exigerPasSoiMeme($auteur, $role, $successeur);
            $niveauChef = $role->niveaux()->where('est_chef', true)->orderBy('rang')->firstOrFail();
            $this->exigerNiveauTouchable($auteur, $role, $niveauChef);
            $actuel = $role->membres()->with('niveau')->where('pg_id', $successeur->id)->first();
            if ($actuel) {
                $this->exigerNiveauTouchable($auteur, $role, $actuel->niveau);
            }
        }
        // Passer la main, c'est quitter le niveau chef². Sinon ce serait un moyen de nommer
        // un deuxième chef² sans passer par ajouterMembre, qui refuse de donner les
        // permissions qui ne se délèguent pas (trésorerie, buquage libre…).
        if ($niveauPourAncien?->est_chef) {
            throw new DroitRefuse('Passer la main, c’est quitter le niveau chef² : choisis un autre niveau, ou quitte le rôle.');
        }
        if ($successeur->anonymise_le !== null || ! $successeur->estActifSansZk()) {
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
        $parPermission = $this->parPermission($auteur, $role);
        $siennes = $estAdmin || $parPermission ? [] : $this->membre($role, $auteur)->niveau->permissions;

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
            if (! $parPermission && ! in_array($permission->value, $siennes, true)) {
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

    /** @return array{expire_le: ?string, rappel_le: ?string, rappel_repetition: ?string} */
    private function dates(Niveau $niveau): array
    {
        return [
            'expire_le' => $niveau->expire_le?->format('Y-m-d'),
            'rappel_le' => $niveau->rappel_le?->format('Y-m-d'),
            'rappel_repetition' => $niveau->rappel_repetition?->value,
        ];
    }

    /**
     * Des jours à venir (une date déjà enregistrée peut rester telle quelle).
     * Une répétition sans date commence une période après aujourd'hui.
     *
     * @return array{expire_le: ?string, rappel_le: ?string, rappel_repetition: ?string}
     */
    private function verifierEcheances(Echeances $echeances, bool $estChef, ?Niveau $niveau = null): array
    {
        $avant = $niveau ? $this->dates($niveau) : ['expire_le' => null, 'rappel_le' => null];
        $aujourdhui = Horloge::aujourdhui();
        $expireLe = $echeances->expireLe ?: null;
        $rappelLe = $echeances->rappelLe ?: null;

        if ($estChef && $expireLe !== null) {
            throw new DroitRefuse('Un niveau chef² n’expire pas : un rôle garde toujours un chef². Pour changer de chef², passe la main.');
        }

        foreach (['expire_le' => $expireLe, 'rappel_le' => $rappelLe] as $champ => $jour) {
            if ($jour === null || $jour === $avant[$champ]) {
                continue;
            }
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $jour) || ! Horloge::depuisLocal($jour, '12:00')) {
                throw new DroitRefuse('Date illisible.');
            }
            if ($jour < $aujourdhui) {
                throw new DroitRefuse('Choisis une date à partir d’aujourd’hui.');
            }
        }

        if ($echeances->repetition && $rappelLe === null) {
            $rappelLe = $echeances->repetition->apres(CarbonImmutable::parse($aujourdhui))->format('Y-m-d');
        }

        return ['expire_le' => $expireLe, 'rappel_le' => $rappelLe, 'rappel_repetition' => $echeances->repetition?->value];
    }

    private function exigerPeutDonnerNiveau(Pg $auteur, Role $role, Niveau $niveau): void
    {
        $this->verifierPermissionsDonnables($auteur, $role, Permission::depuisCodes($niveau->permissions));
    }

    /**
     * L'auteur agit-il sur ce rôle au seul titre de « Gérer les rôles des
     * autres » ? Jamais sur un rôle dont il fait partie (il y garde les règles
     * de son niveau), ni sur celui des admins iresam.
     */
    private function parPermission(Pg $auteur, Role $role): bool
    {
        return ! $auteur->estAdminIresam()
            && $auteur->aLaPermission(Permission::GererRoles)
            && ! $role->membres()->where('pg_id', $auteur->id)->exists()
            && ! in_array(Permission::AdminIresam->value, $this->codesDuRole($role), true);
    }

    /** @return list<string> tout ce que le rôle autorise ou donne à un niveau */
    private function codesDuRole(Role $role): array
    {
        return $role->niveaux()->get()->pluck('permissions')->flatten()
            ->merge($role->permissions_autorisees)->unique()->values()->all();
    }

    /** @param  list<string>  $codes */
    private function contientDuReserve(array $codes): bool
    {
        foreach (Permission::depuisCodes($codes) as $permission) {
            if (! $permission->delegable()) {
                return true;
            }
        }

        return false;
    }

    private function aDesDroitsReserves(Role $role): bool
    {
        return $this->contientDuReserve($this->codesDuRole($role));
    }

    /** Un niveau qui porte une permission non délégable ne se touche pas avec « Gérer les rôles des autres ». */
    private function exigerNiveauTouchable(Pg $auteur, Role $role, Niveau $niveau): void
    {
        if ($this->parPermission($auteur, $role) && $this->contientDuReserve($niveau->permissions)) {
            throw new DroitRefuse("Le niveau « {$niveau->nom} » porte des droits réservés : seul un admin iresam peut y toucher.");
        }
    }

    private function exigerPasSoiMeme(Pg $auteur, Role $role, Pg $pg): void
    {
        if ($pg->id === $auteur->id && $this->parPermission($auteur, $role)) {
            throw new DroitRefuse('Tu ne peux pas t’ajouter toi-même à un rôle : demande à un admin iresam.');
        }
    }

    /** @param  list<Permission>  $permissions */
    private function exigerDelegables(array $permissions): void
    {
        foreach ($permissions as $permission) {
            if (! $permission->delegable()) {
                throw new DroitRefuse("La permission « {$permission->libelle()} » ne se délègue pas : seuls les admins iresam la donnent.");
            }
        }
    }

    private function exigerReglageDuRole(Pg $auteur, Role $role): void
    {
        if (! $this->peutReglerLeRole($auteur, $role)) {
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
