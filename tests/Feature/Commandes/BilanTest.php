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
use App\Domaines\Commandes\OptionCommande;
use App\Domaines\Commandes\ServiceCommandes;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Livewire\Commandes\Bilan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** Le bilan d'une journée du service burger (§ 5) : tickets, argent, ventes, annulations, attente. */
class BilanTest extends TestCase
{
    use RefreshDatabase;

    private Pians $burgers;

    private Produit $classique;

    private Produit $vege;

    private OptionCommande $bacon;

    private Pg $cuisinier;

    private Pg $comptoir;

    private Pg $client;

    private Commandes $commandes;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-12 20:00:00', 'Europe/Paris'));
        $this->commandes = app(Commandes::class);

        $this->burgers = Pians::factory()->create(['nom' => 'burgers', 'a_une_caisse' => false]);
        ServiceCommandes::factory()->create(['pians_id' => $this->burgers->id]);
        $this->classique = Produit::factory()->create(['pians_id' => $this->burgers->id, 'nom' => 'Classique', 'prix_centimes' => 600]);
        $this->vege = Produit::factory()->create(['pians_id' => $this->burgers->id, 'nom' => 'Végé', 'prix_centimes' => 650]);
        $this->bacon = OptionCommande::factory()->create(['pians_id' => $this->burgers->id, 'nom' => 'Bacon', 'supplement_centimes' => 100]);

        $this->cuisinier = Pg::factory()->create();
        $this->donnerRole($this->cuisinier, [Permission::Cuisine], $this->burgers);
        $this->comptoir = Pg::factory()->create();
        $this->donnerRole($this->comptoir, [Permission::PrendreCommande], $this->burgers);

        $this->client = Pg::factory()->create();
        app(Journal::class)->ouvrirCompte(Entite::Asso, $this->client->id);
        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $this->client->id, TypeMouvement::RechargeCb, 20000, Canal::Prestataire));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param  list<array{produit_id: int, qte: int, options?: list<int>}>  $lignes */
    private function commander(array $lignes): Commande
    {
        return $this->commandes->prendre($this->burgers, $this->client, $lignes, $this->comptoir, (string) Str::uuid());
    }

    private function enModeService(Pg $pg): void
    {
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);
    }

    public function test_le_bilan_compte_les_tickets_l_argent_les_ventes_et_les_annulations(): void
    {
        $a = $this->commander([['produit_id' => $this->classique->id, 'qte' => 2, 'options' => [$this->bacon->id]]]); // 2 × 7 € = 14 €
        $b = $this->commander([['produit_id' => $this->vege->id, 'qte' => 1]]); // 6,50 €
        $c = $this->commander([['produit_id' => $this->classique->id, 'qte' => 1]]); // 6 €, annulé

        $this->commandes->avancer($a, $this->cuisinier);
        Carbon::setTestNow(now()->addMinutes(10));
        $this->commandes->avancer($a->fresh(), $this->cuisinier);
        $this->commandes->avancer($b, $this->cuisinier);
        Carbon::setTestNow(now()->addMinutes(4));
        $this->commandes->avancer($b->fresh(), $this->cuisinier);
        $this->commandes->annuler($c->fresh(), $this->comptoir, null, 'Erreur de client');

        $bilan = $this->commandes->bilan($this->burgers, $this->cuisinier, $this->commandes->jourDeService());

        $this->assertSame(2, $bilan['tickets']);
        $this->assertSame(2050, $bilan['encaisse_centimes']);
        $this->assertSame(600, $bilan['rembourse_centimes']);
        $this->assertSame(3, $bilan['total_consos']);
        $this->assertSame('Classique', $bilan['consos'][0]['libelle']);
        $this->assertSame(2, $bilan['consos'][0]['quantite']);
        $this->assertSame(1400, $bilan['consos'][0]['montant_centimes']);
        $this->assertSame(['Bacon' => 2], $bilan['consos'][0]['options']);
        $this->assertSame([['ticket' => 'B-003', 'motif' => 'Erreur de client', 'montant_centimes' => 600, 'apres_preparation' => false]], $bilan['annulations']);
        $this->assertSame(12, $bilan['attente_moyenne']); // 10 et 14 minutes
        $this->assertSame(14, $bilan['attente_max']);
    }

    public function test_un_jour_sans_commande_donne_un_bilan_vide(): void
    {
        $bilan = $this->commandes->bilan($this->burgers, $this->cuisinier, '2020-01-01');

        $this->assertSame(0, $bilan['tickets']);
        $this->assertSame([], $bilan['consos']);
        $this->assertNull($bilan['attente_moyenne']);
    }

    public function test_seule_la_cuisine_voit_le_bilan(): void
    {
        $this->expectException(CommandeRefusee::class);
        $this->commandes->bilan($this->burgers, $this->comptoir, $this->commandes->jourDeService());
    }

    public function test_l_ecran_montre_le_bilan_et_remonte_les_jours(): void
    {
        $this->commander([['produit_id' => $this->classique->id, 'qte' => 1]]);
        $this->enModeService($this->cuisinier);

        $ecran = Livewire::test(Bilan::class)
            ->assertSee('Classique')->assertDontSeeHtml('data-test="lendemain"')
            ->assertSeeHtml('data-test="bilan-tickets"');

        $ecran->call('veille')->assertSet('jour', '2026-12-11')->assertSee('Aucune commande ce jour-là.')
            ->call('lendemain')->assertSet('jour', '2026-12-12')
            ->call('lendemain')->assertSet('jour', '2026-12-12');
    }

    public function test_l_ecran_est_ferme_a_qui_n_a_pas_le_role_cuisine(): void
    {
        $this->enModeService($this->comptoir);

        $this->get('/service/commandes/bilan')->assertForbidden();
    }
}
