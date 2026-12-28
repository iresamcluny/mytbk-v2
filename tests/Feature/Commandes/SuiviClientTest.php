<?php

namespace Tests\Feature\Commandes;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\Produit;
use App\Domaines\Commandes\Commande;
use App\Domaines\Commandes\CommandeRefusee;
use App\Domaines\Commandes\Commandes;
use App\Domaines\Commandes\ServiceCommandes;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Livewire\Commandes\Cuisine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** Le suivi côté PG (§ 5, point 3) : accueil MyTBK, « Mes commandes », écran public. */
class SuiviClientTest extends TestCase
{
    use RefreshDatabase;

    private Pians $burgers;

    private Produit $classique;

    private Pg $comptoir;

    private Pg $cuisinier;

    private Pg $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->burgers = Pians::factory()->create(['nom' => 'burgers', 'a_une_caisse' => false]);
        ServiceCommandes::factory()->create(['pians_id' => $this->burgers->id]);
        $this->classique = Produit::factory()->create(['pians_id' => $this->burgers->id, 'nom' => 'Classique', 'prix_centimes' => 600]);

        $this->comptoir = Pg::factory()->create();
        $this->donnerRole($this->comptoir, [Permission::PrendreCommande], $this->burgers);
        $this->cuisinier = Pg::factory()->create();
        $this->donnerRole($this->cuisinier, [Permission::Cuisine], $this->burgers);

