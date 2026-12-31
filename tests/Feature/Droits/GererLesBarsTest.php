<?php

namespace Tests\Feature\Droits;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Commandes\ServiceCommandes;
use App\Domaines\Droits\DroitRefuse;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Permission as P;
use App\Domaines\Pians\Pians;
use App\Livewire\Pians\ListePians;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** « Gérer les bars et caisses » : l'écran des bars sans être admin iresam. */
class GererLesBarsTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_permission_ouvre_les_bars_et_rien_d_autre(): void
    {
        $pg = Pg::factory()->create();
        app(GestionRoles::class)->creerRole($this->adminIresam(), 'Bur’ss', [P::GererBars], $pg);
        $bar = Pians::factory()->create();

        $this->actingAs($pg)->get(route('admin.pians'))->assertOk()->assertSee($bar->nom);
        $this->get(route('admin.roles'))->assertForbidden();
        $this->get(route('admin.reglages'))->assertForbidden();

        Livewire::actingAs($pg)->test(ListePians::class)
            ->set('nom', 'Nouveau bar')->call('creer')
            ->call('activerCommandes', $bar->id)
            ->call('ajouterPoste', $bar->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('pians', ['nom' => 'Nouveau bar']);
        $this->assertNotNull(ServiceCommandes::de($bar));
        $this->assertSame(1, $bar->caisses()->count());
    }

    public function test_sans_la_permission_l_ecran_reste_ferme(): void
    {
        $this->actingAs(Pg::factory()->create())->get(route('admin.pians'))->assertForbidden();
    }

    public function test_un_chef_ne_la_donne_pas(): void
    {
        $roles = app(GestionRoles::class);
        $chef = Pg::factory()->create();
        $role = $roles->creerRole($this->adminIresam(), 'bb', [P::GererBars], $chef);

        $this->expectException(DroitRefuse::class);
        $roles->creerNiveau($chef, $role, 'aide', [P::GererBars]);
    }
}
