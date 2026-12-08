<?php

namespace Tests\Feature;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use App\Domaines\Pians\Pians;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Chaque page s'affiche, et les pages d'admin sont fermées aux autres.
 */
class PagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_visiteur_est_envoye_a_la_connexion(): void
    {
        $this->get('/accueil')->assertRedirect(route('login'));
        $this->get('/admin/pg')->assertRedirect(route('login'));
    }

    public function test_pages_du_pg(): void
    {
        $this->actingAs(Pg::factory()->create());

        foreach (['/accueil', '/mon-pin', '/settings/compte', '/settings/password', '/settings/appearance'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_un_pg_sans_droit_n_entre_pas_dans_l_admin(): void
    {
        $this->actingAs(Pg::factory()->create());

        foreach (['/admin/pg', '/admin/groupes', '/admin/import-comptes', '/admin/roles', '/admin/pians'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_pages_de_l_admin_iresam(): void
    {
        $admin = $this->adminIresam();
        Pians::factory()->create()->caisses()->create(['nom' => 'Caisse test']);
        $this->actingAs($admin);

        foreach (['/admin/pg', '/admin/groupes', '/admin/import-comptes', '/admin/roles', '/admin/pians', '/admin/pg/'.$admin->id, '/roles/'.Role::first()->id] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/admin/import-comptes/modele.csv')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_un_chef_gere_son_role_mais_pas_les_autres(): void
    {
        $chef = Pg::factory()->create();
        $sonRole = $this->donnerRole($chef, [Permission::Buquer], chef: true);
        $autreRole = $this->donnerRole(Pg::factory()->create(), [Permission::Buquer], chef: true);

        $this->actingAs($chef)->get('/roles/'.$sonRole->id)->assertOk();
        $this->actingAs($chef)->get('/roles/'.$autreRole->id)->assertForbidden();
    }

    public function test_le_bandeau_de_test_est_visible_hors_prod(): void
    {
        $this->actingAs(Pg::factory()->create())->get('/accueil')->assertSee('Environnement de test');
    }
}
