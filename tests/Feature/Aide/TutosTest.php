<?php

namespace Tests\Feature\Aide;

use App\Domaines\Aide\Tutos;
use App\Domaines\Annuaire\Pg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Les tutos en PDF : la page Aide, le téléchargement, la bulle « i » des pages. */
class TutosTest extends TestCase
{
    use RefreshDatabase;

    public function test_chaque_tuto_du_catalogue_a_son_pdf_et_sa_famille(): void
    {
        $tutos = app(Tutos::class);

        $this->assertNotEmpty($tutos->tous());
        foreach ($tutos->tous() as $cle => $tuto) {
            $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $cle);
            $this->assertArrayHasKey($tuto['famille'], Tutos::FAMILLES, "Famille inconnue pour le tuto « $cle ».");
            $this->assertNotSame('', trim($tuto['titre']));
            $this->assertNotSame('', trim($tuto['resume']));
            $this->assertFileExists($tutos->chemin($cle), "Le PDF du tuto « $cle » manque : relance docs/tutos/generer.mjs.");
            $this->assertStringStartsWith('%PDF', (string) file_get_contents($tutos->chemin($cle), length: 4));
        }
    }

    public function test_chaque_parcours_ecrit_est_au_catalogue(): void
    {
        $catalogue = app(Tutos::class)->tous()->keys()->all();

        foreach (File::files(base_path('docs/tutos/parcours')) as $fichier) {
            $this->assertContains($fichier->getBasename('.mjs'), $catalogue, 'Parcours sans PDF : relance docs/tutos/generer.mjs.');
        }
    }

    public function test_les_familles_du_gabarit_sont_celles_du_site(): void
    {
        $gabarit = (string) file_get_contents(base_path('docs/tutos/gabarit.mjs'));

        foreach (Tutos::FAMILLES as $cle => $titre) {
            $this->assertStringContainsString("$cle: '$titre'", $gabarit);
        }
    }

    public function test_la_page_aide_liste_les_tutos_par_famille(): void
    {
        $reponse = $this->actingAs(Pg::factory()->create())->get('/aide')->assertOk();

        foreach (app(Tutos::class)->parFamille() as $famille => $tutos) {
            $reponse->assertSee('data-test="famille-'.$famille.'"', false);
            $reponse->assertSee(route('aide.tuto', $tutos->first()['cle']), false);
        }
        $reponse->assertSee('data-test="menu-aide"', false);
    }

    public function test_un_pg_connecte_telecharge_un_tuto(): void
    {
        $cle = app(Tutos::class)->tous()->keys()->first();

        $this->actingAs(Pg::factory()->create())->get("/aide/tutos/$cle.pdf")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload("mytbk-$cle.pdf");
    }

    public function test_sans_connexion_pas_de_tuto(): void
    {
        $cle = app(Tutos::class)->tous()->keys()->first();

        $this->get("/aide/tutos/$cle.pdf")->assertRedirect('/login');
    }

    public function test_un_tuto_inconnu_ou_un_chemin_bricole_est_introuvable(): void
    {
        $pg = Pg::factory()->create();

        $this->actingAs($pg)->get('/aide/tutos/nexiste-pas.pdf')->assertNotFound();
        $this->actingAs($pg)->get('/aide/tutos/catalogue.pdf')->assertNotFound();
        $this->actingAs($pg)->get('/aide/tutos/..%2F..%2F.env.pdf')->assertNotFound();
    }

    public function test_la_bulle_i_propose_le_tuto(): void
    {
        $tuto = app(Tutos::class)->tous()->first();

        $html = $this->blade('<x-info tuto="'.$tuto['cle'].'" />');
        $html->assertSee($tuto['resume']);
        $html->assertSee(route('aide.tuto', $tuto['cle']), false);
        $html->assertSee('data-test="info-tuto"', false);

        // Avec un texte, la bulle garde l'explication et ajoute le lien.
        $this->blade('<x-info tuto="'.$tuto['cle'].'">Mon explication.</x-info>')
            ->assertSee('Mon explication.')
            ->assertSee('data-test="info-tuto"', false);

        // Sans tuto, rien ne change.
        $this->blade('<x-info>Mon explication.</x-info>')->assertDontSee('data-test="info-tuto"', false);
    }

    public function test_la_bulle_i_s_affiche_devant_toute_la_page(): void
    {
        // `popover` : le navigateur la pose au-dessus du texte, des barres de recherche et des fenêtres.
        $this->blade('<x-info>Mon explication.</x-info>')
            ->assertSee('popover="manual"', false)
            ->assertSee('bulle-info', false);
        $this->assertStringContainsString('.bulle-info:popover-open', File::get(resource_path('css/app.css')));
    }

    public function test_les_vues_ne_citent_que_des_tutos_du_catalogue(): void
    {
        $catalogue = app(Tutos::class)->tous()->keys()->all();
        $cites = 0;

        foreach (File::allFiles(resource_path('views')) as $vue) {
            // Écrit sur la bulle (tuto="cle") ou passé au titre commun de Mon compte ('tuto' => 'cle').
            preg_match_all('/<x-info[^>]*\stuto="([^"]*)"|\'tuto\' => \'([^\']*)\'/', $vue->getContents(), $trouves);
            foreach (array_filter(array_merge($trouves[1], $trouves[2])) as $cle) {
                $cites++;
                $this->assertContains($cle, $catalogue, "{$vue->getRelativePathname()} cite le tuto « $cle », absent du catalogue.");
            }
        }

        $this->assertGreaterThan(0, $cites, 'Aucune page ne propose de tuto dans sa bulle « i ».');
    }
}
