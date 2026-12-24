<?php

namespace Tests\Feature\Droits;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Livewire\Caisse\FutsEnPerce;
use App\Livewire\Droits\GestionRole;
use App\Livewire\Reglages\ListeReglages;
use App\Livewire\Stock\EtatStock;
use App\Livewire\Stock\InventaireStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/** Ce qu'un écran a choisi côté serveur ne se change pas depuis le navigateur. */
class EcransVerrouillesTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_chef_ne_lit_pas_le_niveau_d_un_autre_role(): void
    {
        $pg = Pg::factory()->create();
        $role = $this->donnerRole($pg, [Permission::Buquer], chef: true);
        $role->update(['gestion_deleguee' => true]);
        $autre = $this->donnerRole(Pg::factory()->create(), [Permission::GererStock]);

        Livewire::actingAs($pg)->test(GestionRole::class, ['role' => $role])
            ->call('editerNiveau', $autre->niveaux()->value('id'))
            ->assertStatus(404);
    }

    public function test_les_choix_du_serveur_sont_verrouilles(): void
    {
        $bar = Pians::factory()->create();
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::GererStock], $bar);
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);
        $admin = $this->adminIresam();

        $essais = [
            [fn () => Livewire::test(FutsEnPerce::class, ['barId' => $bar->id]), 'barId'],
            [fn () => Livewire::test(EtatStock::class), 'articleEdite'],
            [fn () => Livewire::test(InventaireStock::class), 'dernierInventaire'],
            [fn () => Livewire::actingAs($admin)->test(ListeReglages::class), 'enAttente'],
        ];

        foreach ($essais as [$ecran, $propriete]) {
            try {
                $ecran()->set($propriete, 1);
                $this->fail("$propriete n’est pas verrouillée");
            } catch (CannotUpdateLockedPropertyException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
