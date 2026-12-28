<?php

namespace Tests\Feature\Rechargement;

use App\Domaines\Annuaire\BlocageNegatss;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Historique\Historique;
use App\Domaines\Rechargement\RechargementEnLigne;
use App\Domaines\Rechargement\RechargementRefuse;
use App\Domaines\Rechargement\RechargementsEnLigne;
use App\Domaines\Rechargement\StatutRechargementEnLigne;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Rgpd\ExportDonnees;
use App\Livewire\Rechargement\RechargerEnLigne;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Rechargement en ligne par HelloAsso : rien n'est crédité sans relecture du
 * paiement chez HelloAsso, et un paiement ne crédite qu'une fois.
 * HelloAsso est simulé (Http::fake) : aucun appel réseau.
 */
class RechargementsEnLigneTest extends TestCase
{
    use RefreshDatabase;

    private Pg $pg;

    /** Ce que HelloAsso répond quand on relit le paiement (ou une fonction du numéro de paiement). */
    private mixed $lecture = [];

    /** Le numéro du prochain paiement ouvert chez HelloAsso (chacun le sien). */
    private int $prochainId = 4242;

    /** Le lien de paiement que HelloAsso donne. */
    private string $lien = 'https://www.helloasso.com/associations/asso-test/checkout/abc123';

    protected function setUp(): void
    {
        parent::setUp();
        $this->pg = Pg::factory()->create(['buque' => 'Pichet', 'email' => 'pichet@example.test']);
        app(Journal::class)->ouvrirCompte(Entite::Asso, $this->pg->id);

        Reglages::definir('rechargement.helloasso_actif', 1, null);
        Reglages::definir('helloasso.organisation', 'asso-test', null);
        Reglages::definir('helloasso.client_id', 'id-test', null);
        Reglages::definir('helloasso.client_secret', 'secret-test', null);

        Http::fake(function (Request $requete) {
            $url = $requete->url();
            if (str_ends_with($url, '/oauth2/token')) {
                return Http::response(['access_token' => 'jeton-test', 'expires_in' => 1800, 'token_type' => 'bearer']);
            }
            if ($requete->method() === 'POST' && str_ends_with($url, '/v5/organizations/asso-test/checkout-intents')) {
                return Http::response(['id' => $this->prochainId++, 'redirectUrl' => $this->lien]);
            }
            if ($requete->method() === 'GET' && str_contains($url, '/v5/organizations/asso-test/checkout-intents/')) {
                return Http::response(is_callable($this->lecture) ? ($this->lecture)((int) basename($url)) : $this->lecture);
            }

            return Http::response([], 404);
        });
    }

    private function demarrer(int $centimes = 2000): RechargementEnLigne
    {
        return app(RechargementsEnLigne::class)->demarrer($this->pg, $centimes);
    }

    /** HelloAsso dira que ce paiement est payé (ou ce qu'on veut, avec $sur). */
    private function payer(RechargementEnLigne $r, int $paye = 2000, string $etat = 'Authorized', array $sur = []): void
    {
        $this->lecture = array_replace_recursive([
            'id' => $r->checkout_intent_id,
            'redirectUrl' => $this->lien,
            'metadata' => ['mytbk' => $r->uuid],
            'order' => [
                'id' => 777001,
                'organizationSlug' => 'asso-test',
                'formType' => 'Checkout',
                'amount' => ['total' => $paye, 'vat' => 0, 'discount' => 0],
                'payments' => [['id' => 9001, 'amount' => $paye, 'state' => $etat]],
            ],
        ], $sur);
    }

    private function solde(): int
    {
        return app(Journal::class)->solde(Entite::Asso, $this->pg->id);
    }

