<?php

namespace Tests\Feature\Biaude;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Biaude\FichiersBiaude;
use App\Livewire\Biaude\Fichiers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * L'admin dépose le modèle 3D, les images d'exemple et les polices depuis le site.
 * Le contenu est contrôlé, jamais le nom envoyé.
 */
class DepotDesFichiersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_l_ecran_est_reserve_aux_reglages_avances(): void
    {
        $this->actingAs(Pg::factory()->create())->get(route('admin.biaude'))->assertForbidden();
        $this->actingAs($this->adminIresam())->get(route('admin.biaude'))->assertOk()->assertSee('data-test="fichier-modele"', false);
    }

    public function test_un_modele_glb_se_depose_et_la_page_s_installe(): void
    {
        $fichier = UploadedFile::fake()->createWithContent('nimporte.bin', 'glTF'.str_repeat('x', 100));

        Livewire::actingAs($this->adminIresam())->test(Fichiers::class)
            ->set('modele', $fichier)
            ->call('deposer', 'modele')
            ->assertSet('erreur', null)
            ->assertSee('Modèle 3D de la biaude (.glb)');

        Storage::disk('local')->assertExists('biaude/biaude.glb');
        $this->assertTrue(app(FichiersBiaude::class)->installe());
        $this->assertDatabaseHas('historique', ['action' => 'biaude.fichier_depose']);
    }

    public function test_un_fichier_qui_n_est_pas_un_modele_est_refuse(): void
    {
        $faux = UploadedFile::fake()->createWithContent('biaude.glb', '<html>pas un modèle</html>');

        Livewire::actingAs($this->adminIresam())->test(Fichiers::class)
            ->set('modele', $faux)
            ->call('deposer', 'modele')
            ->assertSet('erreur', 'Ce n’est pas un modèle .glb (le fichier doit commencer par « glTF »).');

        Storage::disk('local')->assertMissing('biaude/biaude.glb');
    }

    public function test_une_police_doit_etre_une_police_et_une_image_est_reencodee(): void
    {
        $admin = $this->adminIresam();
        $test = Livewire::actingAs($admin)->test(Fichiers::class);

        $test->set('policeBuque', UploadedFile::fake()->createWithContent('bronco.ttf', 'MZ pas une police'))->call('deposer', 'police-buque');
        Storage::disk('local')->assertMissing('biaude/bronco.ttf');

        $test->set('policeFams', UploadedFile::fake()->createWithContent('forte.otf', "OTTO\x00\x01"))->call('deposer', 'police-fams');
        Storage::disk('local')->assertExists('biaude/forte.otf');

        $test->set('zados', UploadedFile::fake()->image('dos.png', 100, 200))->call('deposer', 'zados');
        Storage::disk('local')->assertExists('biaude/zados.webp');
        $this->assertStringStartsWith('RIFF', Storage::disk('local')->get('biaude/zados.webp')); // WebP, pas le PNG d'origine
    }

    public function test_les_images_des_poches_du_bas_et_l_icone_des_fanals_se_deposent_et_arrivent_dans_la_page(): void
    {
        Livewire::actingAs($this->adminIresam())->test(Fichiers::class)
            ->set('pocheBasGauche', UploadedFile::fake()->image('rouge.jpg', 60, 80))->call('deposer', 'poche-bas-gauche')->assertSet('erreur', null)
            ->set('pocheBasDroite', UploadedFile::fake()->image('violette.jpg', 60, 80))->call('deposer', 'poche-bas-droite')->assertSet('erreur', null)
            ->set('iconeFanal', UploadedFile::fake()->image('logo.png', 64, 64))->call('deposer', 'icone-fanal')->assertSet('erreur', null);

        $adresses = app(FichiersBiaude::class)->adresses();
        $this->assertStringContainsString('/poche-bas-gauche?v=', $adresses['poche-bas-gauche']);
        $this->assertStringContainsString('/poche-bas-droite?v=', $adresses['poche-bas-droite']);
        $this->assertStringContainsString('/icone-fanal?v=', $adresses['icone-fanal']);
    }

    public function test_retirer_demande_une_confirmation_et_peut_etre_annule(): void
    {
        Storage::disk('local')->put('biaude/biaude.glb', 'glTF');

        Livewire::actingAs($this->adminIresam())->test(Fichiers::class)
            ->call('retirer', 'modele')
            ->assertSet('aConfirmer', 'modele')
            ->call('annulerLeRetrait')
            ->assertSet('aConfirmer', null);
        Storage::disk('local')->assertExists('biaude/biaude.glb');

        Livewire::actingAs($this->adminIresam())->test(Fichiers::class)
            ->call('retirer', 'modele')->call('retirer', 'modele');
        Storage::disk('local')->assertMissing('biaude/biaude.glb');
    }

    public function test_un_pg_ordinaire_ne_peut_pas_deposer(): void
    {
        Livewire::actingAs(Pg::factory()->create())->test(Fichiers::class)->assertForbidden();
    }
}
