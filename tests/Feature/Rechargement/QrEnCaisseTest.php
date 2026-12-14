<?php

namespace Tests\Feature\Rechargement;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Rechargement\CodeQr;
use App\Domaines\Rechargement\RechargementEnLigne;
use App\Domaines\Rechargement\RechargementRefuse;
use App\Domaines\Rechargement\RechargementsEnLigne;
use App\Domaines\Rechargement\StatutRechargementEnLigne;
use App\Domaines\Reglages\Reglages;
use App\Livewire\Rechargement\QrEnCaisse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * La caisse affiche un QR code HelloAsso, le client paie sur son téléphone,
 * son compte est crédité une fois le paiement confirmé (solution temporaire,
 * activable dans les Réglages). HelloAsso est simulé.
 */
class QrEnCaisseTest extends TestCase
{
    use RefreshDatabase;

    private Pg $client;

    private Pg $serveur;

    private Pians $bar;

    private array $lecture = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = Pg::factory()->create(['buque' => 'Pichet']);
        app(Journal::class)->ouvrirCompte(Entite::Asso, $this->client->id);

        $this->bar = Pians::factory()->create(['nom' => 'Foy’s']);
        $this->serveur = Pg::factory()->create();
        $this->donnerRole($this->serveur, [Permission::Buquer], $this->bar);
        $this->actingAs($this->serveur)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $this->serveur->id)->value('id')]);

        Reglages::definir('rechargement.helloasso_actif', 1, null);
        Reglages::definir('helloasso.organisation', 'asso-test', null);
        Reglages::definir('helloasso.client_id', 'id-test', null);
        Reglages::definir('helloasso.client_secret', 'secret-test', null);

        Http::fake(function (Request $requete) {
            if (str_ends_with($requete->url(), '/oauth2/token')) {
                return Http::response(['access_token' => 'jeton-test', 'expires_in' => 1800]);
            }
            if ($requete->method() === 'POST') {
                return Http::response(['id' => 5151, 'redirectUrl' => 'https://www.helloasso.com/associations/asso-test/checkout/qr']);
            }

            return Http::response($this->lecture);
        });
    }

    private function payer(RechargementEnLigne $r): void
    {
        $this->lecture = [
            'id' => $r->checkout_intent_id,
            'metadata' => ['mytbk' => $r->uuid],
            'order' => ['id' => 880001, 'organizationSlug' => 'asso-test', 'amount' => ['total' => $r->montant_centimes], 'payments' => [['amount' => $r->montant_centimes, 'state' => 'Authorized']]],
        ];
    }

    public function test_ferme_par_defaut_le_bouton_n_apparait_pas_dans_la_caisse(): void
    {
        $this->get(route('service.caisse'))->assertOk()->assertDontSee('data-test="bouton-recharger-qr"', false);
        Livewire::test(QrEnCaisse::class)->assertSee('Le QR code de paiement n’est pas ouvert pour ce bar.');

        $this->expectException(RechargementRefuse::class);
        app(RechargementsEnLigne::class)->demarrer($this->client, 2000, RechargementEnLigne::ORIGINE_CAISSE, $this->serveur, $this->bar);
    }

    public function test_le_client_scanne_paie_et_son_compte_est_credite(): void
    {
        Reglages::definir('rechargement.qr_caisse_actif', 1, null);
        $this->get(route('service.caisse'))->assertOk()->assertSee('data-test="bouton-recharger-qr"', false);

        $ecran = Livewire::withQueryParams(['pg' => $this->client->id])->test(QrEnCaisse::class)
            ->assertSee('Pichet')
            ->call('choisir', 2000)
            ->call('afficher')
            ->assertSet('erreur', null)
            ->assertSee('data-test="qr"', false)
            ->assertSee('wire:poll', false);

        $r = RechargementEnLigne::sole();
        $this->assertSame(RechargementEnLigne::ORIGINE_CAISSE, $r->origine);
        $this->assertSame($this->serveur->id, $r->demande_par_pg_id);
        $this->assertSame($this->bar->id, $r->pians_id);

        // Pas encore payé : rien ne bouge.
        $this->lecture = ['id' => 5151, 'metadata' => ['mytbk' => $r->uuid]];
        $ecran->call('verifier')->assertSee('data-test="qr"', false);
        $this->assertSame(0, app(Journal::class)->solde(Entite::Asso, $this->client->id));

        $this->payer($r);
        $ecran->call('verifier')->assertSee('Payé : 20,00 € crédités à')->assertDontSee('data-test="qr"', false);

        $this->assertSame(2000, app(Journal::class)->solde(Entite::Asso, $this->client->id));
        $m = Mouvement::de(Entite::Asso)->where('pg_id', $this->client->id)->sole();
        $this->assertSame($this->serveur->id, $m->operateur_pg_id);
        $this->assertStringContainsString('QR code en caisse', $m->motif);

        // Le retour sur le téléphone du client ne montre ni nom ni solde.
        $this->post('/logout');
        $this->get(route('recharger.retour', $r))->assertOk()->assertSee('Paiement reçu')->assertDontSee('Pichet');
    }

    public function test_le_serveur_peut_annuler_un_qr_code_affiche(): void
    {
        Reglages::definir('rechargement.qr_caisse_actif', 1, null);

        Livewire::test(QrEnCaisse::class)
            ->set('recherche', 'Pichet')->call('choisirClient', $this->client->id)
            ->set('montant', '15')->call('afficher')
            ->call('abandonner')
            ->assertSet('paiement', null);

        $this->assertSame(StatutRechargementEnLigne::Abandonne, RechargementEnLigne::sole()->statut);
    }

    public function test_un_bar_du_compte_mp_n_a_jamais_le_qr_code(): void
    {
        Reglages::definir('rechargement.qr_caisse_actif', 1, null);
        $mp = Pians::factory()->mp()->create();

        $this->assertFalse(app(RechargementsEnLigne::class)->qrEnCaisseOuvert($mp));
        $this->assertTrue(app(RechargementsEnLigne::class)->qrEnCaisseOuvert($this->bar));
    }

    public function test_sans_role_de_bar_l_ecran_est_interdit(): void
    {
        $this->post('/mode/pg');

        Livewire::test(QrEnCaisse::class)->assertForbidden();
    }

    public function test_le_code_qr_est_un_svg_sans_entete_xml(): void
    {
        $svg = CodeQr::svg('https://www.helloasso.com/x');

        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringEndsWith('</svg>', $svg);
    }
}
