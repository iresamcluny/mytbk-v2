<?php

namespace Tests\Feature;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Mode PG / mode service (§ 2.2).
 */
class ModeServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_passer_en_mode_service_puis_revenir(): void
    {
        $pg = Pg::factory()->create();
        $role = $this->donnerRole($pg, [Permission::Buquer]);
        $appartenance = MembreRole::where('pg_id', $pg->id)->first();

        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => $appartenance->id])->assertRedirect(route('service.tableau'));
        $this->get('/service')->assertOk()->assertSee($role->nom);

        $this->post('/mode/pg')->assertRedirect(route('accueil'));
        $this->get('/service')->assertRedirect(route('accueil'));
    }

    public function test_on_ne_prend_pas_le_role_d_un_autre(): void
    {
        $autre = Pg::factory()->create();
        $this->donnerRole($autre, [Permission::Buquer]);
        $appartenance = MembreRole::where('pg_id', $autre->id)->first();

        $this->actingAs(Pg::factory()->create())->post('/mode/service', ['membre_role_id' => $appartenance->id])->assertNotFound();
    }

    public function test_retour_automatique_au_mode_pg_apres_inactivite(): void
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::Buquer]);
        $appartenance = MembreRole::where('pg_id', $pg->id)->first();

        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => $appartenance->id]);
        $this->travel(10)->minutes();
        $this->get('/service')->assertOk();

        $this->travel(16)->minutes();
        $this->get('/service')->assertRedirect(route('accueil'));
    }
}