    public function test_ferme_par_defaut_et_tant_que_helloasso_n_est_pas_rempli(): void
    {
        Reglages::definir('helloasso.client_secret', null, null);
        $this->assertFalse(app(RechargementsEnLigne::class)->ouvert());

        Reglages::definir('helloasso.client_secret', 'secret-test', null);
        Reglages::definir('rechargement.helloasso_actif', 0, null);
        $this->assertFalse(app(RechargementsEnLigne::class)->ouvert());

        $this->expectException(RechargementRefuse::class);
        $this->demarrer();
    }

    public function test_demarrer_envoie_le_montant_et_notre_reference_sans_donnee_personnelle(): void
    {
        $r = $this->demarrer(2000);

        $this->assertSame(4242, $r->checkout_intent_id);
        $this->assertSame($this->lien, $r->lien_paiement);
        $this->assertSame('asso-test', $r->organisation);
        $this->assertSame(StatutRechargementEnLigne::EnAttente, $r->statut);

        Http::assertSent(function (Request $requete) use ($r) {
            if ($requete->method() !== 'POST' || ! str_ends_with($requete->url(), '/checkout-intents')) {
                return false;
            }

            return $requete['totalAmount'] === 2000
                && $requete['initialAmount'] === 2000
                && $requete['metadata'] === ['mytbk' => $r->uuid]
                && $requete->hasHeader('Authorization', 'Bearer jeton-test')
                && ! str_contains($requete->body(), 'Pichet')
                && ! str_contains($requete->body(), 'pichet@example.test');
        });

        // Commencer ne crédite rien.
        $this->assertSame(0, $this->solde());
    }

    public function test_un_paiement_relu_et_autorise_credite_une_seule_fois(): void
    {
        $r = $this->demarrer(2000);
        $this->payer($r);

        $service = app(RechargementsEnLigne::class);
        $service->verifier($r);
        $service->verifier($r->fresh());
        $service->depuisNotification(['eventType' => 'Order', 'metadata' => ['mytbk' => $r->uuid]]);

        $this->assertSame(2000, $this->solde());
        $m = Mouvement::de(Entite::Asso)->where('pg_id', $this->pg->id)->sole();
        $this->assertSame(TypeMouvement::RechargeCb, $m->type);
        $this->assertSame(Canal::Prestataire, $m->canal);
        $this->assertSame($r->uuid, $m->uuid);
        $this->assertSame('HelloAsso : commande n° 777001', $m->motif);

        $r->refresh();
        $this->assertSame(StatutRechargementEnLigne::Paye, $r->statut);
        $this->assertSame(777001, $r->commande_helloasso_id);
        $this->assertSame($m->id, $r->mouvement_id);
        $this->assertTrue(Historique::query()->where('action', 'rechargement.en_ligne_paye')->exists());
    }

    public function test_rien_n_est_credite_si_la_relecture_ne_correspond_pas_en_tout_point(): void
    {
        $cas = [
            'pas encore payé' => fn (RechargementEnLigne $r) => $this->lecture = ['id' => $r->checkout_intent_id, 'metadata' => ['mytbk' => $r->uuid]],
            'paiement refusé' => fn (RechargementEnLigne $r) => $this->payer($r, 2000, 'Refused'),
            'autre référence' => fn (RechargementEnLigne $r) => $this->payer($r, 2000, 'Authorized', ['metadata' => ['mytbk' => '00000000-0000-4000-8000-000000000000']]),
            'autre paiement' => fn (RechargementEnLigne $r) => $this->payer($r, 2000, 'Authorized', ['id' => 1]),
            'montant plus petit' => fn (RechargementEnLigne $r) => $this->payer($r, 100),
            'autre organisation' => fn (RechargementEnLigne $r) => $this->payer($r, 2000, 'Authorized', ['order' => ['organizationSlug' => 'autre-asso']]),
        ];

        foreach ($cas as $nom => $preparer) {
            $r = $this->demarrer(2000);
            $preparer($r);
            $r = app(RechargementsEnLigne::class)->verifier($r);

            $this->assertSame(StatutRechargementEnLigne::EnAttente, $r->statut, $nom);
            $this->assertSame(0, $this->solde(), $nom);
        }
        $this->assertTrue(Historique::query()->where('action', 'rechargement.en_ligne_anomalie')->exists());
    }

