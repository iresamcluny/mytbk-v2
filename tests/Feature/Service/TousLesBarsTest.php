<?php

namespace Tests\Feature\Service;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\ModeService;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Livewire\Caisse\GestionConsos;
use App\Livewire\Service\Caisse;
use App\Livewire\Stock\EtatStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Un rôle sans bar avec « tous les bars » ouvre celui qu'il veut en mode service. */
class TousLesBarsTest extends TestCase
{
    use RefreshDatabase;

    private const DROITS = [Permission::TousLesBars, Permission::Buquer, Permission::GererProduits, Permission::GererStock];

    public function test_un_bouton_par_bar_puis_ses_outils(): void
    {
        $foys = Pians::factory()->create();
        $bb = Pians::factory()->create();
        $this->enService(self::DROITS);

        $this->get('/service')->assertOk()
            ->assertSee('Ouvrir '.$foys->nom)
            ->assertSee('Ouvrir '.$bb->nom)
            ->assertDontSee('ouvrir-la-caisse', false);

        $this->post('/mode/bar', ['pians_id' => $bb->id])->assertRedirect(route('service.tableau'));

        $this->get('/service')->assertOk()
            ->assertSee('ouvrir-la-caisse', false)
            ->assertSee('ouvrir-consos', false)
            ->assertSee('ouvrir-stock', false);

        Livewire::test(Caisse::class)->assertOk()->assertSet('piansId', $bb->id);
        Livewire::test(GestionConsos::class)->assertOk();
        Livewire::test(EtatStock::class)->assertOk();
    }

    public function test_un_nouveau_bar_apparait_et_un_bar_supprime_disparait(): void
    {
        $bar = Pians::factory()->create();
        $this->enService(self::DROITS);
        $this->post('/mode/bar', ['pians_id' => $bar->id]);

        $nouveau = Pians::factory()->create();
        $bar->update(['actif' => false]);

        $this->get('/service')->assertOk()
            ->assertSee('Ouvrir '.$nouveau->nom)
            ->assertDontSee('Ouvrir '.$bar->nom)
            ->assertDontSee('ouvrir-la-caisse', false);
    }

    public function test_un_role_d_une_entite_ne_voit_que_ses_bars(): void
    {
        $asso = Pians::factory()->create();
        $mp = Pians::factory()->mp()->create();
        $role = $this->enService(self::DROITS);
        $role->update(['entite' => Entite::Asso]);

        $this->get('/service')->assertOk()->assertSee('Ouvrir '.$asso->nom)->assertDontSee('Ouvrir '.$mp->nom);
        $this->post('/mode/bar', ['pians_id' => $mp->id])->assertForbidden();
    }

    public function test_sans_la_permission_on_ne_choisit_pas_de_bar(): void
    {
        $bar = Pians::factory()->create();
        $this->enService([Permission::Buquer, Permission::GererStock]);

        $this->get('/service')->assertOk()->assertDontSee('choix-du-bar', false);
        $this->post('/mode/bar', ['pians_id' => $bar->id])->assertForbidden();
        Livewire::test(EtatStock::class)->assertForbidden();
    }

    public function test_changer_de_role_oublie_le_bar(): void
    {
        $bar = Pians::factory()->create();
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, self::DROITS);
        $this->donnerRole($pg, self::DROITS);
        [$un, $deux] = MembreRole::where('pg_id', $pg->id)->orderBy('id')->get()->all();

        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => $un->id]);
        $this->post('/mode/bar', ['pians_id' => $bar->id]);
        $this->assertSame($bar->id, app(ModeService::class)->bar($un)?->id);

        $this->post('/mode/service', ['membre_role_id' => $deux->id]);
        $this->assertNull(app(ModeService::class)->bar($deux));
    }

    /** La permission ne se délègue pas : seul un admin iresam la donne. */
    public function test_la_permission_ne_se_delegue_pas(): void
    {
        $this->assertFalse(Permission::TousLesBars->delegable());
    }

    /** @param  list<Permission>  $permissions */
    private function enService(array $permissions)
    {
        $pg = Pg::factory()->create();
        $role = $this->donnerRole($pg, $permissions);
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);

        return $role;
    }
}
