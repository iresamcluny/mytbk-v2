<?php

namespace App\Domaines\Migration;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Commandes\Commandes;
use App\Domaines\Commandes\ServiceCommandes;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Niveau;
use App\Domaines\Droits\Permission as P;
use App\Domaines\Droits\Role;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;

/**
 * Les rôles de départ après la reprise de l'ancien Buqueur : quels droits pour
 * quelles boquettes de l'annuaire, et quel pian's chacune tient. Choix d'Adrien
 * du 27/12 (voir docs/decisions.md). Ce sont des noms de boquettes et de bars,
 * jamais de personnes : les personnes viennent de l'annuaire et des options de
 * la commande `mytbk:preparer-test`.
 *
 * Un rôle qui a déjà des droits n'est jamais touché : on peut relancer sans
 * écraser ce qu'un admin a changé.
 */
class RolesDeDepart
{
    /** Pian's repris (slug) => boquette de l'annuaire qui le tient. */
    public const BARS = [
        'foys' => "Foy's",
        'foysburger' => "Foy's Burger",
        'bb' => 'BB',
        'zapointe' => 'Zapointe',
        'cvis' => 'C-vis',
        'gasole' => 'Gazole',
        'fablab' => 'Fablab',
        'fbd' => 'FBD&FCJ',
        'kve' => "K've",
        'bc' => 'BC',
        'terroir' => 'BT',
        '508' => '508',
        'eventponctuel' => 'RDT',
        'uai' => 'UAI',
        'gb' => 'Grand Bastringue',
        'mp' => 'MP',
    ];

    /** Pian's sans rôle de bar : écartés pour l'instant, ou tenus autrement. */
    public const SANS_ROLE = ['lamperose', 'bvkin', 'mpkin', 'cerf', 'bz', 'harpags', 'harpagsmp', 'i-resam', 'micromarche'];

    /** Boquettes sans bar qui reçoivent quand même des droits. */
    private const BOQUETTES = [
        "Bur'ss" => [P::PublierAnnonce, P::PublierSondage, P::ImposerSansAlcool, P::GererAmphis, P::RecevoirPropositions],
        'Tuysse' => [P::VoirTuysse],
    ];

    private const CHEF = [
        P::Buquer, P::AnnulerHorsDelai, P::GererProduits, P::GererStock, P::VoirStats, P::GererServeurs,
        P::SoumettreListeBuquage, P::ContesterPourLeService, P::DeclarerDepenseCb, P::CreerSondage,
    ];

    private const ZIDENT = [P::Buquer, P::AnnulerHorsDelai, P::GererProduits, P::GererStock, P::VoirStats];

    private const HARPAGSS = [P::Buquer, P::VoirStats, P::DeclarerDepenseCb, P::SoumettreListeBuquage, P::ContesterPourLeService];

    public function __construct(private GestionRoles $roles, private Commandes $commandes) {}

    /**
     * Le rôle qui tient ce bar : la boquette de l'annuaire (créée si elle
     * manque), reliée au pian's, avec ses droits. $demo devient chef².
     */
    public function bar(Pg $admin, Pians $pians, Pg $demo): Role
    {
        $slug = $pians->slug;
        $nom = self::BARS[$slug] ?? $pians->nom;
        $supplement = match ($slug) {
            'foys', 'foysburger' => [P::Cuisine, P::PrendreCommande],
            'cvis' => [P::GererBoutique],
            default => [],
        };

        $role = Role::where('pians_id', $pians->id)->first() ?? Role::where('nom', $nom)->whereNull('pians_id')->first();

        if (! $role) {
            $permissions = $slug === 'mp' ? [P::Buquer, P::ApproLiquideMp] : [...self::CHEF, ...$supplement];
            $role = $this->roles->creerRole($admin, $nom, $permissions, $demo, $pians);
        } else {
            if ($role->pians_id === null) {
                $role->update(['pians_id' => $pians->id]);
                Historique::noter('role.relie_au_pians', $role, ['pians_id' => $pians->id], $admin->id);
            }
            if (! $role->niveaux()->exists()) {
                $role->niveaux()->create(['nom' => 'chef²', 'rang' => 1, 'est_chef' => true, 'permissions' => []]);
            }
            $this->donnerLesDroits($admin, $role, fn (Niveau $niveau) => $this->droitsDuNiveau($slug, $niveau, $supplement));
            $this->ajouterChef($admin, $role, $demo);
        }

        // Le Foy's Burger a les mêmes membres que le Foy's.
        if ($slug === 'foysburger') {
            $this->copierLesMembres($admin, Role::where('nom', self::BARS['foys'])->first(), $role);
            if (! ServiceCommandes::de($pians)) {
                $this->commandes->activerService($pians, $admin, 'B');
            }
        }

        if ($slug === 'cvis' && ! $pians->boutique) {
            $pians->update(['boutique' => true]);
        }

        if ($slug === 'zapointe' && ! $pians->repro) {
            $pians->update(['repro' => true]);
        }

        return $role;
    }