    public function test_la_contribution_volontaire_ne_change_pas_le_credit(): void
    {
        $r = $this->demarrer(2000);
        $this->payer($r, 2300);

        app(RechargementsEnLigne::class)->verifier($r);

        $this->assertSame(2000, $this->solde());
    }

    public function test_la_notification_ne_fait_que_declencher_la_relecture(): void
    {
        $r = $this->demarrer(2000);
        $this->lecture = ['id' => $r->checkout_intent_id, 'metadata' => ['mytbk' => $r->uuid]];

        // Une notification qui prétend que c'est payé ne crédite rien si HelloAsso ne le confirme pas.
        $faux = ['eventType' => 'Order', 'metadata' => ['mytbk' => $r->uuid], 'data' => ['amount' => ['total' => 2000], 'payments' => [['state' => 'Authorized']]]];
        $this->postJson(route('helloasso.notification'), $faux)->assertOk();
        $this->assertSame(0, $this->solde());

        // Confirmé chez HelloAsso : crédité, et une seconde notification ne recrédite pas.
        $this->payer($r);
        $this->postJson(route('helloasso.notification'), $faux)->assertOk();
        $this->postJson(route('helloasso.notification'), ['eventType' => 'Payment', 'data' => ['order' => ['checkoutIntentId' => 4242]]])->assertOk();
        $this->assertSame(2000, $this->solde());

        // Une notification inconnue ou illisible : rien, et « reçu » quand même.
        $this->postJson(route('helloasso.notification'), ['metadata' => ['mytbk' => 'pas-un-uuid']])->assertOk();
        $this->call('POST', route('helloasso.notification'), [], [], [], ['CONTENT_TYPE' => 'application/json'], 'pas du json')->assertOk();
    }

    public function test_la_signature_est_exigee_quand_la_cle_est_reglee(): void
    {
        Reglages::definir('helloasso.cle_signature', 'cle-de-signature', null);
        $r = $this->demarrer(2000);
        $this->payer($r);
        $corps = json_encode(['eventType' => 'Order', 'metadata' => ['mytbk' => $r->uuid]]);
        $envoyer = fn (?string $signature) => $this->call('POST', route('helloasso.notification'), [], [], [], array_filter(['CONTENT_TYPE' => 'application/json', 'HTTP_X_HA_SIGNATURE' => $signature]), $corps);

        $envoyer(null)->assertForbidden();
        $envoyer(hash_hmac('sha256', $corps, 'mauvaise-cle'))->assertForbidden();
        $this->assertSame(0, $this->solde());

        $envoyer(strtoupper(hash_hmac('sha256', $corps, 'cle-de-signature')))->assertOk();
        $this->assertSame(2000, $this->solde());
    }

    public function test_le_filtre_d_adresse_ip_quand_il_est_regle(): void
    {
        Reglages::definir('helloasso.ip_autorisees', '51.138.206.200, 4.233.135.234', null);
        $r = $this->demarrer(2000);
        $this->payer($r);

        $this->postJson(route('helloasso.notification'), ['metadata' => ['mytbk' => $r->uuid]])->assertForbidden();
        $this->assertSame(0, $this->solde());

        $this->withServerVariables(['REMOTE_ADDR' => '51.138.206.200'])
            ->postJson(route('helloasso.notification'), ['metadata' => ['mytbk' => $r->uuid]])->assertOk();
        $this->assertSame(2000, $this->solde());
    }

