<?php

namespace Tests\Feature\Rechargement;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Caisse\Produit;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Rechargement\ClientDePassage;
use App\Domaines\Rechargement\RechargementEnLigne;
use App\Domaines\Rechargement\RechargementRefuse;
use App\Domaines\Rechargement\RechargementsEnLigne;
use App\Domaines\Rechargement\StatutRechargementEnLigne;
use App\Domaines\Reglages\Reglages;
use App\Livewire\Rechargement\PayerSansCompte;
use App\Livewire\Rechargement\QrEnCaisse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Une conso payée par QR code HelloAsso par quelqu'un qui n'a pas de compte :
 * le paiement crédite le « client de passage », la caisse buque le panier,
 * son solde revient à zéro. HelloAsso est simulé.
 */
class PayerSansCompteTest extends TestCase
{
    use RefreshDatabase;

    private Pg $serveur;

    private Pians $bar;

    private Produit $biere;

    private array $lecture = [];

    /** Le numéro du prochain paiement ouvert chez HelloAsso (chacun le sien). */
    private int $prochainId = 6161;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bar = Pians::factory()->create(['nom' => 'Foy’s']);
        $this->biere = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Kro', 'prix_centimes' => 250]);
        $this->serveur = Pg::factory()->create();
        $this->donnerRole($this->serveur, [Permission::Buquer], $this->bar);
        $this->actingAs($this->serveur)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $this->serveur->id)->value('id')]);

        Reglages::definir('rechargement.helloasso_actif', 1, null);
        Reglages::definir('rechargement.qr_caisse_actif', 1, null);
        Reglages::definir('helloasso.organisation', 'asso-test', null);
        Reglages::definir('helloasso.client_id', 'id-test', null);
        Reglages::definir('helloasso.client_secret', 'secret-test', null);

        Http::fake(function (Request $requete) {
            if (str_ends_with($requete->url(), '/oauth2/token')) {
                return Http::response(['access_token' => 'jeton-test', 'expires_in' => 1800]);
            }
            if ($requete->method() === 'POST') {
                return Http::response(['id' => $this->prochainId++, 'redirectUrl' => 'https://www.helloasso.com/associations/asso-test/checkout/passage']);
            }

            return Http::response($this->lecture);
        });
    }

    private function payer(RechargementEnLigne $r): void
    {
        $this->lecture = [
            'id' => $r->checkout_intent_id,
            'metadata' => ['mytbk' => $r->uuid],
            'order' => ['id' => 990001, 'organizationSlug' => 'asso-test', 'amount' => ['total' => $r->montant_centimes], 'payments' => [['amount' => $r->montant_centimes, 'state' => 'Authorized']]],
        ];
    }

    public function test_le_client_sans_compte_paie_et_la_conso_est_buquee(): void
    {
        $ecran = Livewire::test(PayerSansCompte::class)
            ->call('plus', $this->biere->id)->call('plus', $this->biere->id)
            ->assertSee('5,00 €')
            ->call('afficher')
            ->assertSet('erreur', null)
            ->assertSee('data-test="qr"', false);

        $r = RechargementEnLigne::sole();
        $this->assertSame(RechargementEnLigne::ORIGINE_PASSAGE, $r->origine);
        $this->assertSame(500, $r->montant_centimes);
        $this->assertSame([['id' => $this->biere->id, 'qte' => 2]], $r->panier);

        $passage = app(ClientDePassage::class)->pg();
        $this->assertTrue(ClientDePassage::est($passage));

        // Pas encore payé : rien n'est buqué.
        $this->lecture = ['id' => 6161, 'metadata' => ['mytbk' => $r->uuid]];
        $ecran->call('verifier')->assertSee('data-test="qr"', false);
        $this->assertSame(0, Mouvement::de(Entite::Asso)->where('pg_id', $passage->id)->count());

        $this->payer($r);
        $ecran->call('verifier')->assertSee('Payé : 5,00 €')->assertSee('2 Kro');

        // Un crédit, un buquage, un solde à zéro.
        $this->assertSame(0, app(Journal::class)->solde(Entite::Asso, $passage->id));
        $this->assertSame(2, Mouvement::de(Entite::Asso)->where('pg_id', $passage->id)->count());
        $buquage = Mouvement::de(Entite::Asso)->whereKey($r->fresh()->buquage_id)->sole();
        $this->assertSame(-500, $buquage->montant_centimes);
        $this->assertSame($this->bar->id, $buquage->pians_id);
        $this->assertSame($this->serveur->id, $buquage->operateur_pg_id);

        // Relire le paiement ne buque pas une deuxième fois.
        app(RechargementsEnLigne::class)->verifier($r->fresh());
        $this->assertSame(2, Mouvement::de(Entite::Asso)->where('pg_id', $passage->id)->count());
    }

    public function test_le_client_de_passage_est_invisible_dans_les_recherches(): void
    {
        $passage = app(ClientDePassage::class)->pg();
        $this->assertSame(0, Pg::query()->recherche('passage')->where('etat', 'actif')->count());
        $this->assertSame('archive', $passage->etat->value);
        $this->assertNull($passage->password);
    }

    public function test_le_total_est_celui_du_serveur_pas_celui_du_navigateur(): void
    {
        $autreBar = Pians::factory()->create();
        $autre = Produit::factory()->create(['pians_id' => $autreBar->id, 'prix_centimes' => 100]);

        Livewire::test(PayerSansCompte::class)
            ->set('quantites', [$autre->id => 1])
            ->call('afficher')
            ->assertSee('plus en vente');

        $this->assertSame(0, RechargementEnLigne::count());
    }

    public function test_ferme_par_defaut_et_reserve_aux_serveurs_du_mode_service(): void
    {
        Reglages::definir('rechargement.qr_caisse_actif', 0, null);
        Livewire::test(PayerSansCompte::class)->assertSee('n’est pas ouvert');

        $this->expectException(RechargementRefuse::class);
        app(RechargementsEnLigne::class)->demarrerPassage($this->bar, [['id' => $this->biere->id, 'qte' => 1]], $this->serveur);
    }

    public function test_si_la_caisse_refuse_l_argent_reste_sur_le_client_de_passage_et_c_est_note(): void
    {
        $this->serveur->update(['etat' => 'desactive']);
        $r = app(RechargementsEnLigne::class)->demarrerPassage($this->bar, [['id' => $this->biere->id, 'qte' => 1]], $this->serveur->fresh());
        $this->payer($r);
        app(RechargementsEnLigne::class)->verifier($r);

        $this->assertNull($r->fresh()->buquage_id);
        $this->assertSame(StatutRechargementEnLigne::Paye, $r->fresh()->statut);
        $this->assertDatabaseHas('historique', ['action' => 'rechargement.passage_non_buque']);
    }

    public function test_la_page_de_retour_du_client_dit_merci_sans_parler_de_compte(): void
    {
        $r = app(RechargementsEnLigne::class)->demarrerPassage($this->bar, [['id' => $this->biere->id, 'qte' => 1]], $this->serveur);
        $this->payer($r);
        app(RechargementsEnLigne::class)->verifier($r);

        $this->post('/logout');
        $this->get(route('recharger.retour', $r))->assertOk()->assertSee('Merci')->assertDontSee('crédité');
    }

    public function test_le_lien_est_sur_l_ecran_du_qr_code(): void
    {
        Livewire::test(QrEnCaisse::class)->assertSee('data-test="lien-sans-compte"', false);
    }

    public function test_un_serveur_affiche_autant_de_qr_codes_que_le_reglage_le_permet(): void
    {
        Reglages::definir('rechargement.en_ligne_essais_par_heure', 1, null);
        Reglages::definir('rechargement.qr_sans_compte_par_heure', 3, null);
        $panier = [['id' => $this->biere->id, 'qte' => 1]];
        foreach (range(1, 3) as $i) {
            app(RechargementsEnLigne::class)->demarrerPassage($this->bar, $panier, $this->serveur);
        }

        $this->expectException(RechargementRefuse::class);
        $this->expectExceptionMessage('3 QR codes en une heure');
        app(RechargementsEnLigne::class)->demarrerPassage($this->bar, $panier, $this->serveur);
    }

    public function test_la_page_de_retour_dit_que_le_paiement_n_a_pas_abouti(): void
    {
        $r = app(RechargementsEnLigne::class)->demarrerPassage($this->bar, [['id' => $this->biere->id, 'qte' => 1]], $this->serveur);

        $this->get(route('recharger.echec', $r))->assertOk()->assertSee('Paiement non abouti')->assertDontSee('en attente');
        $this->get(route('recharger.retour', $r))->assertSee('Paiement en attente');
    }
}
