<?php

namespace Tests\Feature\Alcoolemie;

use App\Domaines\Alcoolemie\ProfilCorporel;
use App\Domaines\Alcoolemie\ProfilRefuse;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Reglages\Reglages;
use App\Livewire\Mytbk\MonCompte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Poids et sexe facultatifs : une fois par semaine, 10 kg d'écart au plus.
 */
class ProfilCorporelTest extends TestCase
{
    use RefreshDatabase;

    private function profil(): ProfilCorporel
    {
        return app(ProfilCorporel::class);
    }

    public function test_la_premiere_saisie_est_libre(): void
    {
        $pg = Pg::factory()->create();

        $this->profil()->enregistrer($pg, 82, 'h');

        $pg->refresh();
        $this->assertSame(82, $pg->poids_kg);
        $this->assertSame('h', $pg->sexe);
        $this->assertNotNull($pg->profil_alcool_modifie_le);
    }

    public function test_pas_deux_changements_dans_la_meme_semaine(): void
    {
        $pg = Pg::factory()->create();
        $this->profil()->enregistrer($pg, 70, null);

        $this->expectException(ProfilRefuse::class);
        $this->expectExceptionMessage('Tu pourras de nouveau changer');
        $this->profil()->enregistrer($pg->refresh(), 72, null);
    }

    public function test_un_changement_est_possible_apres_le_delai(): void
    {
        $pg = Pg::factory()->create();
        $this->profil()->enregistrer($pg, 70, null);

        $this->travel(8)->days();
        $this->profil()->enregistrer($pg->refresh(), 75, null);

        $this->assertSame(75, $pg->refresh()->poids_kg);
    }

    public function test_pas_plus_de_10_kg_d_ecart_d_une_semaine_a_l_autre(): void
    {
        $pg = Pg::factory()->create();
        $this->profil()->enregistrer($pg, 70, null);
        $this->travel(8)->days();

        try {
            $this->profil()->enregistrer($pg->refresh(), 81, null);
            $this->fail('11 kg d’écart auraient dû être refusés.');
        } catch (ProfilRefuse $e) {
            $this->assertStringContainsString('10 kg', $e->getMessage());
        }

        $this->profil()->enregistrer($pg->refresh(), 80, null);
        $this->assertSame(80, $pg->refresh()->poids_kg);
    }

    public function test_le_delai_et_l_ecart_sont_des_reglages(): void
    {
        Reglages::definir('alcoolemie.profil_delai_jours', 1, null);
        Reglages::definir('alcoolemie.poids_variation_max_kg', 3, null);
        $pg = Pg::factory()->create();
        $this->profil()->enregistrer($pg, 70, null);
        $this->travel(2)->days();

        $this->expectException(ProfilRefuse::class);
        $this->profil()->enregistrer($pg->refresh(), 74, null);
    }

    public function test_le_poids_reste_dans_les_bornes(): void
    {
        $pg = Pg::factory()->create();

        foreach ([10, 400] as $poids) {
            try {
                $this->profil()->enregistrer($pg, $poids, null);
                $this->fail("$poids kg auraient dû être refusés.");
            } catch (ProfilRefuse) {
            }
        }
        $this->assertNull($pg->refresh()->poids_kg);
    }

    public function test_le_sexe_est_h_ou_f(): void
    {
        $this->expectException(ProfilRefuse::class);
        $this->profil()->enregistrer(Pg::factory()->create(), 70, 'x');
    }

    public function test_effacer_est_toujours_possible_mais_garde_le_delai(): void
    {
        $pg = Pg::factory()->create();
        $this->profil()->enregistrer($pg, 70, 'f');

        $this->profil()->effacer($pg->refresh());

        $pg->refresh();
        $this->assertNull($pg->poids_kg);
        $this->assertNull($pg->sexe);
        $this->assertNotNull($this->profil()->prochainChangement($pg), 'Effacer ne doit pas remettre le délai à zéro.');
    }

    public function test_l_historique_ne_garde_jamais_le_poids(): void
    {
        $pg = Pg::factory()->create();
        $this->profil()->enregistrer($pg, 83, 'f');
        $this->profil()->effacer($pg->refresh());

        $this->assertDatabaseHas('historique', ['action' => 'compte.profil_alcool_modifie', 'sujet_id' => $pg->id]);
        $this->assertDatabaseHas('historique', ['action' => 'compte.profil_alcool_efface', 'sujet_id' => $pg->id]);
        $this->assertStringNotContainsString('83', json_encode(DB::table('historique')->get()->pluck('details')));
    }

    public function test_depuis_mon_compte(): void
    {
        $pg = Pg::factory()->create();

        Livewire::actingAs($pg)->test(MonCompte::class)
            ->set('poids', '68')
            ->set('sexe', 'f')
            ->call('enregistrerProfil')
            ->assertSet('erreurProfil', null);
        $this->assertSame(68, $pg->refresh()->poids_kg);
        $this->assertSame('f', $pg->sexe);

        Livewire::actingAs($pg)->test(MonCompte::class)
            ->set('poids', '75')
            ->call('enregistrerProfil')
            ->assertSee('Tu pourras de nouveau changer');

        Livewire::actingAs($pg)->test(MonCompte::class)->call('effacerProfil');
        $this->assertNull($pg->refresh()->poids_kg);
    }

    public function test_un_poids_avec_une_virgule_est_refuse_avec_un_message(): void
    {
        $pg = Pg::factory()->create();

        Livewire::actingAs($pg)->test(MonCompte::class)
            ->set('poids', '68,5')
            ->call('enregistrerProfil')
            ->assertSet('erreurProfil', 'Le poids s’écrit en kilos, sans virgule (exemple : 68).');
    }
}