        $this->client = $this->clientAvecCompte(['buque' => 'Machin']);
    }

    private function clientAvecCompte(array $attributs = []): Pg
    {
        $pg = Pg::factory()->create($attributs);
        app(Journal::class)->ouvrirCompte(Entite::Asso, $pg->id);
        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, 5000, Canal::Prestataire));

        return $pg;
    }

    private function commander(?Pg $client = null): Commande
    {
        return app(Commandes::class)->prendre($this->burgers, $client ?? $this->client, [['produit_id' => $this->classique->id, 'qte' => 2]], $this->comptoir, (string) Str::uuid());
    }

    private function enModeService(Pg $pg): void
    {
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);
    }

    public function test_l_accueil_ne_montre_rien_sans_commande(): void
    {
        $this->actingAs($this->client)->get('/accueil')->assertOk()->assertDontSee('Mes commandes');
    }

    public function test_le_client_suit_son_ticket_de_l_attente_au_retrait(): void
    {
        $commande = $this->commander();
        $commandes = app(Commandes::class);

        $this->actingAs($this->client)->get('/accueil')->assertOk()
            ->assertSee('Mes commandes')->assertSee('B-001')->assertSee('En attente')->assertSee('2 × Classique')->assertSee('12,00 €');

        $commandes->avancer($commande, $this->cuisinier);
        $this->get('/accueil')->assertSee('En préparation');

        $commande = $commandes->avancer($commande->fresh(), $this->cuisinier);
        $this->get('/accueil')->assertSee('Prête : à retirer au comptoir')->assertSee('wire:poll.5s', false);

        $commandes->avancer($commande->fresh(), $this->cuisinier);
        $this->get('/accueil')->assertSee('Retirée')->assertSee('wire:poll.60s', false);
    }

    public function test_une_commande_annulee_dit_que_le_client_est_rembourse(): void
    {
        $commande = $this->commander();
        app(Commandes::class)->annuler($commande, $this->comptoir);

        $this->actingAs($this->client)->get('/accueil')->assertSee('Annulée, 12,00 € remboursés');
    }

    public function test_une_commande_terminee_depuis_longtemps_quitte_l_accueil_mais_reste_dans_mes_commandes(): void
    {
        $commande = $this->commander();
        foreach (range(1, 3) as $_) {
            $commande = app(Commandes::class)->avancer($commande->fresh(), $this->cuisinier);
        }
        Carbon::setTestNow(now()->addMinutes(61));

        // Le bloc de suivi a disparu (le buquage « Commande B-001 » reste, lui, dans les mouvements).
        $this->actingAs($this->client)->get('/accueil')->assertDontSee('data-test="mes-commandes"', false);
        $this->get('/mes-commandes')->assertOk()->assertSee('B-001')->assertSee('Retirée');
        Carbon::setTestNow();
    }

    public function test_on_ne_voit_que_ses_propres_commandes(): void
    {
        $autre = $this->clientAvecCompte(['buque' => 'Autre']);
        $this->commander($autre);

        $this->actingAs($this->client)->get('/accueil')->assertDontSee('B-001');
        $this->get('/mes-commandes')->assertOk()->assertDontSee('B-001')->assertSee('Tu n’as encore rien commandé')->assertSee('donne ta buque');
    }

    // --- Écran public ----------------------------------------------------------------------------

    public function test_la_cuisine_cree_change_et_coupe_l_adresse_de_l_ecran_public(): void
    {
        $this->enModeService($this->cuisinier);

        $ecran = Livewire::test(Cuisine::class)->assertSee('L’écran public est coupé')->call('activerEcranPublic');
        $premier = ServiceCommandes::de($this->burgers)->jeton_ecran;
        $this->assertSame(32, strlen($premier));
        $ecran->assertSee('/commandes/ecran/'.$premier);

        $ecran->call('activerEcranPublic');
        $second = ServiceCommandes::de($this->burgers)->jeton_ecran;
        $this->assertNotSame($premier, $second);
        $this->get('/commandes/ecran/'.$premier)->assertNotFound();

        $ecran->call('couperEcranPublic');
        $this->assertNull(ServiceCommandes::de($this->burgers)->jeton_ecran);
        $this->get('/commandes/ecran/'.$second)->assertNotFound();
    }

    public function test_seule_la_cuisine_gere_l_ecran_public(): void
    {
        $this->expectException(CommandeRefusee::class);
        app(Commandes::class)->activerEcranPublic($this->burgers, $this->comptoir);
    }

    public function test_l_ecran_public_montre_les_numeros_sans_connexion_et_sans_aucun_nom(): void
    {
        $service = ServiceCommandes::de($this->burgers);
        $service->update(['jeton_ecran' => 'jeton-de-test-1234567890abcdef12']);
        $commandes = app(Commandes::class);
        $prete = $this->commander();
        $commandes->avancer($commandes->avancer($prete, $this->cuisinier)->fresh(), $this->cuisinier);
        $this->commander($this->clientAvecCompte(['buque' => 'Autre']));
        $retiree = $this->commander();
        foreach (range(1, 3) as $_) {
            $retiree = $commandes->avancer($retiree->fresh(), $this->cuisinier);
        }
        $annulee = $commandes->annuler($this->commander(), $this->comptoir);

        $reponse = $this->get('/commandes/ecran/jeton-de-test-1234567890abcdef12')->assertOk();

        $reponse->assertSee('Prêtes : à retirer au comptoir')->assertSee('B-001')->assertSee('B-002')
            ->assertDontSee('B-003')->assertDontSee($annulee->ticket)
            ->assertDontSee('Machin')->assertDontSee('Autre')->assertDontSee('12,00')
            ->assertSee('wire:poll.5s', false);
        $this->assertEquals(['pretes' => ['B-001'], 'en_preparation' => ['B-002']], $commandes->numerosPourLEcranPublic($this->burgers));
    }

    public function test_un_jeton_inconnu_n_ouvre_rien(): void
    {
        $this->get('/commandes/ecran/nimporte-quoi')->assertNotFound();
    }

    public function test_l_ecran_public_ne_montre_pas_les_tickets_d_un_autre_soir(): void
    {
        $commandes = app(Commandes::class);
        $this->travelTo('2026-11-10 20:00:00');
        $this->commander();
        $this->assertSame(['B-001'], $commandes->numerosPourLEcranPublic($this->burgers)['en_preparation']);

        // Après minuit, c'est le même service ; le lendemain soir, un nouveau B-001 ne se confond plus avec l'ancien.
        $this->travelTo('2026-11-11 00:30:00');
        $this->assertSame(['B-001'], $commandes->numerosPourLEcranPublic($this->burgers)['en_preparation']);
        $this->travelTo('2026-11-11 20:00:00');
        $this->assertSame([], $commandes->numerosPourLEcranPublic($this->burgers)['en_preparation']);
        $this->assertCount(1, $commandes->pourLaCuisine($this->burgers));
    }
}