    public function test_le_retour_du_payeur_relit_le_paiement_sans_montrer_le_compte(): void
    {
        $r = $this->demarrer(2000);
        $this->get(route('recharger.retour', $r))->assertOk()->assertSee('Paiement en attente')->assertDontSee('Pichet');

        $this->payer($r);
        $this->get(route('recharger.retour', $r))->assertOk()->assertSee('Paiement reçu')->assertSee('20,00')->assertDontSee('Pichet');
        $this->assertSame(2000, $this->solde());

        // Le PG connecté retourne sur sa page.
        $this->actingAs($this->pg)->get(route('recharger.retour', $r))->assertRedirect(route('recharger'));
        $this->get(route('recharger.retour', ['rechargement' => '00000000-0000-4000-8000-000000000000']))->assertNotFound();
    }

    public function test_un_rush_depuis_la_meme_adresse_ne_ferme_pas_la_page_de_retour(): void
    {
        $r = $this->demarrer(2000);
        // 30 autres payeurs dans la même minute, depuis le wifi de l'école.
        foreach (range(1, 30) as $i) {
            $this->get(route('recharger.retour', ['rechargement' => sprintf('00000000-0000-4000-8000-%012d', $i)]))->assertNotFound();
        }

        $this->get(route('recharger.retour', $r))->assertOk();

        // Une même adresse de paiement, elle, reste limitée : chaque passage relit HelloAsso.
        foreach (range(1, 29) as $i) {
            $this->get(route('recharger.retour', $r));
        }
        $this->get(route('recharger.retour', $r))->assertTooManyRequests();
    }

    public function test_la_tache_de_rattrapage_credite_les_payes_et_abandonne_les_vieux(): void
    {
        $paye = $this->demarrer(2000);
        $oublie = $this->demarrer(1500);
        $this->payer($paye);

        $this->travel(2)->hours();
        $this->artisan('mytbk:verifier-paiements-helloasso')->assertSuccessful();

        $this->assertSame(StatutRechargementEnLigne::Paye, $paye->fresh()->statut);
        $this->assertSame(StatutRechargementEnLigne::Abandonne, $oublie->fresh()->statut);
        $this->assertSame(2000, $this->solde());

        // Payé quand même plus tard : crédité.
        $this->lecture = [];
        $this->payer($oublie->fresh(), 1500, sur: ['order' => ['id' => 777002]]);
        $this->artisan('mytbk:verifier-paiements-helloasso')->assertSuccessful();
        $this->assertSame(StatutRechargementEnLigne::Paye, $oublie->fresh()->statut);
        $this->assertSame(3500, $this->solde());
    }

    public function test_les_bornes_le_nombre_d_essais_et_le_compte_sont_verifies(): void
    {
        foreach ([400, 15001] as $centimes) {
            try {
                $this->demarrer($centimes);
                $this->fail("$centimes doit être refusé.");
            } catch (RechargementRefuse) {
            }
        }

        Reglages::definir('rechargement.en_ligne_essais_par_heure', 2, null);
        $this->demarrer();
        $this->demarrer();
        try {
            $this->demarrer();
            $this->fail('Trop d’essais.');
        } catch (RechargementRefuse $e) {
            $this->assertStringContainsString('Trop de paiements', $e->getMessage());
        }

        $sansCompte = Pg::factory()->create();
        $this->expectException(RechargementRefuse::class);
        app(RechargementsEnLigne::class)->demarrer($sansCompte, 2000);
    }

    public function test_un_lien_de_paiement_qui_ne_vient_pas_de_helloasso_est_refuse(): void
    {
        $this->lien = 'https://helloasso.com.exemple.test/payer';

        try {
            $this->demarrer();
            $this->fail('Lien refusé.');
        } catch (RechargementRefuse) {
        }

        $this->assertSame(StatutRechargementEnLigne::Abandonne, RechargementEnLigne::sole()->statut);
    }

