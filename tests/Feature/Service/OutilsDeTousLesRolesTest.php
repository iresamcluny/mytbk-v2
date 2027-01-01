<?php

namespace Tests\Feature\Service;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\ModeService;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use App\Domaines\Pians\Pians;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Un admin iresam ouvre les outils de tous les rôles, même sans en être membre. */
class OutilsDeTousLesRolesTest extends TestCase
{
    use RefreshDatabase;

    /** Un rôle de bar tenu par quelqu'un d'autre. */
    private function roleDUnAutre(array $permissions = [Permission::Buquer, Permission::GererProduits]): Role
    {
        return $this->donnerRole(Pg::factory()->create(), $permissions, Pians::factory()->create());
    }

    public function test_l_admin_ouvre_les_outils_d_un_role_dont_il_n_est_pas_membre(): void
    {
        $role = $this->roleDUnAutre();
        $admin = $this->adminIresam();

        $this->actingAs($admin)->get('/admin/roles')->assertOk()->assertSee('data-test="ouvrir-les-outils"', false);

        $this->post('/mode/role', ['role_id' => $role->id])->assertRedirect(route('service.tableau'));

        $this->get('/service')->assertOk()
            ->assertSee($role->nom)
            ->assertSee('data-test="ouvrir-la-caisse"', false)
            ->assertSee('data-test="ouvrir-consos"', false);
        $this->get('/service/consos')->assertOk();
        // Rien n'est écrit : l'admin ne devient pas membre du rôle.
        $this->assertSame(0, MembreRole::where('pg_id', $admin->id)->where('role_id', $role->id)->count());

        $this->post('/mode/pg');
        $this->assertFalse(app(ModeService::class)->estEnModeService());
    }

    public function test_un_autre_pg_ne_peut_pas_ouvrir_le_role(): void
    {
        $role = $this->roleDUnAutre();
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::GererRoles]);

        $this->actingAs($pg)->post('/mode/role', ['role_id' => $role->id])->assertForbidden();
        $this->get('/admin/roles')->assertOk()->assertDontSee('data-test="ouvrir-les-outils"', false);
    }

    public function test_l_admin_qui_perd_son_droit_sort_du_role_ouvert(): void
    {
        $role = $this->roleDUnAutre();
        $admin = $this->adminIresam();
        $this->actingAs($admin)->post('/mode/role', ['role_id' => $role->id]);

        MembreRole::where('pg_id', $admin->id)->get()->each->delete();

        $this->assertNull(app(ModeService::class)->actif($admin));
        $this->assertFalse(app(ModeService::class)->estEnModeService());
    }

    public function test_un_role_sans_outil_ne_s_ouvre_pas(): void
    {
        $role = $this->roleDUnAutre([]);

        $this->actingAs($this->adminIresam())->post('/mode/role', ['role_id' => $role->id])->assertForbidden();
    }
}
