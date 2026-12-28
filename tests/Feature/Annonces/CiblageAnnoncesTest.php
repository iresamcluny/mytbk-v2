<?php

namespace Tests\Feature\Annonces;

use App\Domaines\Annonces\Annonce;
use App\Domaines\Annonces\AnnonceRefusee;
use App\Domaines\Annonces\Annonces;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Permission;
use App\Livewire\Annonces\Editer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** Une annonce adressée à certains PG seulement, et la notification au choix. */
class CiblageAnnoncesTest extends TestCase
{
    use RefreshDatabase;

    private Annonces $annonces;

    private Pg $bureau;

    private Pg $vise;

    private Pg $autre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->annonces = app(Annonces::class);
        $this->bureau = Pg::factory()->create(['promo' => 200]);
        $this->donnerRole($this->bureau, [Permission::PublierAnnonce]);
        $this->vise = Pg::factory()->create(['promo' => 225]);
        $this->autre = Pg::factory()->create(['promo' => 224]);
    }

    private function creer(array $surcharge = [], bool $publier = true): Annonce
    {
        $annonce = $this->annonces->enregistrer($this->bureau, null, $surcharge + [
            'titre' => 'Amphi de la 225', 'texte' => 'Jeudi.', 'importante' => true, 'debut_le' => null, 'fin_le' => null,
            'tous_les_pg' => false, 'cibles' => [['type' => 'promo', 'valeur' => '225']],
        ]);
        if ($publier) {
            $this->annonces->publier($annonce, $this->bureau);
        }

        return $annonce->refresh();
    }

    public function test_seuls_les_pg_vises_la_voient_et_doivent_la_lire(): void
    {
        $annonce = $this->creer();

        $this->assertSame([$annonce->id], $this->annonces->enLigne($this->vise)->pluck('id')->all());
        $this->assertTrue($this->annonces->aDesAnnoncesALire($this->vise));
        $this->assertTrue($this->annonces->peutVoir($this->vise, $annonce));

        $this->assertCount(0, $this->annonces->enLigne($this->autre));
        $this->assertFalse($this->annonces->aDesAnnoncesALire($this->autre));
        $this->assertFalse($this->annonces->peutVoir($this->autre, $annonce));

        $this->assertSame(1, $this->annonces->lectures($annonce)['concernes']);
    }

    public function test_on_cible_par_responsabilite_ou_par_role(): void
    {
        $chef = Pg::factory()->create(['promo' => 224]);
        $role = $this->donnerRole($chef, [], chef: true);

        $parNiveau = $this->creer(['cibles' => [['type' => 'niveau', 'valeur' => 'chef²']]]);
        $parRole = $this->creer(['cibles' => [['type' => 'role', 'valeur' => $role->id]]]);

        $this->assertEqualsCanonicalizing([$parNiveau->id, $parRole->id], $this->annonces->enLigne($chef)->pluck('id')->all());
        $this->assertCount(0, $this->annonces->enLigne($this->autre));
        $this->assertTrue($this->annonces->estVise($parNiveau, $chef));
        $this->assertFalse($this->annonces->estVise($parNiveau, $this->autre));
    }

    public function test_il_faut_au_moins_une_cible(): void
    {
        $this->expectException(AnnonceRefusee::class);
        $this->creer(['cibles' => []]);
    }

    public function test_prevenir_envoie_une_seule_notification_aux_vises(): void
    {
        $annonce = $this->creer(['notifier' => true]);
        $this->assertSame(['Amphi de la 225'], $this->vise->notifications()->pluck('data')->pluck('texte')->all());
        $this->assertSame(0, $this->autre->notifications()->count());

        $this->annonces->retirer($annonce, $this->bureau);
        $this->annonces->publier($annonce, $this->bureau);
        $this->assertSame(1, $this->vise->notifications()->count());
    }

    public function test_sans_cocher_personne_n_est_prevenu(): void
    {
        $this->creer();
        $this->assertSame(0, $this->vise->notifications()->count());
    }

    public function test_une_annonce_planifiee_previent_quand_elle_arrive_en_ligne(): void
    {
        $this->creer(['notifier' => true, 'debut_le' => now()->addHour()]);
        $this->artisan('mytbk:notifier-annonces')->assertOk();
        $this->assertSame(0, $this->vise->notifications()->count());

        Carbon::setTestNow(now()->addHours(2));
        $this->artisan('mytbk:notifier-annonces')->assertOk();
        $this->artisan('mytbk:notifier-annonces')->assertOk();
        $this->assertSame(1, $this->vise->notifications()->count());
    }

    public function test_l_ecran_enregistre_le_public(): void
    {
        Livewire::actingAs($this->bureau)->test(Editer::class)
            ->set('titre', 'Pour la 225')
            ->set('public', 'cibles')
            ->set('promos', ['225'])
            ->set('notifier', true)
            ->call('publier')
            ->assertHasNoErrors();

        $annonce = Annonce::query()->sole();
        $this->assertFalse($annonce->tous_les_pg);
        $this->assertTrue($this->annonces->estVise($annonce, $this->vise));
        $this->assertFalse($this->annonces->estVise($annonce, $this->autre));
    }
}
