<?php

namespace Tests\Feature\Caisse;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Caisse\Caisse;
use App\Domaines\Caisse\EnrolementCaisse;
use App\Domaines\Caisse\PinBloque;
use App\Domaines\Caisse\PinServeur;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Compte caisse lié au PC (§ 2.3) et PIN serveur (§ 2.4).
 */
class CaisseTest extends TestCase
{
    use RefreshDatabase;

    private Caisse $caisse;

    private Pg $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->adminIresam();
        $this->caisse = Pians::factory()->create(['nom' => 'bb'])->caisses()->create(['nom' => 'Caisse bb 1']);
    }

    public function test_sans_jeton_la_caisse_est_inaccessible(): void
    {
        $this->get('/caisse')->assertRedirect(route('caisse.enregistrer'));
    }

    public function test_un_compte_pg_connecte_ne_suffit_pas_pour_ouvrir_la_caisse(): void
    {
        $this->actingAs($this->admin)->get('/caisse')->assertRedirect(route('caisse.enregistrer'));
    }

    public function test_enregistrer_un_pc_avec_le_code(): void
    {
        $enrolement = app(EnrolementCaisse::class);
        $code = $enrolement->genererCode($this->admin, $this->caisse);

        $jeton = $enrolement->enregistrerLePc($code);

        $this->assertNotNull($jeton);
        $this->assertSame(hash('sha256', $jeton), $this->caisse->fresh()->jeton_hash);
        $this->withCookie(EnrolementCaisse::COOKIE, $jeton)->get('/caisse')->assertOk()->assertSee('Caisse bb 1');
    }

    public function test_le_code_ne_sert_qu_une_fois(): void
    {
        $enrolement = app(EnrolementCaisse::class);
        $code = $enrolement->genererCode($this->admin, $this->caisse);
        $enrolement->enregistrerLePc($code);

        $this->assertNull($enrolement->enregistrerLePc($code));
    }

    public function test_un_code_expire_est_refuse(): void
    {
        $enrolement = app(EnrolementCaisse::class);
        $code = $enrolement->genererCode($this->admin, $this->caisse);

        $this->travel(16)->minutes();

        $this->assertNull($enrolement->enregistrerLePc($code));
    }

    public function test_un_pc_retire_n_est_plus_une_caisse(): void
    {
        $enrolement = app(EnrolementCaisse::class);
        $jeton = $enrolement->enregistrerLePc($enrolement->genererCode($this->admin, $this->caisse));

        $enrolement->retirerLePc($this->admin, $this->caisse);

        $this->withCookie(EnrolementCaisse::COOKIE, $jeton)->get('/caisse')->assertRedirect(route('caisse.enregistrer'));
    }

    public function test_le_pin_est_genere_et_jamais_stocke_en_clair(): void
    {
        $serveur = Pg::factory()->create();
        $pin = app(PinServeur::class)->generer($serveur);

        $this->assertMatchesRegularExpression('/^\d{3}$/', $pin);
        $this->assertNotSame($pin, $serveur->fresh()->pin_hmac);
        $this->assertSame(64, strlen($serveur->fresh()->pin_hmac));
        $this->assertTrue(app(PinServeur::class)->identifier($pin, $this->caisse)->is($serveur));
    }

    public function test_un_nouveau_pin_remplace_l_ancien(): void
    {
        $serveur = Pg::factory()->create();
        $pins = app(PinServeur::class);
        $ancien = $pins->generer($serveur);
        do {
            $nouveau = $pins->generer($serveur);
        } while ($nouveau === $ancien);

        $this->assertNull($pins->identifier($ancien, $this->caisse));
        $this->assertTrue($pins->identifier($nouveau, $this->caisse)->is($serveur));
    }

    public function test_le_pin_a_trois_chiffres_par_defaut(): void
    {
        $pin = app(PinServeur::class)->generer(Pg::factory()->create());

        $this->assertMatchesRegularExpression('/^\d{3}$/', $pin);
    }

    public function test_la_longueur_du_pin_suit_le_reglage(): void
    {
        Reglages::definir('pin.longueur', 5, null);
        $serveur = Pg::factory()->create();
        $pins = app(PinServeur::class);

        $pin = $pins->generer($serveur);

        $this->assertMatchesRegularExpression('/^\d{5}$/', $pin);
        $this->assertTrue($pins->identifier($pin, $this->caisse)->is($serveur));
    }

    public function test_un_pin_d_une_autre_longueur_ne_marche_plus_et_doit_etre_regenere(): void
    {
        $serveur = Pg::factory()->create();
        $pins = app(PinServeur::class);
        Reglages::definir('pin.longueur', 6, null);
        $ancien = $pins->generer($serveur);

        Reglages::definir('pin.longueur', 3, null);

        $this->assertTrue(PinServeur::aRegenerer($serveur->fresh()));
        $this->assertNull($pins->identifier($ancien, $this->caisse));

        $nouveau = $pins->generer($serveur);
        $this->assertFalse(PinServeur::aRegenerer($serveur->fresh()));
        $this->assertTrue($pins->identifier($nouveau, $this->caisse)->is($serveur));
    }

    public function test_trois_essais_rates_bloquent_la_caisse(): void
    {
        $serveur = Pg::factory()->create();
        $pins = app(PinServeur::class);
        $bon = $pins->generer($serveur);
        $faux = $bon === '000' ? '111' : '000';

        $this->assertNull($pins->identifier($faux, $this->caisse));
        $this->assertNull($pins->identifier($faux, $this->caisse));
        $this->assertNull($pins->identifier($faux, $this->caisse));

        $this->assertSame(3, Historique::where('action', 'pin.echec')->count());

        try {
            $pins->identifier($bon, $this->caisse);
            $this->fail('La caisse aurait dû être bloquée.');
        } catch (PinBloque) {
        }

        $this->travel(31)->seconds();
        $this->assertTrue($pins->identifier($bon, $this->caisse)->is($serveur));
    }

    public function test_le_pin_d_un_compte_desactive_ne_marche_pas(): void
    {
        $serveur = Pg::factory()->create();
        $pin = app(PinServeur::class)->generer($serveur);
        $serveur->update(['etat' => EtatCompte::Desactive]);

        $this->assertNull(app(PinServeur::class)->identifier($pin, $this->caisse));
    }
}
