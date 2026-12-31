<?php

namespace Tests\Feature\Droits;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\DroitRefuse;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Niveau;
use App\Domaines\Droits\Permission as P;
use App\Domaines\Droits\Role;
use App\Livewire\Droits\GestionRole;
use App\Livewire\Droits\ListeRoles;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * « Gérer les rôles des autres » : ouvre l'écran Rôles à un non-admin, sans
 * lui permettre de s'accorder des droits ni de toucher aux droits réservés.
 */
class GererLesRolesDesAutresTest extends TestCase
{
    use RefreshDatabase;

    private GestionRoles $roles;

    private Pg $admin;

    private Pg $gestionnaire;

    private Role $burss;

    private Role $bb;

    private Role $harpags;

    private Pg $tresorier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->roles = app(GestionRoles::class);
        $this->admin = $this->adminIresam();
        $this->gestionnaire = Pg::factory()->create();
        $this->tresorier = Pg::factory()->create();

        $this->burss = $this->roles->creerRole($this->admin, 'Bur’ss', [P::GererRoles], $this->gestionnaire);
        $this->bb = $this->roles->creerRole($this->admin, 'bb', [P::Buquer, P::VoirStats], Pg::factory()->create());
        $this->harpags = $this->roles->creerRole($this->admin, 'Harpag’s Asso', [P::Buquer, P::Tresorerie], $this->tresorier);
    }

    public function test_l_ecran_roles_s_ouvre_avec_la_permission(): void
    {
        $this->actingAs($this->gestionnaire)->get(route('admin.roles'))->assertOk()->assertSee('bb');
        $this->get(route('roles.gestion', $this->bb))->assertOk();
        $this->get(route('admin.pians'))->assertForbidden(); // permission à part : « Gérer les bars et caisses »

        $this->actingAs(Pg::factory()->create())->get(route('admin.roles'))->assertForbidden();
    }

    public function test_le_role_des_admins_reste_ferme(): void
    {
        $iresam = Role::where('slug', 'iresam')->firstOrFail();
        $niveau = $iresam->niveaux()->firstOrFail();

        $this->actingAs($this->gestionnaire)->get(route('roles.gestion', $iresam))->assertForbidden();

        $this->assertRefus(fn () => $this->roles->ajouterMembre($this->gestionnaire, $iresam, Pg::factory()->create(), $niveau));
        $this->assertRefus(fn () => $this->roles->creerNiveau($this->gestionnaire, $iresam, 'ami', []));
        $this->assertRefus(fn () => $this->roles->retirerMembre($this->gestionnaire, $iresam, $this->admin));
        $this->assertRefus(fn () => $this->roles->changerPermissionsAutorisees($this->gestionnaire, $iresam, []));
    }

    public function test_il_gere_les_membres_et_les_niveaux_d_un_autre_role(): void
    {
        $pg = Pg::factory()->create();
        $serveur = $this->roles->creerNiveau($this->gestionnaire, $this->bb, 'serveur', [P::Buquer]);
        $this->roles->ajouterMembre($this->gestionnaire, $this->bb, $pg, $serveur);
        $this->assertTrue($pg->aLaPermission(P::Buquer));

        $this->roles->changerPermissionsAutorisees($this->gestionnaire, $this->bb, [P::Buquer, P::GererStock]);
        $this->roles->definirGestionDeleguee($this->gestionnaire, $this->bb, false);
        $this->roles->retirerMembre($this->gestionnaire, $this->bb, $pg);
        $this->assertFalse($pg->aLaPermission(P::Buquer));

        $nouveau = $this->roles->creerRole($this->gestionnaire, 'Fanfare', [P::Buquer], $pg);
        $this->assertTrue($this->roles->estChef($pg, $nouveau));
    }

    public function test_il_ne_donne_aucune_permission_reservee(): void
    {
        foreach (P::cases() as $permission) {
            if ($permission->delegable()) {
                continue;
            }
            $this->assertRefus(fn () => $this->roles->creerRole($this->gestionnaire, 'x', [$permission], Pg::factory()->create()));
            $this->assertRefus(fn () => $this->roles->changerPermissionsAutorisees($this->gestionnaire, $this->bb, [$permission]));
        }
    }

    public function test_il_ne_touche_pas_aux_niveaux_qui_portent_des_droits_reserves(): void
    {
        $chef = $this->harpags->niveaux()->firstOrFail();
        $autre = $this->roles->creerNiveau($this->gestionnaire, $this->harpags, 'aide', [P::Buquer]);
        $pg = Pg::factory()->create();

        $this->assertRefus(fn () => $this->roles->ajouterMembre($this->gestionnaire, $this->harpags, $pg, $chef));
        $this->assertRefus(fn () => $this->roles->retirerMembre($this->gestionnaire, $this->harpags, $this->tresorier));
        $this->assertRefus(fn () => $this->roles->changerNiveau($this->gestionnaire, $this->harpags, $this->tresorier, $autre));
        $this->assertRefus(fn () => $this->roles->modifierNiveau($this->gestionnaire, $chef, 'chef²', [P::Buquer]));
        $this->assertRefus(fn () => $this->roles->passerLaMain($this->gestionnaire, $this->harpags, $pg));
        $this->assertRefus(fn () => $this->roles->creerNiveau($this->gestionnaire, $this->harpags, 'chef bis', [], true));
        $this->assertRefus(fn () => $this->roles->changerPermissionsAutorisees($this->gestionnaire, $this->harpags, [P::Buquer]));
        $this->assertRefus(fn () => $this->roles->definirGestionDeleguee($this->gestionnaire, $this->harpags, false));

        $this->assertTrue($this->tresorier->aLaPermission(P::Tresorerie));
    }

    public function test_il_ne_s_accorde_rien_a_lui_meme(): void
    {
        $chef = $this->bb->niveaux()->firstOrFail();

        $this->assertRefus(fn () => $this->roles->ajouterMembre($this->gestionnaire, $this->bb, $this->gestionnaire, $chef));
        $this->assertRefus(fn () => $this->roles->ajouterMembres($this->gestionnaire, $this->bb, [Pg::factory()->create(), $this->gestionnaire], $chef));
        $this->assertRefus(fn () => $this->roles->passerLaMain($this->gestionnaire, $this->bb, $this->gestionnaire));
        $this->assertRefus(fn () => $this->roles->creerRole($this->gestionnaire, 'à moi', [P::Buquer], $this->gestionnaire));

        $this->assertFalse($this->gestionnaire->aLaPermission(P::Buquer));
        $this->assertSame(1, $this->bb->membres()->count());
    }

    public function test_sur_ses_propres_roles_la_permission_ne_change_rien(): void
    {
        // Membre d'un niveau sans droit de gestion : il ne peut pas s'en donner.
        $simple = $this->roles->creerNiveau($this->admin, $this->bb, 'serveur', []);
        $this->roles->ajouterMembre($this->admin, $this->bb, $this->gestionnaire, $simple);

        $this->assertFalse($this->roles->peutGerer($this->gestionnaire, $this->bb));
        $this->assertRefus(fn () => $this->roles->modifierNiveau($this->gestionnaire, Niveau::findOrFail($simple->id), 'serveur', [P::Buquer]));
    }

    public function test_les_ecrans_ne_proposent_que_les_permissions_delegables(): void
    {
        Livewire::actingAs($this->gestionnaire)->test(ListeRoles::class)
            ->assertViewHas('toutesPermissions', fn (array $p) => ! in_array(P::Tresorerie, $p, true));

        Livewire::actingAs($this->gestionnaire)->test(GestionRole::class, ['role' => $this->bb])
            ->assertViewHas('peutRegler', true)
            ->assertViewHas('toutesPermissions', fn (array $p) => ! in_array(P::AdminIresam, $p, true))
            ->set('permissionsAutorisees', [P::AdminIresam->value])
            ->call('enregistrerPermissionsAutorisees');

        $this->assertFalse($this->bb->fresh()->autorise(P::AdminIresam));
    }

    private function assertRefus(Closure $action): void
    {
        try {
            $action();
            $this->fail('Cette action aurait dû être refusée.');
        } catch (DroitRefuse) {
            $this->addToAssertionCount(1);
        }
    }
}
