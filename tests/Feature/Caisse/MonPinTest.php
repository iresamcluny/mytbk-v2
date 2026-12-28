<?php

namespace Tests\Feature\Caisse;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Livewire\Mytbk\MonPin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** L'écran « Mon PIN serveur ». */
class MonPinTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_premier_pin_ne_parle_pas_d_un_ancien_pin(): void
    {
        $serveur = Pg::factory()->create(['pin_genere_le' => null]);
        $this->donnerRole($serveur, [Permission::Buquer], Pians::factory()->create());

        Livewire::actingAs($serveur)->test(MonPin::class)
            ->assertSee('Générer mon PIN')
            ->assertDontSee('ancien')
            ->call('generer')
            ->assertSee('Note-le maintenant')
            ->assertDontSee('ancien');

        // La fois suivante, l'ancien existe : on prévient avant, puis après.
        $this->travel(1)->days();
        Livewire::actingAs($serveur->fresh())->test(MonPin::class)
            ->assertSee('ancien ne marchera plus')
            ->call('generer')
            ->assertSee('ancien ne marche plus');
    }
}
