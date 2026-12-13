<?php

namespace Tests\Feature\Liens;

use App\Domaines\Annuaire\CarteContact;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Permission;
use App\Domaines\Reglages\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TuysseQveurTest extends TestCase
{
    use RefreshDatabase;

    public function test_sans_la_permission_les_pages_sont_refusees(): void
    {
        $pg = Pg::factory()->create();

        $this->actingAs($pg)->get(route('tuysse'))->assertForbidden();
        $this->actingAs($pg)->get(route('qveur'))->assertForbidden();
        $this->actingAs($pg)->get(route('qveur.police', 'zagoth'))->assertForbidden();
        $this->actingAs($pg)->get(route('qveur.vcard', '225'))->assertForbidden();
    }

    public function test_avec_la_permission_la_page_s_affiche_et_le_mot_de_passe_vient_des_reglages(): void
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::VoirTuysse]);
        Reglages::definir('tuysse.mot_de_passe', 'secret-de-test', null);
        Reglages::definir('tuysse.contact', 'WhatsApp à Quelqu’un', null);

        $this->actingAs($pg)->get(route('tuysse'))->assertOk()
            ->assertSee('Récolte des Tuysses')
            ->assertSee('secret-de-test')
            ->assertSee('WhatsApp à Quelqu’un')
            ->assertSee('https://tuysse.iresam.net');
        // Qveur reste fermé : un droit ne donne pas l'autre.
        $this->actingAs($pg)->get(route('qveur'))->assertForbidden();
    }

    public function test_un_mot_de_passe_n_est_jamais_note_en_clair_dans_les_historiques(): void
    {
        Reglages::definir('qveur.mot_de_passe', 'tres-secret', null);

        $this->assertStringNotContainsString('tres-secret', json_encode(DB::table('historique_reglages')->get()));
        $this->assertStringNotContainsString('tres-secret', json_encode(DB::table('historique')->get()));
        $this->assertSame('tres-secret', Reglages::valeur('qveur.mot_de_passe'));
    }

    public function test_une_adresse_qui_n_est_pas_https_n_est_pas_un_lien(): void
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::VoirQveur]);
        Reglages::definir('qveur.lien_cloud', 'javascript:alert(1)', null);

        $this->actingAs($pg)->get(route('qveur'))->assertOk()->assertDontSee('javascript:alert');
    }

    public function test_les_polices_se_telechargent(): void
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::VoirQveur]);

        $this->actingAs($pg)->get(route('qveur.police', 'zagoth'))->assertOk()->assertDownload('zagoth_complet.ttf');
        $this->actingAs($pg)->get(route('qveur.police', 'inconnue'))->assertNotFound();
    }

    public function test_la_vcard_d_une_promo_vient_de_l_annuaire_sans_les_numeros_masques(): void
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::VoirQveur]);
        Pg::factory()->create(['promo' => '225', 'buque' => 'Visible V', 'nom' => 'Dupont', 'telephone' => '06 11 22 33 44']);
        Pg::factory()->create(['promo' => '225', 'buque' => 'Masque M', 'nom' => 'Martin', 'telephone' => '06 55 66 77 88', 'telephone_masque' => true]);
        Pg::factory()->create(['promo' => '225', 'buque' => 'Sans S', 'telephone' => null]);

        $reponse = $this->actingAs($pg)->get(route('qveur.vcard', '225'))->assertOk();
        $contenu = $reponse->getContent();

        $this->assertStringContainsString('BEGIN:VCARD', $contenu);
        $this->assertStringContainsString('06 11 22 33 44', $contenu);
        $this->assertStringContainsString('Visible V', $contenu);
        $this->assertStringNotContainsString('06 55 66 77 88', $contenu);
        $this->assertSame(1, substr_count($contenu, 'BEGIN:VCARD'));
        $this->actingAs($pg)->get(route('qveur.vcard', '999'))->assertNotFound();
    }

    public function test_seules_les_promos_recentes_sont_proposees(): void
    {
        foreach (['221', '223', '224', '225'] as $promo) {
            Pg::factory()->create(['promo' => $promo]);
        }

        $this->assertSame(['225', '224'], app(CarteContact::class)->promos());
    }
}
