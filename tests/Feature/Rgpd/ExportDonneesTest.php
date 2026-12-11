<?php

namespace Tests\Feature\Rgpd;

use App\Domaines\Annuaire\Groupe;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Rgpd\ExportDonnees;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Droit d'accès et de portabilité : « Télécharger mes données » (§ 2.7).
 */
class ExportDonneesTest extends TestCase
{
    use RefreshDatabase;

    public function test_l_export_contient_toutes_les_donnees_du_pg(): void
    {
        $pg = Pg::factory()->create(['prenom' => 'Alice', 'nom' => 'Martin', 'email' => 'alice@example.test']);
        Groupe::create(['nom' => 'Prom 225', 'type' => 'promo'])->membres()->attach($pg->id);
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $pg->id);
        $journal->ouvrirCompte(Entite::Mp, $pg->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, 1500, Canal::Prestataire));
        $journal->enregistrer(new NouvelleEcriture(Entite::Mp, $pg->id, TypeMouvement::ApproEspeces, 700, Canal::Caisse));

        $donnees = app(ExportDonnees::class)->pour($pg);

        $this->assertSame('Alice', $donnees['compte']['prenom']);
        $this->assertSame('alice@example.test', $donnees['compte']['mail']);
        $this->assertSame(['Prom 225'], $donnees['groupes']);
        $this->assertEquals(15, $donnees['comptes']['Asso']['solde']);
        $this->assertEquals(7, $donnees['comptes']['MP']['solde']);
        $this->assertCount(1, $donnees['comptes']['Asso']['mouvements']);
        $this->assertSame('Recharge CB', $donnees['comptes']['Asso']['mouvements'][0]['type']);
        $this->assertSame(1, count($donnees['charte']));
    }

    public function test_l_export_contient_le_poids_et_le_sexe_quand_le_pg_les_a_donnes(): void
    {
        $pg = Pg::factory()->create();
        $pg->forceFill(['poids_kg' => 68, 'sexe' => 'f', 'profil_alcool_modifie_le' => now()])->save();

        $compte = app(ExportDonnees::class)->pour($pg)['compte'];

        $this->assertSame(68, $compte['poids_kg']);
        $this->assertSame('femme', $compte['sexe']);
        $this->assertNotNull($compte['poids_ou_sexe_modifie_le']);
    }

    public function test_l_export_ne_contient_rien_sur_les_autres_pg(): void
    {
        $moi = Pg::factory()->create();
        $autre = Pg::factory()->create(['prenom' => 'Zoé', 'nom' => 'Autrenom', 'email' => 'zoe@example.test']);
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $moi->id);
        $journal->ouvrirCompte(Entite::Asso, $autre->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $autre->id, TypeMouvement::RechargeCb, 9999, Canal::Prestataire));

        $json = json_encode(app(ExportDonnees::class)->pour($moi));

        $this->assertStringNotContainsString('Autrenom', $json);
        $this->assertStringNotContainsString('zoe@example.test', $json);
        $this->assertSame(0, count(json_decode($json, true)['comptes']['Asso']['mouvements']));
    }

    public function test_un_pg_sans_compte_mp_a_null_pour_cette_entite(): void
    {
        $pg = Pg::factory()->create();
        app(Journal::class)->ouvrirCompte(Entite::Asso, $pg->id);

        $donnees = app(ExportDonnees::class)->pour($pg);

        $this->assertNull($donnees['comptes']['MP']);
        $this->assertNotNull($donnees['comptes']['Asso']);
    }

    public function test_le_telechargement_donne_un_fichier_json_et_est_note(): void
    {
        $pg = Pg::factory()->create(['prenom' => 'Alice']);

        $reponse = $this->actingAs($pg)->get('/settings/donnees/export');

        $reponse->assertOk()->assertHeader('Content-Type', 'application/json; charset=UTF-8');
        $this->assertStringContainsString('attachment; filename="mes-donnees-mytbk-', $reponse->headers->get('Content-Disposition'));
        $this->assertSame('Alice', json_decode($reponse->getContent(), true)['compte']['prenom']);
        $this->assertDatabaseHas('historique', ['action' => 'rgpd.donnees_exportees', 'sujet_id' => $pg->id]);
    }

    public function test_il_faut_etre_connecte_pour_telecharger(): void
    {
        $this->get('/settings/donnees/export')->assertRedirect('/login');
    }

    public function test_l_export_contient_l_adresse_ip_des_actions_du_pg(): void
    {
        $pg = Pg::factory()->create();
        DB::table('historique')->insert([
            'auteur_pg_id' => $pg->id, 'action' => 'test.action', 'ip' => '203.0.113.7', 'created_at' => now(),
        ]);

        $donnees = app(ExportDonnees::class)->pour($pg);

        $this->assertSame('203.0.113.7', $donnees['adresses_ip_de_tes_actions'][0]['ip']);
    }
}
