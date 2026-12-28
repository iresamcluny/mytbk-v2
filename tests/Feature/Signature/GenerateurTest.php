<?php

namespace Tests\Feature\Signature;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Permission;
use App\Livewire\Signature\Generateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * « Signature gadz », ouverte depuis Ressources : les droits, le point de
 * départ tiré du PG, les polices du site. Le dessin et les exports sont en
 * JavaScript (resources/js/signature.js) et ne touchent pas le serveur.
 */
class GenerateurTest extends TestCase
{
    use RefreshDatabase;

    private function pgAvecRessources(array $attributs = []): Pg
    {
        $pg = Pg::factory()->create($attributs);
        $this->donnerRole($pg, [Permission::VoirQveur]);

        return $pg;
    }

    public function test_sans_le_droit_ressources_la_page_est_refusee(): void
    {
        $this->actingAs(Pg::factory()->create())->get(route('qveur.signature'))->assertForbidden();
    }

    public function test_il_faut_etre_connecte(): void
    {
        $this->get(route('qveur.signature'))->assertRedirect(route('login'));
    }

    public function test_ressources_mene_a_la_signature_et_on_en_revient(): void
    {
        $pg = $this->pgAvecRessources();

        $this->actingAs($pg)->get(route('qveur'))->assertOk()->assertSee(route('qveur.signature'), false);
        $this->actingAs($pg)->get(route('qveur.signature'))->assertOk()
            ->assertSee('data-test="signature"', false)
            ->assertSee('aria-label="Retour : Ressources"', false);
    }

    public function test_ressources_cite_les_auteurs_sous_chaque_bouton(): void
    {
        $this->actingAs($this->pgAvecRessources())->get(route('qveur'))->assertOk()
            ->assertSeeInOrder(['data-test="lien-signature"', 'data-test="credit-signature"', 'Echo 151 Cl225'], false)
            ->assertSeeInOrder(['data-test="lien-biaude"', 'data-test="credit-biaude"', 'Leone 133 Cl225'], false);
    }

    public function test_la_signature_commence_par_ce_que_l_on_sait_du_pg(): void
    {
        $pg = $this->pgAvecRessources(['buque' => 'Zouk', 'fams' => '92-123', 'tbk' => 'Li', 'promo' => '223']);

        Livewire::actingAs($pg)->test(Generateur::class)
            ->assertViewHas('options', fn (array $options) => $options['depart'] === ['buque' => 'Zouk', 'fams' => '92-123', 'proms' => 'Li223']
                && collect($options['polices'])->pluck('id')->all() === ['clunsois', 'zagoth']
                && str_ends_with($options['polices'][0]['url'], '/qveur/polices/clunsois'));
    }

    public function test_une_police_du_site_est_servie_a_la_page(): void
    {
        $this->actingAs($this->pgAvecRessources())->get(route('qveur.police', 'clunsois'))->assertOk();
    }

    public function test_le_script_n_envoie_rien_au_serveur(): void
    {
        $script = File::get(resource_path('js/signature.js')).File::get(resource_path('js/signature/pdf.js'));

        $this->assertStringNotContainsString('method: \'POST\'', $script);
        $this->assertStringNotContainsString('X-CSRF-TOKEN', $script);
        $this->assertStringNotContainsString('innerHTML', $script, 'Une image importée ne doit jamais être recopiée dans la page.');
    }

    public function test_la_page_dit_quand_les_textes_sont_reduits_pour_tenir(): void
    {
        $this->actingAs($this->pgAvecRessources())->get(route('qveur.signature'))->assertOk()
            ->assertSee('data-test="reduction"', false);
    }
}
