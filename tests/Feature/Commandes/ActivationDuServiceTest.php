<?php

namespace Tests\Feature\Commandes;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Commandes\Commande;
use App\Domaines\Commandes\ServiceCommandes;
use App\Domaines\Commandes\StatutCommande;
use App\Domaines\Pians\Pians;
use App\Livewire\Pians\ListePians;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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

    public function test_l_admin_retire_les_commandes_puis_peut_les_remettre(): void
    {
        $burgers = Pians::factory()->create(['nom' => 'burgers', 'a_une_caisse' => false]);
        $ecran = Livewire::actingAs($this->adminIresam())->test(ListePians::class);
        $ecran->call('activerCommandes', $burgers->id);

        $ecran->call('desactiverCommandes', $burgers->id)
            ->assertSee('Prend des commandes (tickets)')
            ->assertDontSee('Ne plus prendre de commandes');
        $this->assertNull(ServiceCommandes::de($burgers));

        $ecran->call('activerCommandes', $burgers->id)->assertSee('Ne plus prendre de commandes');
        $this->assertNotNull(ServiceCommandes::de($burgers));
    }

    public function test_on_ne_retire_pas_les_commandes_tant_qu_un_ticket_est_en_cours(): void
    {
        $service = ServiceCommandes::factory()->create();
        $client = Pg::factory()->create();
        $commande = Commande::create([
            'uuid' => (string) Str::uuid(),
            'pians_id' => $service->pians_id,
            'jour' => now()->toDateString(),
            'numero' => 1,
            'ticket' => 'B-001',
            'pg_id' => $client->id,
            'pris_par_pg_id' => $client->id,
            'entite' => $service->pians->entite,
            'statut' => StatutCommande::AFaire,
            'montant_centimes' => 500,
            'prise_le' => now(),
        ]);
        $ecran = Livewire::actingAs($this->adminIresam())->test(ListePians::class);

        $ecran->call('desactiverCommandes', $service->pians_id)->assertSee('encore en cours');
        $this->assertNotNull(ServiceCommandes::de($service->pians));

        $commande->update(['statut' => StatutCommande::Retiree]);
        $ecran->call('desactiverCommandes', $service->pians_id);

        $this->assertNull(ServiceCommandes::de($service->pians));
        $this->assertNotNull($commande->fresh());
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
