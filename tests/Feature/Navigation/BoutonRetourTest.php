<?php

namespace Tests\Feature\Navigation;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Role;
use App\Domaines\Navigation\PageParente;
use App\Domaines\Sondages\Sondage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use Illuminate\Support\Facades\Session;
use Livewire\Component;
use Tests\TestCase;

/**
 * Le « Retour » mène à la page parente (jamais à l'historique du navigateur),
 * avec le nom de cette page.
 */
class BoutonRetourTest extends TestCase
{
    use RefreshDatabase;

    /** La page parente d'une adresse, comme si on y était. */
    private function parenteDe(string $adresse): ?array
    {
        $requete = Request::create($adresse, 'GET');
        $route = Routes::getRoutes()->match($requete);
        $requete->setRouteResolver(fn () => $route);

        return PageParente::pour($requete);
    }

    public function test_pas_de_bouton_a_l_accueil(): void
    {
        $this->actingAs(Pg::factory()->create());

        $this->assertNull($this->parenteDe('/accueil'));
        $this->get('/accueil')->assertDontSee('data-test="bouton-retour"', false);
    }

    public function test_le_bouton_porte_le_nom_de_la_page_parente_et_ne_lit_pas_l_historique(): void
    {
        $this->actingAs(Pg::factory()->create());

        $this->get('/mon-pin')
            ->assertSee('data-test="bouton-retour"', false)
            ->assertSee('href="'.route('accueil').'"', false)
            ->assertSee('Accueil')
            ->assertDontSee('history.back', false);

        $this->get('/settings/donnees')
            ->assertSee('href="'.route('settings.compte').'"', false)
            ->assertSee('Mon compte');
    }

    public function test_le_composant_n_utilise_plus_l_historique(): void
    {
        $source = file_get_contents(resource_path('views/components/bouton-retour.blade.php'));

        $this->assertStringNotContainsString('history.back', $source);
        $this->assertStringNotContainsString('document.referrer', $source);
    }

    public function test_les_pages_du_mode_service_remontent_aux_outils_ou_a_leur_page_mere(): void
    {
        $outils = ['url' => route('service.tableau'), 'libelle' => 'Outils'];

        $this->assertSame($outils, $this->parenteDe('/service/stock'));
        $this->assertSame($outils, $this->parenteDe('/service/harpags/negatss'));
        $this->assertSame(
            ['url' => route('service.stock'), 'libelle' => 'Stock'],
            $this->parenteDe('/service/stock/reception'),
        );
        $this->assertSame(
            ['url' => route('service.commandes.cuisine'), 'libelle' => 'Cuisine'],
            $this->parenteDe('/service/commandes/bilan'),
        );
        $this->assertSame(
            ['url' => route('accueil'), 'libelle' => 'Accueil'],
            $this->parenteDe('/service'),
        );
    }

    public function test_la_projection_revient_a_sa_plage(): void
    {
        $parente = $this->parenteDe('/service/amphis/plages/42/projection');

        $this->assertSame(route('service.amphis.plage', 42), $parente['url']);
    }

    public function test_les_pages_de_sondage(): void
    {
        $this->assertSame(route('sondages'), $this->parenteDe('/sondages/7')['url']);
        $this->assertSame(route('sondages.gestion'), $this->parenteDe('/sondages/7/gerer')['url']);
        $this->assertSame(route('sondages.gestion'), $this->parenteDe('/sondages/nouveau')['url']);
    }

    public function test_la_gestion_d_un_role_remonte_selon_qui_la_regarde(): void
    {
        $role = Role::create(['slug' => 'foys', 'nom' => 'Foy’s', 'permissions_autorisees' => [], 'gestion_deleguee' => false]);

        $this->actingAs($this->adminIresam());
        $this->assertSame(['url' => route('admin.roles'), 'libelle' => 'Rôles'], $this->parenteDe('/roles/'.$role->id));

        // En mode service on y vient depuis ses outils, sinon depuis le menu.
        $this->actingAs(Pg::factory()->create());
        $this->assertSame(['url' => route('accueil'), 'libelle' => 'Accueil'], $this->parenteDe('/roles/'.$role->id));

        Session::put('mode_service.membre_role_id', 1);
        $this->assertSame(['url' => route('service.tableau'), 'libelle' => 'Outils'], $this->parenteDe('/roles/'.$role->id));
    }

    public function test_une_page_inconnue_de_la_table_remonte_a_l_accueil(): void
    {
        $requete = Request::create('/confidentialite', 'GET');
        $requete->setRouteResolver(fn () => Routes::getRoutes()->match($requete));

        $this->assertSame(['url' => route('accueil'), 'libelle' => 'Accueil'], PageParente::pour($requete));
    }

    public function test_chaque_parente_existe_et_mene_a_l_accueil_sans_boucle(): void
    {
        foreach (PageParente::TABLE as $nom => [$parent]) {
            $this->assertTrue(Routes::has($nom), "La route « $nom » de la table n'existe pas.");

            $vus = [$nom];
            while ($parent !== 'accueil') {
                $this->assertTrue(Routes::has($parent), "La parente « $parent » de « $nom » n'existe pas.");
                $this->assertNotContains($parent, $vus, "La parente de « $nom » tourne en rond.");
                $vus[] = $parent;
                $parent = PageParente::TABLE[$parent][0] ?? 'accueil';
            }
        }
    }

    public function test_aucune_page_de_l_application_n_est_oubliee_dans_la_table(): void
    {
        $oubliees = [];

        foreach (Routes::getRoutes() as $route) {
            /** @var Route $route */
            $nom = $route->getName();
            if (! $nom || ! in_array('GET', $route->methods(), true)) {
                continue;
            }
            // Pages de l'application : écrans Livewire derrière la charte (+ les pages Volt de « settings »).
            $classe = $route->getActionName();
            $estEcran = class_exists($classe) && is_subclass_of($classe, Component::class);
            $estReglage = str_starts_with($nom, 'settings.') && ! str_ends_with($nom, '.export');
            if (! in_array('charte', $route->gatherMiddleware(), true) || ! ($estEcran || $estReglage)) {
                continue;
            }
            if ($nom === 'accueil' || $nom === 'roles.gestion' || isset(PageParente::TABLE[$nom])) {
                continue;
            }
            $oubliees[] = $nom;
        }

        $this->assertSame([], $oubliees, 'Ajoute ces pages à PageParente::TABLE (nom de route => [parente, libellé]).');
    }

    public function test_le_createur_d_un_sondage_qui_n_a_plus_son_role_revient_sur_une_page_ouverte(): void
    {
        $createur = Pg::factory()->create();
        $sondage = Sondage::factory()->publie()->create(['createur_pg_id' => $createur->id]);

        $this->actingAs($createur)->get(route('sondages.gerer', $sondage))->assertOk()
            ->assertDontSee('href="'.route('sondages.gestion').'"', false)
            ->assertSee('aria-label="Retour : Sondages"', false);
    }

    public function test_sur_telephone_le_retour_n_est_que_dans_l_en_tete(): void
    {
        foreach (glob(resource_path('views/ecrans/*/*.blade.php')) as $vue) {
            // Le bouton, ou le bloc posé juste autour de lui, est caché sur téléphone.
            preg_match_all('/(<div class="max-lg:hidden">)?<x-bouton-retour[^>]*>/', file_get_contents($vue), $boutons);
            foreach ($boutons[0] as $bouton) {
                $this->assertStringContainsString('max-lg:hidden', $bouton, basename($vue).' : le bouton Retour serait en double sur téléphone.');
            }
        }
    }
}
