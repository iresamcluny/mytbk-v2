<?php

namespace Tests\Feature\Caisse;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Caisse\Caisse;
use App\Domaines\Caisse\EnrolementCaisse;
use App\Domaines\Caisse\PinBloque;
use App\Domaines\Caisse\PinServeur;
use App\Domaines\Caisse\PinTropRecent;
use App\Domaines\Droits\Permission;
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

    public function test_le_code_est_accepte_sans_tiret_avec_des_espaces_ou_en_minuscules(): void
    {
        $enrolement = app(EnrolementCaisse::class);
        $code = $enrolement->genererCode($this->admin, $this->caisse);

        $this->assertNotNull($enrolement->enregistrerLePc(' '.strtolower(str_replace('-', ' ', $code)).' '));
    }

    public function test_le_code_n_a_pas_de_lettre_qui_ressemble_a_un_chiffre(): void
    {
        $codes = implode('', array_map(fn () => app(EnrolementCaisse::class)->genererCode($this->admin, $this->caisse), range(1, 30)));

        $this->assertDoesNotMatchRegularExpression('/[O0I1L]/', $codes);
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
        Reglages::definir('pin.delai_changement_heures', 0, null);
        $ancien = $pins->generer($serveur);
        do {
            $nouveau = $pins->generer($serveur);
        } while ($nouveau === $ancien);

        $this->assertNull($pins->identifier($ancien, $this->caisse));
        $this->assertTrue($pins->identifier($nouveau, $this->caisse)->is($serveur));
    }

    public function test_le_pin_ne_se_change_qu_une_fois_par_jour(): void
    {
        Reglages::definir('pin.delai_changement_heures', 24, null);
        $serveur = Pg::factory()->create();
        $pins = app(PinServeur::class);
        $pin = $pins->generer($serveur);

        try {
            $pins->generer($serveur->fresh());
            $this->fail('Le second changement du jour aurait dû être refusé.');
        } catch (PinTropRecent) {
            // attendu
        }

        $this->assertTrue($pins->identifier($pin, $this->caisse)->is($serveur));

        $this->travel(25)->hours();
        $this->assertMatchesRegularExpression('/^\d{3}$/', $pins->generer($serveur->fresh()));
    }

    public function test_un_pin_a_la_mauvaise_longueur_se_remplace_sans_attendre(): void
    {
        Reglages::definir('pin.delai_changement_heures', 24, null);
        $serveur = Pg::factory()->create();
        $pins = app(PinServeur::class);
        $pins->generer($serveur);
        Reglages::definir('pin.longueur', 4, null);

        $this->assertMatchesRegularExpression('/^\d{4}$/', $pins->generer($serveur->fresh()));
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

    public function test_le_pin_d_un_pg_qui_n_est_pas_du_bar_ne_remet_pas_le_compteur_a_zero(): void
    {
        $pins = app(PinServeur::class);
        $curieux = Pg::factory()->create();
        $sien = $pins->generer($curieux);
        $faux = $sien === '000' ? '111' : '000';

        // Deux essais ratés, son propre PIN (reconnu, mais il n'est pas serveur ici), puis un troisième raté.
        $this->assertNull($pins->identifier($faux, $this->caisse));
        $this->assertNull($pins->identifier($faux, $this->caisse));
        $this->assertTrue($pins->identifier($sien, $this->caisse)->is($curieux));
        $this->assertNull($pins->identifier($faux, $this->caisse));

        $this->expectException(PinBloque::class);
        $pins->identifier($sien, $this->caisse);
    }

    public function test_le_pin_d_un_serveur_du_bar_remet_le_compteur_a_zero(): void
    {
        $pins = app(PinServeur::class);
        $serveur = Pg::factory()->create();
        $this->donnerRole($serveur, [Permission::Buquer], $this->caisse->pians);
        $bon = $pins->generer($serveur);
        $faux = $bon === '000' ? '111' : '000';

        $this->assertNull($pins->identifier($faux, $this->caisse));
        $this->assertNull($pins->identifier($faux, $this->caisse));
        $this->assertTrue($pins->identifier($bon, $this->caisse)->is($serveur));
        $this->assertNull($pins->identifier($faux, $this->caisse));
        $this->assertNull($pins->identifier($faux, $this->caisse));

        $this->assertTrue($pins->identifier($bon, $this->caisse)->is($serveur));
    }

    public function test_le_serveur_d_un_autre_bar_ne_remet_pas_le_compteur_a_zero(): void
    {
        $pins = app(PinServeur::class);
        $voisin = Pg::factory()->create();
        $this->donnerRole($voisin, [Permission::Buquer], Pians::factory()->create(['nom' => 'foy’s']));
        $sien = $pins->generer($voisin);
        $faux = $sien === '000' ? '111' : '000';

        $this->assertNull($pins->identifier($faux, $this->caisse));
        $this->assertNull($pins->identifier($faux, $this->caisse));
        $pins->identifier($sien, $this->caisse);
        $this->assertNull($pins->identifier($faux, $this->caisse));

        $this->expectException(PinBloque::class);
        $pins->identifier($faux, $this->caisse);
    }

    public function test_les_blocages_qui_s_enchainent_durent_de_plus_en_plus_longtemps(): void
    {
        Reglages::definir('pin.blocage_max_secondes', 100, null);
        $pins = app(PinServeur::class);
        $serveur = Pg::factory()->create();
        $this->donnerRole($serveur, [Permission::Buquer], $this->caisse->pians);
        $bon = $pins->generer($serveur);
        $faux = $bon === '000' ? '111' : '000';

        $rater = function () use ($pins, $faux) {
            for ($i = 0; $i < 3; $i++) {
                $this->assertNull($pins->identifier($faux, $this->caisse));
            }
        };
        $estBloquee = function () use ($pins, $bon) {
            try {
                $pins->identifier($bon, $this->caisse);

                return false;
            } catch (PinBloque) {
                return true;
            }
        };

        // 1er blocage : 30 s. Le 2e : 60 s. Le 3e : 100 s (plafond du réglage) et non 120 s.
        $rater();
        $this->travel(29)->seconds();
        $this->assertTrue($estBloquee());
        $this->travel(2)->seconds();

        $rater();
        $this->travel(59)->seconds();
        $this->assertTrue($estBloquee());
        $this->travel(2)->seconds();

        $rater();
        $this->travel(99)->seconds();
        $this->assertTrue($estBloquee());
        $this->travel(2)->seconds();

        $this->assertSame(
            [30, 60, 100],
            Historique::where('action', 'pin.blocage')->orderBy('id')->get()->map(fn ($h) => $h->details['secondes'])->all(),
        );

        // Le bon PIN d'un serveur du bar fait repartir la série de zéro.
        $this->assertFalse($estBloquee());
        $rater();
        $this->travel(31)->seconds();
        $this->assertFalse($estBloquee());
    }

    public function test_le_pin_d_un_compte_desactive_ne_marche_pas(): void
    {
        $serveur = Pg::factory()->create();
        $pin = app(PinServeur::class)->generer($serveur);
        $serveur->update(['etat' => EtatCompte::Desactive]);

        $this->assertNull(app(PinServeur::class)->identifier($pin, $this->caisse));
    }
}
