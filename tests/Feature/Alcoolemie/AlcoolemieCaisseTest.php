<?php

namespace Tests\Feature\Alcoolemie;

use App\Domaines\Alcoolemie\Alcoolemie;
use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\SansAlcool;
use App\Domaines\Annuaire\SansAlcoolRefuse;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\BuquageRefuse;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Caisse\Caisse;
use App\Domaines\Caisse\Produit;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Livewire\Service\Caisse as CaisseModeService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * L'alcoolémie estimée en caisse : calcul sur l'historique des deux comptes,
 * blocage automatique (réglage) et « zockage » jusqu'à la fin de la soirée.
 */
class AlcoolemieCaisseTest extends TestCase
{
    use RefreshDatabase;

    private Pians $bar;

    private Caisse $caisse;

    private Pg $serveur;

    private Pg $client;

    private Produit $kro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bar = Pians::factory()->create(['nom' => 'bb']);
        $this->caisse = $this->bar->caisses()->create(['nom' => 'Caisse bb 1']);
        $this->kro = Produit::factory()->alcoolisee()->create(['pians_id' => $this->bar->id, 'nom' => 'Kro', 'prix_centimes' => 100]);

        $this->serveur = Pg::factory()->create();
        $this->donnerRole($this->serveur, [Permission::Buquer], $this->bar);

