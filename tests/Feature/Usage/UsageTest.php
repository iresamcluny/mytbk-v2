<?php

namespace Tests\Feature\Usage;

use App\Domaines\Accueil\PersonnalisationAccueil;
use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Rgpd\PurgeDonnees;
use App\Domaines\Usage\Usage;
use App\Livewire\Usage\EcranUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** Mesure d'usage anonyme : pages, clics, choix ; jamais de personne. */
class UsageTest extends TestCase
{
    use RefreshDatabase;

    private function total(string $type, string $cle): int
    {
        return (int) DB::table('usage_compteurs')->where(['type' => $type, 'cle' => $cle])->sum('total');
    }

    public function test_une_page_ouverte_est_comptee_sans_personne(): void
    {
        $pg = Pg::factory()->create();

        $this->actingAs($pg)->get(route('annuaire'))->assertOk();
        $this->actingAs($pg)->get(route('annuaire'))->assertOk();

        $this->assertSame(2, $this->total('page', 'annuaire'));
        // La table n'a aucune colonne qui parle d'une personne.
        $this->assertSame(['id', 'jour', 'type', 'cle', 'total'], Schema::getColumnListing('usage_compteurs'));
    }

    public function test_un_visiteur_non_connecte_et_un_prechargement_ne_comptent_pas(): void
    {
        $this->get(route('login'));
        $this->actingAs(Pg::factory()->create())->withHeader('Purpose', 'prefetch')->get(route('annuaire'));

        $this->assertSame(0, DB::table('usage_compteurs')->count());
    }

    public function test_reglage_a_zero_ne_compte_plus(): void
    {
        Reglages::definir('usage.actif', 0, null);

        $this->actingAs(Pg::factory()->create())->get(route('annuaire'));

        $this->assertSame(0, DB::table('usage_compteurs')->count());
    }

    public function test_un_clic_est_compte_et_une_cle_louche_est_refusee(): void
    {
        $pg = Pg::factory()->create();

        $this->actingAs($pg)->post(route('usage.clic'), ['cles' => ['raccourci:envoyer', 'menu:/service/stock']])->assertNoContent();
        $this->actingAs($pg)->post(route('usage.clic'), ['cles' => ['<script>', 'Nom Prénom', str_repeat('a', 200)]])->assertNoContent();

        $this->assertSame(1, $this->total('clic', 'raccourci:envoyer'));
        $this->assertSame(1, $this->total('clic', 'menu:/service/stock'));
        $this->assertSame(2, DB::table('usage_compteurs')->count());
    }

    public function test_un_clic_demande_une_connexion(): void
    {
        $this->post(route('usage.clic'), ['cles' => ['raccourci:envoyer']])->assertRedirect();

        $this->assertSame(0, DB::table('usage_compteurs')->count());
    }

    public function test_le_nombre_de_cles_de_clic_par_jour_est_plafonne(): void
    {
        $usage = app(Usage::class);
        for ($i = 0; $i < 305; $i++) {
            $usage->compter(Usage::CLIC, 'cle'.$i);
        }
        $usage->compter(Usage::CLIC, 'cle0'); // une clé déjà vue continue d'être comptée

        $this->assertSame(300, DB::table('usage_compteurs')->where('type', 'clic')->count());
        $this->assertSame(2, $this->total('clic', 'cle0'));
    }

    public function test_les_choix_de_mon_accueil_sont_comptes_une_seule_fois(): void
    {
        $pg = Pg::factory()->create();
        $accueil = app(PersonnalisationAccueil::class);

        $accueil->enregistrer($pg, ['annuaire'], ['salut']);
        $accueil->enregistrer($pg->fresh(), ['annuaire'], ['salut']); // rien de nouveau

        $this->assertSame(1, $this->total('choix', 'raccourci-ajoute:annuaire'));
        $this->assertSame(1, $this->total('choix', 'bloc-cache:salut'));
    }

    public function test_classement_par_semaine_et_pages_a_zero(): void
    {
        $usage = app(Usage::class);
        $usage->compter(Usage::PAGE, 'annuaire');
        $usage->compter(Usage::PAGE, 'annuaire');
        $usage->compter(Usage::PAGE, 'accueil');
        $aujourdhui = Horloge::aujourdhui();

        $classement = $usage->classement(Usage::PAGE, $aujourdhui, $aujourdhui);

        $this->assertSame('annuaire', array_key_first($classement));
        $this->assertSame(0, $classement['envoyer']); // existe, jamais ouverte
        $this->assertSame([3], array_values($usage->parSemaine(Usage::PAGE, $aujourdhui, $aujourdhui)));
    }

    public function test_la_purge_efface_les_vieux_compteurs(): void
    {
        DB::table('usage_compteurs')->insert([
            ['jour' => now()->subDays(500)->format('Y-m-d'), 'type' => 'page', 'cle' => 'vieux', 'total' => 4],
            ['jour' => now()->subDays(10)->format('Y-m-d'), 'type' => 'page', 'cle' => 'recent', 'total' => 4],
        ]);

        $resultat = app(PurgeDonnees::class)->purger();

        $this->assertSame(1, $resultat['usage']);
        $this->assertSame(['recent'], DB::table('usage_compteurs')->pluck('cle')->all());
    }

    public function test_l_ecran_est_reserve_a_l_admin(): void
    {
        $this->actingAs(Pg::factory()->create())->get(route('admin.usage'))->assertForbidden();

        $admin = $this->adminIresam();
        app(Usage::class)->compter(Usage::PAGE, 'annuaire');
        $this->actingAs($admin);
        Livewire::test(EcranUsage::class)->assertOk()->assertSee('annuaire')->set('jours', 7)->assertOk();
    }
}
