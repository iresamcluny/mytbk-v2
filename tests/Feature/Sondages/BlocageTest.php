<?php

namespace Tests\Feature\Sondages;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\BuquageRefuse;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Caisse\Produit;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Sondages\Sondage;
use App\Domaines\Sondages\Sondages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Le vote obligatoire (§ 5 quater) : un sondage obligatoire clos bloque la
 * conso en caisse (message pour le serveur), pas le rechargement, et se
 * débloque dès le vote. Le rappel de l'accueil le dit au PG.
 */
class BlocageTest extends TestCase
{
    use RefreshDatabase;

    private Pians $bar;

    private Pg $serveur;

    private Pg $client;

    private Produit $coca;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bar = Pians::factory()->create(['nom' => 'bb']);
        $this->coca = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Coca', 'prix_centimes' => 150]);
        $this->serveur = Pg::factory()->create();
        $this->donnerRole($this->serveur, [Permission::Buquer], $this->bar);

        $this->client = Pg::factory()->create(['created_at' => now()->subMonths(3)]);
        app(Journal::class)->ouvrirCompte(Entite::Asso, $this->client->id);
        $this->crediter(2000);
    }

    private function crediter(int $centimes): void
    {
        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $this->client->id, TypeMouvement::RechargeCb, $centimes, Canal::Prestataire));
    }

    private function buquer(): void
    {
        app(Buqueur::class)->buquer($this->bar, $this->client, [['id' => $this->coca->id, 'qte' => 1]], $this->serveur, null, (string) Str::uuid());
    }

    public function test_la_caisse_refuse_un_client_bloque_par_un_sondage_puis_le_debloque_des_son_vote(): void
    {
        $sondage = Sondage::factory()->clos()->obligatoire()->create();

        try {
            $this->buquer();
            $this->fail('Le client n’a pas voté : il ne peut pas consommer.');
        } catch (BuquageRefuse $e) {
            $this->assertStringContainsString('Sondage à voter', $e->getMessage());
            $this->assertStringContainsString($sondage->titre, $e->getMessage());
        }

        app(Sondages::class)->voter($sondage, $this->client, [$sondage->choix()->first()->id]);
        $this->buquer();

        $this->assertSame(1850, app(Journal::class)->solde(Entite::Asso, $this->client->id));
    }

    public function test_une_dispense_debloque_la_caisse(): void
    {
        $sondage = Sondage::factory()->clos()->obligatoire()->create();
        $publieur = Pg::factory()->create();
        $this->donnerRole($publieur, [Permission::PublierSondage]);

        app(Sondages::class)->dispenser($sondage, $this->client, $publieur, 'En stage');
        $this->buquer();

        $this->assertSame(1850, app(Journal::class)->solde(Entite::Asso, $this->client->id));
    }

    public function test_un_sondage_non_clos_ou_non_obligatoire_ne_bloque_pas_la_caisse(): void
    {
        Sondage::factory()->publie()->obligatoire()->create();
        Sondage::factory()->clos()->create();
        $this->buquer();

        $this->assertSame(1850, app(Journal::class)->solde(Entite::Asso, $this->client->id));
    }

    public function test_le_blocage_ne_touche_pas_le_rechargement(): void
    {
        Sondage::factory()->clos()->obligatoire()->create();
        $this->crediter(500);

        $this->assertSame(2500, app(Journal::class)->solde(Entite::Asso, $this->client->id));
    }

    public function test_l_accueil_rappelle_les_sondages_a_voter(): void
    {
        $ouvert = Sondage::factory()->publie()->create(['titre' => 'Quel gala ?']);

        $this->actingAs($this->client)->get('/accueil')->assertOk()
            ->assertSee('1 sondage à voter')
            ->assertSee('Quel gala ?');

        app(Sondages::class)->voter($ouvert, $this->client, [$ouvert->choix()->first()->id]);
        $this->actingAs($this->client)->get('/accueil')->assertOk()->assertDontSee('sondage à voter');
    }

    public function test_l_accueil_annonce_le_blocage(): void
    {
        Sondage::factory()->clos()->obligatoire()->create(['titre' => 'Règlement']);

        $this->actingAs($this->client)->get('/accueil')->assertOk()
            ->assertSee('Tu ne peux plus consommer tant que tu n’as pas voté')
            ->assertSee('Règlement');
    }

    public function test_l_accueil_ne_dit_rien_sans_sondage(): void
    {
        $this->actingAs($this->client)->get('/accueil')->assertOk()
            ->assertDontSee('à voter')
            ->assertDontSee('tant que tu n’as pas voté');
    }
}
