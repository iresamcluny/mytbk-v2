<?php

namespace Tests\Feature\Commandes;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Commandes\ServiceCommandes;
use App\Domaines\Pians\Pians;
use App\Livewire\Pians\ListePians;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** L'admin iresam fait d'un pian's un service de commandes (§ 5, § 6.2 « modules activés »). */
class ActivationDuServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_l_admin_active_les_commandes_pour_un_pians_avec_un_prefixe_tire_de_son_nom(): void
    {
        $burgers = Pians::factory()->create(['nom' => 'burgers', 'a_une_caisse' => false]);
        $crepes = Pians::factory()->create(['nom' => 'Crêpes', 'a_une_caisse' => false]);

        Livewire::actingAs($this->adminIresam())->test(ListePians::class)
            ->assertSee('Prend des commandes (tickets)')
            ->call('activerCommandes', $burgers->id)
            ->call('activerCommandes', $crepes->id)
            ->assertSee('Prend des commandes (B-001)')
            ->assertSee('Prend des commandes (C-001)');

        $this->assertSame('B', ServiceCommandes::de($burgers)->prefixe);
        $this->assertSame('C', ServiceCommandes::de($crepes)->prefixe);
    }

    public function test_activer_deux_fois_ne_change_rien(): void
    {
        $burgers = Pians::factory()->create(['nom' => 'burgers', 'a_une_caisse' => false]);
        $ecran = Livewire::actingAs($this->adminIresam())->test(ListePians::class);

        $ecran->call('activerCommandes', $burgers->id);
        ServiceCommandes::de($burgers)->update(['prefixe' => 'X']);
        $ecran->call('activerCommandes', $burgers->id);

        $this->assertSame(1, ServiceCommandes::count());
        $this->assertSame('X', ServiceCommandes::de($burgers)->prefixe);
    }

    public function test_la_page_des_pians_reste_reservee_aux_admins(): void
    {
        $this->actingAs(Pg::factory()->create())->get('/admin/pians')->assertForbidden();
    }

    public function test_l_ecran_des_pians_verifie_le_droit_lui_meme(): void
    {
        // Le droit n'est pas laissé à la seule route : l'écran le revérifie à chaque action.
        $pians = Pians::factory()->create(['a_une_caisse' => false]);

        Livewire::actingAs(Pg::factory()->create())->test(ListePians::class)->assertForbidden();

        $this->assertFalse($pians->fresh()->a_une_caisse);
        $this->assertSame(0, ServiceCommandes::count());
    }
}
