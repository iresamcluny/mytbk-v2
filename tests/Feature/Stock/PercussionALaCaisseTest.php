<?php

namespace Tests\Feature\Stock;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\GestionConsos;
use App\Domaines\Caisse\Produit;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Stock\ArticleStock;
use App\Domaines\Stock\Futs;
use App\Domaines\Stock\MouvementStock;
use App\Domaines\Stock\Stock;
use App\Domaines\Stock\TypeMouvementStock;
use App\Livewire\Caisse\FutsEnPerce;
use App\Livewire\Service\Caisse as CaisseModeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Buquer une pression dont le fût n'est pas percuté, alors qu'il en reste
 * en stock : la caisse propose la percussion, le serveur valide (oui / non).
 */
class PercussionALaCaisseTest extends TestCase
{
    use RefreshDatabase;

    private Pians $bar;

    private Pg $serveur;

    private Pg $client;

    private ArticleStock $fut;

    private Produit $pinte;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bar = Pians::factory()->create(['nom' => "foy's"]);
        $this->serveur = Pg::factory()->create();
        $this->donnerRole($this->serveur, [Permission::Buquer], $this->bar);
        $this->actingAs($this->serveur)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $this->serveur->id)->value('id')]);

        $this->client = Pg::factory()->create();
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $this->client->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $this->client->id, TypeMouvement::RechargeCb, 5000, Canal::Prestataire));

        $stock = app(Stock::class);
        $this->fut = $stock->enregistrerArticle($this->bar, $this->serveur, ['nom' => 'Blonde 30 L', 'unite' => 'fût', 'fut_volume_cl' => 3000]);
        $stock->recevoir($this->bar, $this->serveur, [['conditionnement_id' => $this->fut->conditionnements()->first()->id, 'nombre' => 2]]);

        $this->pinte = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Pinte', 'prix_centimes' => 450, 'volume_cl' => 50]);
        app(GestionConsos::class)->definirFut($this->pinte, $this->fut->id, $this->serveur);
    }

    private function panier(): array
    {
        return [['id' => $this->pinte->id, 'qte' => 2]];
    }

    private function ecran()
    {
        return Livewire::test(CaisseModeService::class)->call('choisirClient', $this->client->id);
    }

    private function buquages(): int
    {
        return Mouvement::de(Entite::Asso)->where('type', TypeMouvement::Conso)->count();
    }

    private function percussions(): int
    {
        return MouvementStock::where('type', TypeMouvementStock::Percussion)->count();
    }

    public function test_un_fut_pas_percute_avec_de_la_reserve_propose_la_percussion_sans_buquer(): void
    {
        $this->ecran()
            ->call('buquer', $this->panier(), (string) Str::uuid())
            ->assertReturned('percussion')
            ->assertSet('percussionPropo', [['nom' => 'Blonde 30 L', 'reserve' => 2]]);

        $this->assertSame(0, $this->buquages());
        $this->assertSame(0, $this->percussions());
    }

    public function test_oui_percute_puis_buque_et_la_vente_compte_sur_le_nouveau_fut(): void
    {
        $this->ecran()
            ->call('buquer', $this->panier(), (string) Str::uuid(), null, 'oui')
            ->assertReturned('ok')
            ->assertDispatched('futs-modifies');

        $this->assertSame(1, $this->buquages());
        $this->assertSame(1, $this->percussions());
        $this->assertSame(1, app(Stock::class)->quantite($this->fut));
        $ligne = app(Futs::class)->etat($this->bar)->first();
        $this->assertSame(3000 - 100, $ligne['restantCl']);
    }

    public function test_non_buque_sans_percuter(): void
    {
        $this->ecran()
            ->call('buquer', $this->panier(), (string) Str::uuid(), null, 'non')
            ->assertReturned('ok');

        $this->assertSame(1, $this->buquages());
        $this->assertSame(0, $this->percussions());
    }

    public function test_un_fut_deja_en_perce_ne_demande_rien(): void
    {
        app(Stock::class)->percuter($this->fut, $this->serveur);

        $this->ecran()->call('buquer', $this->panier(), (string) Str::uuid())->assertReturned('ok');

        $this->assertSame(1, $this->percussions());
    }

    public function test_sans_reserve_en_stock_on_ne_propose_rien(): void
    {
        app(Stock::class)->perte($this->fut, 2, 'Fuite', $this->serveur);

        $this->ecran()->call('buquer', $this->panier(), (string) Str::uuid())->assertReturned('ok');

        $this->assertSame(0, $this->percussions());
    }

    public function test_un_buquage_refuse_defait_la_percussion(): void
    {
        $pauvre = Pg::factory()->create();
        app(Journal::class)->ouvrirCompte(Entite::Asso, $pauvre->id);

        Livewire::test(CaisseModeService::class)
            ->call('choisirClient', $pauvre->id)
            ->call('buquer', [['id' => $this->pinte->id, 'qte' => 20]], (string) Str::uuid(), null, 'oui')
            ->assertReturned('refus');

        $this->assertSame(0, $this->buquages());
        $this->assertSame(2, app(Stock::class)->quantite($this->fut));
        $this->assertSame('aucun', app(Futs::class)->etat($this->bar)->first()['etat']);
    }

    public function test_une_conso_sans_fut_ne_propose_rien(): void
    {
        $biere = Produit::factory()->create(['pians_id' => $this->bar->id, 'prix_centimes' => 200]);

        $this->ecran()->call('buquer', [['id' => $biere->id, 'qte' => 1]], (string) Str::uuid())->assertReturned('ok');
    }

    public function test_le_serveur_declare_un_fut_vide_depuis_la_caisse_et_percute_le_suivant(): void
    {
        app(Stock::class)->percuter($this->fut, $this->serveur);

        $this->ecran()
            ->call('declarerFutVide', $this->fut->id, true)
            ->assertReturned('ok')
            ->assertSee('fût vide, le suivant est percuté')
            ->assertDispatched('futs-modifies');

        $this->assertSame(2, $this->percussions());
        $this->assertSame(0, app(Stock::class)->quantite($this->fut));
        $this->assertSame(3000, app(Futs::class)->etat($this->bar)->first()['restantCl']);
    }

    public function test_declarer_vide_un_fut_qui_n_est_pas_en_perce_ou_d_un_autre_bar_est_refuse(): void
    {
        $this->ecran()->call('declarerFutVide', $this->fut->id, false)->assertReturned('refus');

        $autre = Pians::factory()->create();
        $futAutre = app(Stock::class)->enregistrerArticle($autre, $this->serveur, ['nom' => 'Ailleurs', 'fut_volume_cl' => 3000]);
        $this->ecran()->call('declarerFutVide', $futAutre->id, false)->assertReturned('refus');
    }

    public function test_la_bande_des_futs_se_redessine_quand_la_caisse_le_demande(): void
    {
        app(Stock::class)->percuter($this->fut, $this->serveur);

        $bande = Livewire::test(FutsEnPerce::class, ['barId' => $this->bar->id])->assertSee('30,0 L');

        app(Stock::class)->viderFut($this->fut, $this->serveur);
        $bande->dispatch('futs-modifies')->assertSee('à percuter')->assertDontSee('30,0 L');
    }
}
