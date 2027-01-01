<?php

namespace Tests\Feature\Annuaire;

use App\Domaines\Annuaire\CarteContact;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\DroitRefuse;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Role;
use App\Livewire\Annuaire\Annuaire;
use App\Livewire\Droits\GestionRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RolesCachesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: Role, 1: Pg} un rôle « Fanfare » et son unique membre (le chef²) */
    private function fanfare(): array
    {
        $role = Role::factory()->create(['nom' => 'Fanfare']);
        $niveau = $role->niveaux()->create(['nom' => 'chef²', 'rang' => 1, 'est_chef' => true, 'permissions' => []]);
        $pg = Pg::factory()->create(['prenom' => 'Jeanne', 'nom' => 'Martin', 'telephone' => '06 11 22 33 44']);
        $role->membres()->create(['pg_id' => $pg->id, 'niveau_id' => $niveau->id]);

        return [$role, $pg];
    }

    public function test_un_admin_cache_puis_reaffiche_un_role_depuis_sa_page(): void
    {
        [$role] = $this->fanfare();

        $page = Livewire::actingAs($this->adminIresam())->test(GestionRole::class, ['role' => $role])
            ->assertSee('Cacher de l’annuaire')
            ->call('basculerDansAnnuaire')
            ->assertSee('Afficher dans l’annuaire')
            ->assertSee('Rôle caché de l’annuaire');
        $this->assertFalse($role->fresh()->dans_annuaire);

        $page->call('basculerDansAnnuaire');
        $this->assertTrue($role->fresh()->dans_annuaire);
    }

    public function test_un_chef_ne_regle_pas_l_affichage_dans_l_annuaire(): void
    {
        [$role, $chef] = $this->fanfare();

        $this->expectException(DroitRefuse::class);
        app(GestionRoles::class)->definirDansAnnuaire($chef, $role, false);
    }

    public function test_un_role_cache_disparait_de_l_annuaire_et_des_vcards(): void
    {
        [$role] = $this->fanfare();
        $voit = Pg::factory()->create();
        $role->update(['dans_annuaire' => false]);

        // Ni dans la liste des rôles, ni dans le choix des Vcards.
        Livewire::actingAs($voit)->test(Annuaire::class)
            ->assertDontSee('Fanfare')
            // Ni en le cherchant, ni sous le nom de ses membres, qui restent trouvables.
            ->set('recherche', 'Fanfare')->assertDontSee('Martin')
            ->set('recherche', 'Martin')->assertSeeHtml('data-test="personne"')->assertDontSee('Fanfare');

        $this->assertNull(app(CarteContact::class)->pour([], [$role->id]));
    }
}