    public function test_un_paiement_en_ligne_leve_le_blocage_automatique(): void
    {
        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $this->pg->id, TypeMouvement::Ajustement, -1000, Canal::Systeme));
        app(BlocageNegatss::class)->appliquer();
        $this->assertTrue($this->pg->refresh()->estZk(Entite::Asso));

        $r = $this->demarrer(2000);
        $this->payer($r);
        app(RechargementsEnLigne::class)->verifier($r);

        $this->assertFalse($this->pg->refresh()->estZk(Entite::Asso));
    }

    public function test_l_ecran_du_pg_envoie_chez_helloasso_et_montre_l_etat(): void
    {
        $this->actingAs($this->pg);

        Livewire::test(RechargerEnLigne::class)
            ->call('choisir', 2000)->assertSet('montant', '20,00')
            ->call('payer')
            ->assertRedirect($this->lien);

        $r = RechargementEnLigne::sole();
        $this->payer($r);

        Livewire::test(RechargerEnLigne::class)
            ->assertSee('En attente du paiement')
            ->call('reverifier', $r->uuid)
            ->assertSee('Payé, compte crédité');
        $this->assertSame(2000, $this->solde());

        $this->get(route('recharger'))->assertOk()->assertSee('Recharger mon compte');
    }

    public function test_l_ecran_dit_quand_c_est_ferme(): void
    {
        Reglages::definir('rechargement.helloasso_actif', 0, null);

        $this->actingAs($this->pg);
        Livewire::test(RechargerEnLigne::class)->assertSee('Le rechargement en ligne est fermé pour l’instant.')->assertDontSee('Payer avec HelloAsso');
    }

    public function test_un_pg_ne_relit_pas_le_paiement_d_un_autre(): void
    {
        $r = $this->demarrer();
        $this->actingAs(Pg::factory()->create());

        Livewire::test(RechargerEnLigne::class)->call('reverifier', $r->uuid)->assertNotFound();
    }

    public function test_les_rechargements_en_ligne_sont_dans_mes_donnees(): void
    {
        $this->demarrer(2000);

        $export = app(ExportDonnees::class)->pour($this->pg);

        $this->assertCount(1, $export['rechargements_en_ligne']);
        $this->assertSame(20, $export['rechargements_en_ligne'][0]['montant_euros']);
    }

    public function test_le_minimum_en_ligne_suit_son_reglage_pas_celui_du_rechargement_a_l_ancienne(): void
    {
        // Le minimum « à l'ancienne » à 1 € ne change rien au paiement en ligne…
        Reglages::definir('rechargement.montant_min_centimes', 100, null);
        try {
            $this->demarrer(100);
            $this->fail('1 € doit être refusé tant que le minimum en ligne est à 5 €.');
        } catch (RechargementRefuse) {
        }

        // … c'est le réglage en ligne qui compte.
        Reglages::definir('rechargement.en_ligne_min_centimes', 100, null);
        $this->assertSame(100, $this->demarrer(100)->montant_centimes);

        // Les explications disent clairement lequel est lequel.
        $this->assertStringContainsString('rechargement.en_ligne_min_centimes', config('mytbk.reglages')['rechargement.montant_min_centimes']['explication']);
        $this->assertStringContainsString('Recharger mon compte', config('mytbk.reglages')['rechargement.en_ligne_min_centimes']['explication']);
    }

    public function test_le_pg_reprend_son_paiement_pendant_15_minutes_puis_l_annule(): void
    {
        $r = $this->demarrer();

        Livewire::actingAs($this->pg)->test(RechargerEnLigne::class)
            ->assertSee('Reprendre le paiement')
            ->call('reprendre', $r->uuid)
            ->assertRedirect($this->lien);

        $this->travel(16)->minutes();
        Livewire::actingAs($this->pg)->test(RechargerEnLigne::class)
            ->assertDontSee('Reprendre le paiement')
            ->call('annuler', $r->uuid)
            ->assertDontSee('En attente du paiement');

        $this->assertSame(StatutRechargementEnLigne::Abandonne, $r->fresh()->statut);
        $this->assertSame(0, $this->solde());
    }

    public function test_annuler_un_paiement_deja_fait_credite_au_lieu_d_annuler(): void
    {
        $r = $this->demarrer();
        $this->payer($r);

        Livewire::actingAs($this->pg)->test(RechargerEnLigne::class)->call('annuler', $r->uuid);

        $this->assertSame(StatutRechargementEnLigne::Paye, $r->fresh()->statut);
        $this->assertSame(2000, $this->solde());
    }

    public function test_abandonner_ne_defait_pas_un_paiement_credite_entre_temps(): void
    {
        // Le serveur a l'écran du QR code ouvert (ligne lue « en attente »),
        // la notification de HelloAsso crédite, puis il appuie sur « Abandonner ».
        $perime = $this->demarrer();
        $this->payer($perime);
        app(RechargementsEnLigne::class)->verifier(RechargementEnLigne::findOrFail($perime->id));
        $this->assertSame(StatutRechargementEnLigne::EnAttente, $perime->statut);

        app(RechargementsEnLigne::class)->abandonner($perime, $this->pg);

        $this->assertSame(StatutRechargementEnLigne::Paye, $perime->fresh()->statut);
        $this->assertNull($perime->fresh()->abandonne_le);
        $this->assertSame(2000, $this->solde());
        $this->assertDatabaseMissing('historique', ['action' => 'rechargement.en_ligne_abandonne']);
    }

    public function test_un_paiement_qui_plante_n_empeche_pas_le_rattrapage_des_suivants(): void
    {
        // Le premier paiement ne peut plus être crédité (son compte a disparu) :
        // avant, l'erreur arrêtait la tâche et les paiements suivants n'étaient jamais relus.
        $sansCompte = Pg::factory()->create();
        app(Journal::class)->ouvrirCompte(Entite::Asso, $sansCompte->id);
        $casse = app(RechargementsEnLigne::class)->demarrer($sansCompte, 2000);
        DB::table('soldes')->where('pg_id', $sansCompte->id)->delete();
        $bon = $this->demarrer(2000);

        $this->lecture = fn (int $id) => [
            'id' => $id,
            'metadata' => ['mytbk' => RechargementEnLigne::where('checkout_intent_id', $id)->value('uuid')],
            'order' => ['id' => 700000 + $id, 'organizationSlug' => 'asso-test', 'amount' => ['total' => 2000], 'payments' => [['amount' => 2000, 'state' => 'Authorized']]],
        ];

        $resultat = app(RechargementsEnLigne::class)->rattraper();

        $this->assertSame(1, $resultat['credites']);
        $this->assertSame(StatutRechargementEnLigne::Paye, $bon->fresh()->statut);
        $this->assertSame(2000, $this->solde());
        $this->assertSame(StatutRechargementEnLigne::EnAttente, $casse->fresh()->statut);
    }

    public function test_une_carte_refusee_est_dite_sans_jamais_cacher_un_paiement_recu(): void
    {
        $r = $this->demarrer();
        $this->lecture = ['id' => $r->checkout_intent_id, 'metadata' => ['mytbk' => $r->uuid]];
        Http::assertSent(fn (Request $q) => ($q['errorUrl'] ?? null) === route('recharger.echec', $r) && $q['backUrl'] === route('recharger.echec', $r) && $q['returnUrl'] === route('recharger.retour', $r));

        foreach ([route('recharger.echec', $r).'?checkoutIntentId=1', route('recharger.retour', [$r, 'code' => 'refused'])] as $retour) {
            $this->actingAs($this->pg)->followingRedirects()->get($retour)
                ->assertSee('Paiement non abouti')->assertDontSee('Paiement en attente de confirmation');
        }
        $this->assertSame(0, $this->solde());

        // L'adresse dit « refusé », HelloAsso dit « payé » : c'est HelloAsso qui compte.
        $this->payer($r);
        $this->actingAs($this->pg)->followingRedirects()->get(route('recharger.echec', $r))
            ->assertSee('Paiement reçu')->assertDontSee('Paiement non abouti');
        $this->assertSame(2000, $this->solde());
    }
}
