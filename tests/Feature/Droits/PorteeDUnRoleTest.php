<?php

namespace Tests\Feature\Droits;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Droits\DroitRefuse;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Permission as P;
use App\Domaines\Droits\Role;
use App\Domaines\Historique\Historique;
use App\Domaines\Historique\LectureHistorique;
use App\Domaines\Pians\Pians;
use App\Livewire\Droits\GestionRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Changer le bar (ou service) et l'entité d'un rôle déjà créé. */
class PorteeDUnRoleTest extends TestCase
{
    use RefreshDatabase;

    private GestionRoles $roles;

    private Pg $admin;

    private Pg $chef;

    private Pians $bb;

    private Pians $foys;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();
        $this->roles = app(GestionRoles::class);
        $this->admin = $this->adminIresam();
        $this->chef = Pg::factory()->create();
        $this->bb = Pians::factory()->create(['nom' => 'bb', 'entite' => Entite::Asso]);
        $this->foys = Pians::factory()->create(['nom' => 'foys', 'entite' => Entite::Mp]);
        $this->role = $this->roles->creerRole($this->admin, 'Micro', [P::Buquer], $this->chef, $this->bb);
    }

    public function test_l_admin_change_le_bar_et_l_entite_et_les_droits_suivent(): void
    {
        $this->assertTrue($this->chef->aLaPermission(P::Buquer, $this->bb));

        $this->roles->changerPortee($this->admin, $this->role, $this->foys, Entite::Mp);

        $this->assertFalse($this->chef->aLaPermission(P::Buquer, $this->bb));
        $this->assertTrue($this->chef->aLaPermission(P::Buquer, $this->foys));
        $this->assertSame(Entite::Mp, $this->role->fresh()->entite);
        $this->assertTrue($this->roles->estChef($this->chef, $this->role));

        $ligne = Historique::de($this->role)->get()->firstWhere('action', 'role.portee');
        $this->assertSame(['bar' => 'foys', 'entite' => 'MP'], $ligne->details['apres']);
        $this->assertStringContainsString('foys', implode(' ', LectureHistorique::details($ligne)));
    }

    public function test_un_chef_ne_change_pas_la_portee_de_son_role(): void
    {
        $this->expectException(DroitRefuse::class);
        $this->roles->changerPortee($this->chef, $this->role, $this->foys, null);
    }

    public function test_un_bar_et_une_entite_qui_ne_vont_pas_ensemble_sont_refuses(): void
    {
        $this->expectException(DroitRefuse::class);
        $this->roles->changerPortee($this->admin, $this->role, $this->foys, Entite::Asso);
    }

    public function test_le_role_des_admins_iresam_reste_global(): void
    {
        $this->expectException(DroitRefuse::class);
        $this->roles->changerPortee($this->admin, Role::where('slug', 'iresam')->firstOrFail(), null, Entite::Mp);
    }

    public function test_depuis_la_page_du_role(): void
    {
        Livewire::actingAs($this->admin)->test(GestionRole::class, ['role' => $this->role])
            ->assertSet('piansId', (string) $this->bb->id)
            ->set('piansId', '')
            ->set('entite', '2')
            ->call('enregistrerPortee')
            ->assertHasNoErrors();

        $this->assertNull($this->role->fresh()->pians_id);
        $this->assertSame(Entite::Mp, $this->role->fresh()->entite);
    }
}
