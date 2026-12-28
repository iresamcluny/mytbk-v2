<?php

namespace Tests\Feature\Aide;

use App\Domaines\Aide\Tutos;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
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
            $this->assertStringNotContainsString('**', $tuto['resume'], 'Le résumé s’affiche tel quel sur la page Aide : pas de gras.');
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

    public function test_la_page_aide_ne_liste_que_les_tutos_des_roles_du_pg(): void
    {
        // Un simple PG : seulement la famille « Pour tous les PG ».
        $reponse = $this->actingAs(Pg::factory()->create())->get('/aide')->assertOk();
        $reponse->assertSee('data-test="famille-pg"', false)
            ->assertSee('data-test="tuto-premiers-pas"', false)
            ->assertSee('data-test="menu-aide"', false)
            ->assertDontSee('data-test="famille-bar"', false)
            ->assertDontSee('data-test="famille-tresorerie"', false)
            ->assertDontSee('data-test="famille-gestion"', false)
            ->assertDontSee('data-test="tuto-servir-au-bar"', false);

        // Un serveur : les tutos du service, pas ceux du stock ni de la trésorerie.
        $serveur = Pg::factory()->create();
        $this->donnerRole($serveur, [Permission::Buquer], Pians::factory()->create());
        $this->actingAs($serveur)->get('/aide')->assertOk()
            ->assertSee('data-test="tuto-servir-au-bar"', false)
            ->assertDontSee('data-test="tuto-rentrer-du-stock"', false)
            ->assertDontSee('data-test="tuto-gerer-mon-equipe"', false)
            ->assertDontSee('data-test="famille-tresorerie"', false);

        // Un admin iresam voit tout.
        $reponse = $this->actingAs($this->adminIresam())->get('/aide')->assertOk();
        foreach (array_keys(Tutos::FAMILLES) as $famille) {
            $reponse->assertSee('data-test="famille-'.$famille.'"', false);
        }
        $this->assertCount(app(Tutos::class)->tous()->count(), app(Tutos::class)->pour($this->adminIresam()));
    }

    public function test_le_chef_d_un_role_voit_les_tutos_de_son_equipe(): void
    {
        $tutos = app(Tutos::class);
        $membre = Pg::factory()->create();
        $role = $this->donnerRole($membre, [Permission::Buquer], Pians::factory()->create());
        $this->assertFalse($tutos->visiblePar($membre, 'gerer-mon-equipe'));

        $role->niveaux()->update(['est_chef' => true]);
        $this->assertTrue(app(Tutos::class)->visiblePar($membre->fresh(), 'gerer-mon-equipe'));
    }

    public function test_chaque_tuto_reserve_cite_des_droits_qui_existent(): void
    {
        $connus = [...array_map(fn (Permission $p) => $p->value, Permission::cases()), Tutos::CHEF];

        foreach (app(Tutos::class)->tous() as $cle => $tuto) {
            $this->assertArrayHasKey('droits', $tuto, "$cle : clé « droits » absente du catalogue (relance generer.mjs).");
            $this->assertSame([], array_diff($tuto['droits'], $connus), "$cle cite un droit inconnu.");
            // Hors de la famille « Pour tous les PG », un tuto dit toujours pour qui il est.
            $this->assertSame($tuto['famille'] === 'pg', $tuto['droits'] === [], "$cle : les droits ne vont pas avec la famille.");
        }
    }

    public function test_on_ne_telecharge_pas_le_tuto_d_un_role_qu_on_n_a_pas(): void
    {
        $pg = Pg::factory()->create();
        $this->actingAs($pg)->get('/aide/tutos/servir-au-bar.pdf')->assertNotFound();

        $this->donnerRole($pg, [Permission::Buquer], Pians::factory()->create());
        $this->actingAs($pg->fresh())->get('/aide/tutos/servir-au-bar.pdf')->assertOk();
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
        $this->actingAs(Pg::factory()->create());

        $html = $this->blade('<x-info tuto="'.$tuto['cle'].'" />');
        $html->assertSee($tuto['resume']);
        $html->assertSee(route('aide.tuto', $tuto['cle']), false);
        $html->assertSee('data-test="info-tuto"', false);

        // Avec un texte, la bulle garde l'explication et ajoute le lien.
        $this->blade('<x-info tuto="'.$tuto['cle'].'">Mon explication.</x-info>')
            ->assertSee('Mon explication.')
            ->assertSee('data-test="info-tuto"', false);

        // Le tuto d'un rôle qu'on n'a pas n'est pas proposé ; l'explication reste.
        $this->blade('<x-info tuto="servir-au-bar">Mon explication.</x-info>')
            ->assertSee('Mon explication.')
            ->assertDontSee('data-test="info-tuto"', false);
        $this->assertSame('', trim((string) $this->blade('<x-info tuto="servir-au-bar" />')));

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