    /** Les boquettes sans bar qui ont des droits (si l'annuaire les a créées). */
    public function boquettes(Pg $admin): void
    {
        foreach (self::BOQUETTES as $nom => $permissions) {
            $role = Role::where('nom', $nom)->whereNull('pians_id')->first();
            if ($role) {
                $this->donnerLesDroits($admin, $role, fn () => $permissions);
            }
        }
    }

    /** Ajoute un PG au premier niveau chef² du rôle (créé s'il n'y en a pas). */
    public function ajouterChef(Pg $admin, Role $role, Pg $pg): void
    {
        if ($role->membres()->where('pg_id', $pg->id)->exists()) {
            return;
        }

        $niveau = $role->niveaux()->where('est_chef', true)->first()
            ?? $this->roles->creerNiveau($admin, $role, 'chef²', P::depuisCodes($role->permissions_autorisees), true);

        $this->roles->ajouterMembre($admin, $role, $pg, $niveau);
    }

    /**
     * @param  callable(Niveau): list<P>  $droits
     */
    private function donnerLesDroits(Pg $admin, Role $role, callable $droits): void
    {
        if ($role->permissions_autorisees !== []) {
            return;
        }

        $parNiveau = $role->niveaux()->get()->map(fn (Niveau $n) => [$n, $droits($n)]);
        $toutes = $parNiveau->flatMap(fn (array $l) => $l[1])->unique(fn (P $p) => $p->value)->values()->all();

        $this->roles->changerPermissionsAutorisees($admin, $role, $toutes);
        foreach ($parNiveau as [$niveau, $permissions]) {
            $this->roles->modifierNiveau($admin, $niveau->setRelation('role', $role), $niveau->nom, $permissions);
        }
        $this->roles->definirGestionDeleguee($admin, $role, true);
    }

    /** @return list<P> */
    private function droitsDuNiveau(string $slug, Niveau $niveau, array $supplement): array
    {
        if ($slug === 'mp') {
            return [P::Buquer, P::ApproLiquideMp];
        }

        $nom = mb_strtolower($niveau->nom);
        $droits = match (true) {
            $niveau->est_chef || str_contains($nom, 'chef') => self::CHEF,
            str_starts_with($nom, 'zident') => self::ZIDENT,
            str_contains($nom, 'harpag') => self::HARPAGSS,
            default => [P::Buquer],
        };

        if ($slug === 'zapointe' && str_contains($nom, 'appro')) {
            $droits[] = P::GererStock;
        }
        if ($slug === 'zapointe' && str_contains($nom, 'motiv')) {
            $droits[] = P::GererServeurs;
        }

        // La boutique se gère par les chef² et zidents ; la cuisine et les commandes par tous.
        if ($slug === 'cvis' && ! in_array($droits, [self::CHEF, self::ZIDENT], true)) {
            $supplement = [];
        }

        return [...$droits, ...$supplement];
    }

    private function copierLesMembres(Pg $admin, ?Role $source, Role $cible): void
    {
        if (! $source) {
            return;
        }

        foreach ($source->membres()->with(['niveau', 'pg'])->get() as $membre) {
            if ($cible->membres()->where('pg_id', $membre->pg_id)->exists() || str_ends_with((string) $membre->pg->email, '@example.test')) {
                continue;
            }
            $niveau = $cible->niveaux()->where('nom', $membre->niveau->nom)->first()
                ?? $this->roles->creerNiveau($admin, $cible, $membre->niveau->nom, P::depuisCodes($membre->niveau->permissions), $membre->niveau->est_chef);
            $cible->membres()->create(['pg_id' => $membre->pg_id, 'niveau_id' => $niveau->id]);
        }
    }
}
