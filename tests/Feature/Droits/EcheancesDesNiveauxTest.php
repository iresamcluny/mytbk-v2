<?php

namespace Tests\Feature\Droits;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\DroitRefuse;
use App\Domaines\Droits\Echeances;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Niveau;
use App\Domaines\Droits\Permission as P;
use App\Domaines\Droits\RepetitionRappel;
use App\Domaines\Droits\Role;
use App\Domaines\Historique\Historique;
use App\Domaines\Notifications\Avis;
use App\Livewire\Droits\GestionRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** Expiration d'un niveau et rappels aux chef². */
class EcheancesDesNiveauxTest extends TestCase
{
    use RefreshDatabase;

    private GestionRoles $roles;

    private Pg $chef;

    private Role $bb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 12:00:00');
        $this->roles = app(GestionRoles::class);
        $this->chef = Pg::factory()->create();
        $this->bb = $this->roles->creerRole($this->adminIresam(), 'bb', [P::Buquer], $this->chef);
    }

    private function niveau(Echeances $echeances): Niveau
    {
        return $this->roles->creerNiveau($this->chef, $this->bb, 'motiv’ss', [P::Buquer], echeances: $echeances);
    }

    public function test_les_membres_sortent_du_role_le_lendemain_de_l_expiration(): void
    {
        Notification::fake();
        $niveau = $this->niveau(new Echeances(expireLe: '2027-03-15'));
        $pg = Pg::factory()->create();
        $this->roles->ajouterMembre($this->chef, $this->bb, $pg, $niveau);

        $this->travelTo('2027-03-15 03:10:00');
        $this->artisan('mytbk:expirer-niveaux')->assertSuccessful();
        $this->assertTrue($pg->aLaPermission(P::Buquer));

        $this->travelTo('2027-03-16 03:10:00');
        $this->artisan('mytbk:expirer-niveaux')->assertSuccessful();

        $this->assertFalse($pg->aLaPermission(P::Buquer));
        $this->assertFalse($this->bb->membres()->where('pg_id', $pg->id)->exists());
        $this->assertTrue($this->roles->estChef($this->chef, $this->bb));
        $this->assertNull($niveau->fresh()->expire_le);
        $this->assertTrue(Historique::where('action', 'role.niveau_expire')->exists());
        Notification::assertSentTo($this->chef, Avis::class);
        Notification::assertNotSentTo($pg, Avis::class);
    }

    public function test_un_niveau_chef_n_expire_pas(): void
    {
        $this->expectException(DroitRefuse::class);
        $niveau = $this->bb->niveaux()->where('est_chef', true)->firstOrFail();
        $this->roles->modifierNiveau($this->chef, $niveau, 'chef²', [P::Buquer], new Echeances(expireLe: '2027-06-01'));
    }

    public function test_une_date_passee_est_refusee(): void
    {
        $this->expectException(DroitRefuse::class);
        $this->niveau(new Echeances(expireLe: '2027-03-09'));
    }

    public function test_un_rappel_unique_part_une_seule_fois_au_chef(): void
    {
        Notification::fake();
        $niveau = $this->niveau(new Echeances(rappelLe: '2027-03-12'));

        $this->artisan('mytbk:rappeler-niveaux')->assertSuccessful();
        Notification::assertNothingSent();

        $this->travelTo('2027-03-12 08:00:00');
        $this->artisan('mytbk:rappeler-niveaux')->assertSuccessful();
        $this->artisan('mytbk:rappeler-niveaux')->assertSuccessful();

        Notification::assertSentToTimes($this->chef, Avis::class, 1);
        $this->assertNull($niveau->fresh()->rappel_le);
    }

    public function test_un_rappel_repete_avance_a_la_date_suivante(): void
    {
        Notification::fake();
        $niveau = $this->niveau(new Echeances(repetition: RepetitionRappel::Mois));
        $this->assertSame('2027-04-10', $niveau->rappel_le->format('Y-m-d'));

        // Le cron arrêté deux mois : un seul rappel, puis la prochaine date à venir.
        $this->travelTo('2027-06-15 08:00:00');
        $this->artisan('mytbk:rappeler-niveaux')->assertSuccessful();

        Notification::assertSentToTimes($this->chef, Avis::class, 1);
        $this->assertSame('2027-07-10', $niveau->fresh()->rappel_le->format('Y-m-d'));
    }

    public function test_le_chef_regle_les_dates_depuis_la_page_du_role(): void
    {
        Livewire::actingAs($this->chef)->test(GestionRole::class, ['role' => $this->bb])
            ->call('editerNiveau')
            ->set('nomNiveau', 'zident')
            ->set('expireLe', '2027-09-01')
            ->set('rappelLe', '2027-04-01')
            ->set('repetition', 'trimestre')
            ->call('enregistrerNiveau')
            ->assertSee('Expire le 01/09/2027')
            ->assertSee('Rappel le 01/04/2027, puis tous les 3 mois');

        $niveau = $this->bb->niveaux()->where('nom', 'zident')->firstOrFail();

        Livewire::actingAs($this->chef)->test(GestionRole::class, ['role' => $this->bb])
            ->call('editerNiveau', $niveau->id)
            ->assertSet('expireLe', '2027-09-01')
            ->assertSet('repetition', 'trimestre')
            ->set('expireLe', '')
            ->call('enregistrerNiveau');

        $this->assertNull($niveau->fresh()->expire_le);
    }
}
