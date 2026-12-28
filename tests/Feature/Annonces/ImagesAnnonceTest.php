<?php

namespace Tests\Feature\Annonces;

use App\Domaines\Annonces\Annonce;
use App\Domaines\Annonces\AnnonceImage;
use App\Domaines\Annonces\AnnonceRefusee;
use App\Domaines\Annonces\Annonces;
use App\Domaines\Annonces\ImagesAnnonce;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Permission;
use App\Domaines\Reglages\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** La sécurité des images : on ne garde jamais un fichier envoyé tel quel. */
class ImagesAnnonceTest extends TestCase
{
    use RefreshDatabase;

    private Pg $bureau;

    private Annonces $annonces;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->bureau = Pg::factory()->create();
        $this->donnerRole($this->bureau, [Permission::PublierAnnonce]);
        $this->annonces = app(Annonces::class);
    }

    private function donnees(): array
    {
        return ['titre' => 'Avec images', 'texte' => null, 'importante' => false, 'debut_le' => null, 'fin_le' => null];
    }

    private function enregistrerAvec(UploadedFile ...$fichiers): Annonce
    {
        return $this->annonces->enregistrer($this->bureau, null, $this->donnees(), array_map(fn ($f) => ['fichier' => $f, 'alt' => null], $fichiers));
    }

    public function test_une_photo_est_recompressee_en_webp_et_gardee_hors_du_public(): void
    {
        $annonce = $this->enregistrerAvec(UploadedFile::fake()->image('photo.jpg', 800, 600));

        $image = $annonce->images()->first();
        $this->assertSame('image/webp', $image->mime);
        $this->assertSame(800, $image->largeur);
        $this->assertSame(600, $image->hauteur);
        $this->assertStringStartsWith('annonces/', $image->fichier);
        $this->assertStringEndsWith('.webp', $image->fichier);
        $this->assertStringNotContainsString('photo', $image->fichier, 'Le nom donné par l’envoyeur n’est jamais gardé.');
        Storage::disk('local')->assertExists($image->fichier);
        Storage::disk('public')->assertMissing($image->fichier);

        // Le contenu est bien une image WebP, pas le fichier d'origine.
        $this->assertSame('image/webp', (new \finfo(FILEINFO_MIME_TYPE))->buffer(Storage::disk('local')->get($image->fichier)));
    }

    public function test_un_png_est_accepte(): void
    {
        $annonce = $this->enregistrerAvec(UploadedFile::fake()->image('logo.png', 300, 300));

        $this->assertSame(1, $annonce->images()->count());
    }

    public function test_une_grande_image_est_reduite_a_la_largeur_reglee(): void
    {
        Reglages::definir('annonces.largeur_max_px', 800, $this->bureau->id);

        $annonce = $this->enregistrerAvec(UploadedFile::fake()->image('large.jpg', 2000, 1000));

        $image = $annonce->images()->first();
        $this->assertSame(800, $image->largeur);
        $this->assertSame(400, $image->hauteur);
    }

    public function test_un_svg_avec_du_script_est_refuse(): void
    {
        $svg = UploadedFile::fake()->createWithContent('piege.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(document.cookie)</script></svg>');

        try {
            $this->enregistrerAvec($svg);
            $this->fail('Un SVG a été accepté.');
        } catch (AnnonceRefusee) {
            $this->assertSame(0, AnnonceImage::count());
            $this->assertSame([], Storage::disk('local')->allFiles());
        }
    }

    public function test_un_fichier_qui_ne_fait_que_porter_un_nom_d_image_est_refuse(): void
    {
        $faux = UploadedFile::fake()->createWithContent('photo.jpg', '<?php echo shell_exec($_GET["c"]);');

        $this->expectException(AnnonceRefusee::class);
        $this->enregistrerAvec($faux);
    }

    public function test_un_gif_et_un_pdf_sont_refuses(): void
    {
        foreach ([UploadedFile::fake()->image('anime.gif', 50, 50), UploadedFile::fake()->create('affiche.pdf', 10, 'application/pdf')] as $fichier) {
            try {
                $this->enregistrerAvec($fichier);
                $this->fail('Un fichier interdit a été accepté.');
            } catch (AnnonceRefusee) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_une_image_trop_lourde_est_refusee(): void
    {
        Reglages::definir('annonces.taille_max_mo', 1, $this->bureau->id);
        $lourde = UploadedFile::fake()->create('grosse.jpg', 2048, 'image/jpeg');

        $this->expectException(AnnonceRefusee::class);
        $this->enregistrerAvec($lourde);
    }

    public function test_le_nombre_d_images_est_limite_et_rien_n_est_garde_en_cas_de_refus(): void
    {
        Reglages::definir('annonces.images_max', 2, $this->bureau->id);

        try {
            $this->enregistrerAvec(...array_map(fn ($i) => UploadedFile::fake()->image("i$i.jpg", 100, 100), [1, 2, 3]));
            $this->fail('Trop d’images acceptées.');
        } catch (AnnonceRefusee) {
            $this->assertSame(0, Annonce::count());
            $this->assertSame(0, AnnonceImage::count());
            $this->assertSame([], Storage::disk('local')->allFiles());
        }
    }

    public function test_une_image_illisible_ne_laisse_aucune_annonce_ni_fichier_a_moitie(): void
    {
        try {
            $this->enregistrerAvec(UploadedFile::fake()->image('bonne.jpg', 100, 100), UploadedFile::fake()->createWithContent('cassee.png', "\x89PNG\r\n\x1a\nnot really"));
            $this->fail('Une image cassée a été acceptée.');
        } catch (AnnonceRefusee) {
            $this->assertSame(0, Annonce::count());
            $this->assertSame([], Storage::disk('local')->allFiles(), 'La première image, déjà écrite, doit être effacée.');
        }
    }

    public function test_retirer_une_image_efface_son_fichier(): void
    {
        $annonce = $this->enregistrerAvec(UploadedFile::fake()->image('a.jpg', 100, 100), UploadedFile::fake()->image('b.jpg', 100, 100));
        [$premiere, $seconde] = $annonce->images()->get()->all();

        $this->annonces->enregistrer($this->bureau, $annonce, $this->donnees(), [], [$premiere->id]);

        $this->assertSame([$seconde->id], $annonce->images()->pluck('id')->all());
        Storage::disk('local')->assertMissing($premiere->fichier);
        Storage::disk('local')->assertExists($seconde->fichier);
    }

    public function test_supprimer_l_annonce_efface_ses_images(): void
    {
        $annonce = $this->enregistrerAvec(UploadedFile::fake()->image('a.jpg', 100, 100));
        $fichier = $annonce->images()->first()->fichier;

        $this->annonces->supprimer($annonce, $this->bureau);

        Storage::disk('local')->assertMissing($fichier);
        $this->assertSame(0, AnnonceImage::count());
    }

    public function test_on_change_l_ordre_des_images(): void
    {
        $annonce = $this->enregistrerAvec(UploadedFile::fake()->image('a.jpg', 100, 100), UploadedFile::fake()->image('b.jpg', 100, 100), UploadedFile::fake()->image('c.jpg', 100, 100));
        [$a, $b, $c] = $annonce->images()->pluck('id')->all();

        $this->annonces->deplacerImage($annonce, $this->bureau, $c, -1);
        $this->assertSame([$a, $c, $b], $annonce->images()->pluck('id')->all());

        $this->annonces->deplacerImage($annonce, $this->bureau, $a, -1); // déjà en tête : rien ne bouge
        $this->assertSame([$a, $c, $b], $annonce->images()->pluck('id')->all());
    }

    public function test_la_description_d_une_image_sert_de_texte_alternatif(): void
    {
        $annonce = $this->annonces->enregistrer($this->bureau, null, $this->donnees(), [['fichier' => UploadedFile::fake()->image('a.jpg', 100, 100), 'alt' => '  Affiche de la soirée ']]);
        $image = $annonce->images()->first();
        $this->assertSame('Affiche de la soirée', $image->texteAlternatif());

        $this->annonces->enregistrer($this->bureau, $annonce, $this->donnees() + ['alts' => [$image->id => '']]);
        $this->assertSame('Avec images', $image->fresh()->texteAlternatif(), 'Sans description : le titre de l’annonce.');
    }

    public function test_les_images_sans_description_prennent_le_titre_sans_relire_l_annonce(): void
    {
        $annonce = $this->enregistrerAvec(UploadedFile::fake()->image('a.jpg', 100, 100), UploadedFile::fake()->image('b.jpg', 100, 100));
        $this->annonces->publier($annonce, $this->bureau);
        $images = $this->annonces->enLigne(Pg::factory()->create())->firstOrFail()->images;

        DB::enableQueryLog();
        $textes = $images->map(fn (AnnonceImage $i) => $i->texteAlternatif())->all();

        $this->assertSame(['Avec images', 'Avec images'], $textes);
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_le_service_d_images_donne_un_chemin_seulement_si_le_fichier_existe(): void
    {
        $annonce = $this->enregistrerAvec(UploadedFile::fake()->image('a.jpg', 100, 100));
        $image = $annonce->images()->first();
        $service = app(ImagesAnnonce::class);

        $this->assertNotNull($service->chemin($image));
        Storage::disk('local')->delete($image->fichier);
        $this->assertNull($service->chemin($image));
    }
}
