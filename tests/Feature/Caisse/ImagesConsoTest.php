<?php

namespace Tests\Feature\Caisse;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Caisse\ConsoRefusee;
use App\Domaines\Caisse\EnrolementCaisse;
use App\Domaines\Caisse\GestionConsos;
use App\Domaines\Caisse\Produit;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Livewire\Caisse\GestionConsos as EcranConsos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * L'image d'une tuile (logo d'une bière) : envoyée par qui gère les consos,
 * jamais gardée telle quelle, affichée en caisse.
 */
class ImagesConsoTest extends TestCase
{
    use RefreshDatabase;

    private Pians $bar;

    private Pg $zident;

    private Produit $kro;

    private GestionConsos $gestion;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->bar = Pians::factory()->create(['nom' => 'bb']);
        $this->zident = Pg::factory()->create();
        $this->donnerRole($this->zident, [Permission::Buquer, Permission::GererProduits], $this->bar);
        $this->kro = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Kro', 'prix_centimes' => 250]);
        $this->gestion = app(GestionConsos::class);
    }

    private function enModeService(Pg $pg): void
    {
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);
    }

    public function test_le_logo_est_recompresse_reduit_et_garde_hors_du_public(): void
    {
        Reglages::definir('consos.image_cote_max_px', 128, $this->zident->id);

        $this->gestion->changerImage($this->kro, UploadedFile::fake()->image('logo-kro.png', 800, 400), $this->zident);

        $chemin = $this->kro->fresh()->image;
        $this->assertStringStartsWith('consos/'.$this->bar->id.'/', $chemin);
        $this->assertStringEndsWith('.webp', $chemin);
        $this->assertStringNotContainsString('logo-kro', $chemin, 'Le nom donné par l’envoyeur n’est jamais gardé.');
        Storage::disk('local')->assertExists($chemin);
        Storage::disk('public')->assertMissing($chemin);

        // Le contenu est une image WebP que le site a écrite lui-même, qui tient dans le côté réglé, sans être déformée.
        $contenu = Storage::disk('local')->get($chemin);
        $this->assertSame('image/webp', (new \finfo(FILEINFO_MIME_TYPE))->buffer($contenu));
        $this->assertSame([128, 64], array_slice(getimagesizefromstring($contenu), 0, 2));
        $this->assertTrue(Historique::where('action', 'conso.image')->exists());
    }

    public function test_remplacer_ou_retirer_l_image_efface_l_ancien_fichier(): void
    {
        $this->gestion->changerImage($this->kro, UploadedFile::fake()->image('a.jpg', 100, 100), $this->zident);
        $premiere = $this->kro->fresh()->image;

        $this->gestion->changerImage($this->kro, UploadedFile::fake()->image('b.jpg', 100, 100), $this->zident);
        $seconde = $this->kro->fresh()->image;
        $this->assertNotSame($premiere, $seconde);
        Storage::disk('local')->assertMissing($premiere);
        Storage::disk('local')->assertExists($seconde);

        $this->gestion->changerImage($this->kro, null, $this->zident);
        $this->assertNull($this->kro->fresh()->image);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertTrue(Historique::where('action', 'conso.image_retiree')->exists());
    }

    public function test_un_svg_un_faux_jpeg_et_un_gif_sont_refuses(): void
    {
        $interdits = [
            UploadedFile::fake()->createWithContent('piege.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(document.cookie)</script></svg>'),
            UploadedFile::fake()->createWithContent('photo.jpg', '<?php echo shell_exec($_GET["c"]);'),
            UploadedFile::fake()->image('anime.gif', 50, 50),
        ];

        foreach ($interdits as $fichier) {
            try {
                $this->gestion->changerImage($this->kro, $fichier, $this->zident);
                $this->fail('Un fichier interdit a été accepté : '.$fichier->getClientOriginalName());
            } catch (ConsoRefusee) {
                $this->assertNull($this->kro->fresh()->image);
            }
        }

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_une_image_trop_lourde_est_refusee(): void
    {
        Reglages::definir('consos.image_taille_max_mo', 1, $this->zident->id);

        $this->expectException(ConsoRefusee::class);
        $this->gestion->changerImage($this->kro, UploadedFile::fake()->create('grosse.jpg', 2048, 'image/jpeg'), $this->zident);
    }

    public function test_l_image_est_servie_a_un_pg_connecte_et_au_pc_du_bar_mais_pas_a_un_inconnu(): void
    {
        $this->gestion->changerImage($this->kro, UploadedFile::fake()->image('a.jpg', 100, 100), $this->zident);
        $adresse = $this->kro->fresh()->adresseImage();
        $this->assertStringContainsString('/consos/'.$this->kro->id.'/image?v=', $adresse);

        // Sans connexion ni PC enregistré : rien.
        $this->get($adresse)->assertNotFound();

        // Le PC du bar (mode kiosque, sans compte PG).
        $caisse = $this->bar->caisses()->create(['nom' => 'Caisse bb 1']);
        $enrolement = app(EnrolementCaisse::class);
        $jeton = $enrolement->enregistrerLePc($enrolement->genererCode($this->adminIresam(), $caisse));
        $this->withCookie(EnrolementCaisse::COOKIE, $jeton)->get($adresse)->assertOk();

        // Un PG connecté.
        $this->actingAs(Pg::factory()->create())->get($adresse)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_une_conso_sans_image_n_a_pas_d_adresse_et_la_route_repond_404(): void
    {
        $this->assertNull($this->kro->adresseImage());
        $this->actingAs($this->zident)->get('/consos/'.$this->kro->id.'/image')->assertNotFound();
    }

    public function test_l_ecran_des_consos_met_l_image_a_l_enregistrement_puis_la_retire(): void
    {
        $this->enModeService($this->zident);

        Livewire::test(EcranConsos::class)
            ->call('editer', $this->kro->id)
            ->set('nouvelleImage', UploadedFile::fake()->image('logo.png', 300, 300))
            ->assertHasNoErrors()
            ->assertSeeHtml('data-test="image-choisie"')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $chemin = $this->kro->fresh()->image;
        $this->assertNotNull($chemin);
        Storage::disk('local')->assertExists($chemin);

        // La liste et la caisse montrent l'image sur la tuile.
        Livewire::test(EcranConsos::class)->assertSeeHtml('data-test="apercu-image"');
        $this->get('/service/caisse')->assertOk()->assertSee('data-test="image-tuile"', false);

        // Retirer se fait en deux temps : le bouton, puis « Enregistrer ».
        Livewire::test(EcranConsos::class)
            ->call('editer', $this->kro->id)
            ->call('basculerRetraitImage')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertNull($this->kro->fresh()->image);
        Storage::disk('local')->assertMissing($chemin);
    }

    public function test_l_ecran_refuse_un_fichier_qui_n_est_pas_une_image(): void
    {
        $this->enModeService($this->zident);

        Livewire::test(EcranConsos::class)
            ->call('editer', $this->kro->id)
            ->set('nouvelleImage', UploadedFile::fake()->createWithContent('piege.svg', '<svg><script>1</script></svg>'))
            ->assertSet('nouvelleImage', null)
            ->assertHasErrors('image')
            ->call('enregistrer');

        $this->assertNull($this->kro->fresh()->image);
    }

    public function test_une_image_choisie_puis_oubliee_n_est_pas_gardee(): void
    {
        $this->enModeService($this->zident);

        Livewire::test(EcranConsos::class)
            ->call('editer', $this->kro->id)
            ->set('nouvelleImage', UploadedFile::fake()->image('logo.png', 300, 300))
            ->call('oublierNouvelleImage')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertNull($this->kro->fresh()->image);
    }
}
