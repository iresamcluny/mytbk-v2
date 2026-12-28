<?php

namespace Tests\Feature\Annuaire;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Livewire\Droits\GestionRole;
use App\Livewire\Rechargement\RechargerUnCompte;
use App\Livewire\SansAlcool\Imposer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Une recherche de PG qui ne trouve personne le dit : sinon on attend, ou on croit à une panne. */
class RechercheSansResultatTest extends TestCase
{
    use RefreshDatabase;

    private const VU = 'data-test="personne-de-trouve"';

    public function test_en_rechargeant_un_compte(): void
    {
        $tresorier = Pg::factory()->create();
        Pg::factory()->create(['buque' => 'Pichet']);
        $this->donnerRole($tresorier, [Permission::RechargerALAncienne])->update(['entite' => Entite::Asso]);
        $this->actingAs($tresorier)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $tresorier->id)->value('id')]);

        Livewire::test(RechargerUnCompte::class)
            ->assertDontSeeHtml(self::VU)
            ->set('recherche', 'z')->assertDontSeeHtml(self::VU)
            ->set('recherche', 'zzzz')->assertSeeHtml(self::VU)
            ->set('recherche', 'Pichet')->assertDontSeeHtml(self::VU);
    }

    public function test_en_ajoutant_un_membre_a_un_role_puis_plus_rien_une_fois_choisi(): void
    {
        $admin = $this->adminIresam();
        $pichet = Pg::factory()->create(['buque' => 'Pichet']);
        $role = MembreRole::where('pg_id', $admin->id)->firstOrFail()->niveau->role;

        Livewire::actingAs($admin)->test(GestionRole::class, ['role' => $role])
            ->set('recherche', 'zzzz')->assertSeeHtml(self::VU)
            ->set('recherche', 'Pichet')->assertDontSeeHtml(self::VU)
            ->call('choisirPg', $pichet->id)->assertDontSeeHtml(self::VU);
    }

    public function test_un_compte_desactive_introuvable_dit_que_seuls_les_comptes_actifs_sont_cherches(): void
    {
        Pg::factory()->create(['buque' => 'Pichet', 'etat' => 'desactive']);

        Livewire::actingAs($this->adminIresam())->test(Imposer::class)
            ->set('recherche', 'Pichet')
            ->assertSee('Personne de trouvé parmi les comptes actifs (ni ZK, ni désactivé).');
    }
}