        $this->client = Pg::factory()->create(['buque' => 'Machin']);
        $this->crediter($this->client, 50000);
    }

    private function crediter(Pg $pg, int $centimes, Entite $entite = Entite::Asso): void
    {
        $journal = app(Journal::class);
        $journal->ouvrirCompte($entite, $pg->id);
        $journal->enregistrer(new NouvelleEcriture(
            $entite, $pg->id, $entite === Entite::Asso ? TypeMouvement::RechargeCb : TypeMouvement::ApproEspeces, $centimes, Canal::Prestataire,
        ));
    }

    private function buquer(int $bieres, ?Pians $bar = null, ?Caisse $caisse = null, ?Produit $produit = null)
    {
        return app(Buqueur::class)->buquer($bar ?? $this->bar, $this->client, [['id' => ($produit ?? $this->kro)->id, 'qte' => $bieres]], $this->serveur, $caisse ?? $this->caisse, (string) Str::uuid());
    }

    private function enModeService(): void
    {
        $this->actingAs($this->serveur)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $this->serveur->id)->value('id')]);
    }

    public function test_le_taux_vient_des_buquages_recents_et_monte_avec_le_temps(): void
    {
        $this->buquer(2);

        $maintenant = app(Alcoolemie::class)->statut($this->client);
        $this->assertSame(0.0, $maintenant->actuel);
        $this->assertGreaterThan(0.2, $maintenant->pic);

        $this->travel(45)->minutes();
        $this->assertGreaterThan(0.15, app(Alcoolemie::class)->statut($this->client)->actuel);
    }

    public function test_un_buquage_annule_ne_compte_pas(): void
    {
        $buquage = $this->buquer(3);
        app(Buqueur::class)->annuler($buquage, $this->serveur);

        $this->travel(45)->minutes();
        $this->assertSame(0.0, app(Alcoolemie::class)->statut($this->client)->actuel);
    }

    public function test_les_deux_comptes_comptent_ensemble(): void
    {
        $barMp = Pians::factory()->mp()->create(['nom' => 'mp']);
        $caisseMp = $barMp->caisses()->create(['nom' => 'Caisse mp']);
        $this->donnerRole($this->serveur, [Permission::Buquer], $barMp);
        $kroMp = Produit::factory()->alcoolisee()->create(['pians_id' => $barMp->id, 'nom' => 'Kro MP', 'prix_centimes' => 100]);
        $this->crediter($this->client, 50000, Entite::Mp);

        $this->buquer(1);
        $this->travel(45)->minutes();
        $seul = app(Alcoolemie::class)->statut($this->client)->actuel;

        $this->buquer(1, $barMp, $caisseMp, $kroMp);
        $this->travel(45)->minutes();
        $deux = app(Alcoolemie::class)->statut($this->client)->actuel;

        $this->assertGreaterThan($seul, $deux);
    }

    public function test_les_buquages_trop_vieux_sont_ignores(): void
    {
        $this->buquer(2);
        $this->travel(13)->hours();

        $this->assertSame(0.0, app(Alcoolemie::class)->statut($this->client)->actuel);
    }

    public function test_le_poids_du_pg_est_utilise_s_il_est_renseigne(): void
    {
        $this->buquer(2);
        $this->travel(45)->minutes();
        $moyen = app(Alcoolemie::class)->statut($this->client);

        $this->client->forceFill(['poids_kg' => 50, 'sexe' => 'f'])->save();
        $leger = app(Alcoolemie::class)->statut($this->client->refresh());

        $this->assertFalse($moyen->profilComplet);
        $this->assertTrue($leger->profilComplet);
        $this->assertGreaterThan($moyen->actuel, $leger->actuel);
    }

    public function test_l_alcoolemie_peut_etre_coupee_par_un_reglage(): void
    {
        $this->assertTrue(Alcoolemie::actif());
        Reglages::definir('alcoolemie.actif', 0, null);
        $this->assertFalse(Alcoolemie::actif());
    }

    public function test_par_defaut_la_caisse_alerte_mais_ne_bloque_pas(): void
    {
        $this->buquer(12); // largement au-dessus du seuil : le serveur décide

        $this->assertTrue(app(Alcoolemie::class)->statut($this->client, [['degre_dixiemes' => 50, 'volume_cl' => 25, 'quantite' => 1]])->seuilDepasse());
    }

    public function test_avec_le_blocage_automatique_la_vente_est_refusee_au_dessus_du_seuil(): void
    {
        Reglages::definir('alcoolemie.blocage_auto', 1, null);

        $this->buquer(2); // sous le seuil : passe

        try {
            $this->buquer(12);
            $this->fail('La vente aurait dû être bloquée.');
        } catch (BuquageRefuse $e) {
            $this->assertStringContainsString('Seuil d’alcoolémie estimé dépassé', $e->getMessage());
        }
    }

    public function test_le_blocage_automatique_ne_touche_pas_aux_consos_sans_alcool(): void
    {
        Reglages::definir('alcoolemie.blocage_auto', 1, null);
        $this->buquer(2);
        $coca = Produit::factory()->create(['pians_id' => $this->bar->id, 'prix_centimes' => 100]);

        $this->assertNotNull($this->buquer(5, produit: $coca));
    }

    public function test_le_serveur_zocke_l_alcool_jusqu_a_la_fin_de_la_soiree(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-11 23:30:00', 'Europe/Paris'));

        $fin = app(SansAlcool::class)->zocker($this->client, $this->serveur, $this->bar);

        $this->assertSame('2026-12-12 06:00:00', Horloge::afficher($fin, 'Y-m-d H:i:s'));
        $this->client->refresh();
        $this->assertFalse($this->client->avec_alcool);
        $this->assertSame($this->serveur->id, $this->client->sans_alcool_impose_par_id);
        $this->assertTrue(app(SansAlcool::class)->estZocke($this->client));
        $this->assertDatabaseHas('historique', ['action' => 'compte.alcool_zocke', 'sujet_id' => $this->client->id, 'auteur_pg_id' => $this->serveur->id]);

        // La caisse refuse l'alcool, sans dire pourquoi.
        $this->expectExceptionMessage('Produit refusé pour ce compte : Kro.');
        $this->buquer(1);
    }

    public function test_apres_minuit_la_fin_de_soiree_est_le_matin_meme(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 02:00:00', 'Europe/Paris'));

        $this->assertSame('2026-12-12 06:00:00', Horloge::afficher(app(SansAlcool::class)->finDeSoiree(), 'Y-m-d H:i:s'));
    }

    public function test_l_heure_de_fin_de_soiree_est_un_reglage(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-11 20:00:00', 'Europe/Paris'));
        Reglages::definir('alcoolemie.fin_de_soiree_heure', 4, null);

        $this->assertSame('2026-12-12 04:00:00', Horloge::afficher(app(SansAlcool::class)->finDeSoiree(), 'Y-m-d H:i:s'));
    }

    public function test_le_serveur_peut_annuler_son_zockage_pas_le_client(): void
    {
        app(SansAlcool::class)->zocker($this->client, $this->serveur, $this->bar);

        $this->assertFalse(app(SansAlcool::class)->peutLever($this->client, $this->client->refresh()));

        app(SansAlcool::class)->lever($this->client, $this->serveur);
        $this->assertTrue($this->client->refresh()->avec_alcool);
        $this->assertNull($this->client->sans_alcool_jusqu_au);
    }

    public function test_un_autre_serveur_ne_peut_pas_annuler_le_zockage(): void
    {
        app(SansAlcool::class)->zocker($this->client, $this->serveur, $this->bar);
        $autre = Pg::factory()->create();

        $this->expectException(SansAlcoolRefuse::class);
        app(SansAlcool::class)->lever($this->client->refresh(), $autre);
    }

    public function test_il_faut_etre_serveur_du_bar_pour_zocker(): void
    {
        $this->expectException(SansAlcoolRefuse::class);
        app(SansAlcool::class)->zocker($this->client, Pg::factory()->create(), $this->bar);
    }

    public function test_on_ne_zocke_pas_son_propre_alcool(): void
    {
        $this->expectException(SansAlcoolRefuse::class);
        app(SansAlcool::class)->zocker($this->serveur, $this->serveur, $this->bar);
    }

    public function test_le_zockage_se_leve_tout_seul_a_la_fin_de_la_soiree(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-11 23:30:00', 'Europe/Paris'));
        app(SansAlcool::class)->zocker($this->client, $this->serveur, $this->bar);

        Carbon::setTestNow(Carbon::parse('2026-12-12 06:10:00', 'Europe/Paris'));
        app(SansAlcool::class)->leverLesTermines();

        $this->assertTrue($this->client->refresh()->avec_alcool);
    }

    public function test_un_sans_alcool_impose_pour_des_jours_n_est_pas_un_zockage(): void
    {
        $this->client->update(['avec_alcool' => false, 'sans_alcool_impose_par_id' => $this->serveur->id, 'sans_alcool_jusqu_au' => now()->addDays(7)]);

        $this->assertFalse(app(SansAlcool::class)->estZocke($this->client->refresh()));
    }

    public function test_l_ecran_montre_l_alerte_et_le_zockage_en_mode_service(): void
    {
        $this->buquer(12);
        $this->travel(40)->minutes();

        $this->enModeService();

        Livewire::test(CaisseModeService::class)
            ->call('choisirClient', $this->client->id)
            ->assertSee('Alcoolémie estimée')
            ->call('simulerPanier', [['id' => $this->kro->id, 'qte' => 1]])
            ->assertSee('Zocker l’alcool jusqu’à la fin de la soirée')
            ->call('zockerAlcool')
            ->assertReturned('ok')
            ->assertSee('Alcool zocké jusqu’à')
            ->call('annulerZockage')
            ->assertReturned('ok')
            ->assertDontSee('Alcool zocké jusqu’à');

        $this->assertTrue($this->client->refresh()->avec_alcool);
    }

    public function test_le_serveur_ne_voit_ni_le_poids_ni_le_sexe(): void
    {
        $this->client->forceFill(['poids_kg' => 83, 'sexe' => 'f'])->save();
        $this->buquer(2);
        $this->travel(40)->minutes();

        $this->enModeService();

        Livewire::test(CaisseModeService::class)
            ->call('choisirClient', $this->client->id)
            ->assertDontSee('83 kg')
            ->assertDontSee('valeurs moyennes');
    }
}
