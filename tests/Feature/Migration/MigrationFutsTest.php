<?php

namespace Tests\Feature\Migration;

use App\Domaines\Caisse\Produit;
use App\Domaines\Migration\MigrationFuts;
use App\Domaines\Migration\RapportMigration;
use App\Domaines\Pians\Pians;
use App\Domaines\Stock\ArticleStock;
use App\Domaines\Stock\Stock;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Reprise des fûts de l'ancienne appli du foy's. L'ancienne base est recréée
 * ici avec des données fictives.
 */
class MigrationFutsTest extends TestCase
{
    use RefreshDatabase;

    private Pians $bar;

    protected function setUp(): void
    {
        parent::setUp();

        $schema = Schema::connection(MigrationFuts::CONNEXION);
        foreach (['fut_percussion', 'fut_stock', 'fut_liste'] as $table) {
            $schema->dropIfExists($table);
        }
        $schema->create('fut_liste', function (Blueprint $t) {
            $t->integer('id_fut');
            $t->string('designation');
            $t->boolean('actif')->default(true);
            $t->string('couleur')->nullable();
        });
        $schema->create('fut_stock', function (Blueprint $t) {
            $t->integer('id', true);
            $t->dateTime('jour');
            $t->integer('id_fut');
            $t->integer('quantite');
            $t->string('type', 1);
            $t->string('statut')->nullable();
        });
        $schema->create('fut_percussion', function (Blueprint $t) {
            $t->integer('id', true);
            $t->string('description');
            $t->integer('ou');
            $t->integer('quoi');
            $t->dateTime('quand');
            $t->string('statut')->nullable();
        });

        $ancienne = DB::connection(MigrationFuts::CONNEXION);
        $ancienne->table('fut_liste')->insert([
            ['id_fut' => 1, 'designation' => 'Blonde 30L', 'actif' => 1, 'couleur' => '#C8A000'],
            ['id_fut' => 2, 'designation' => 'Brune', 'actif' => 1, 'couleur' => 'jaune'],
            ['id_fut' => 3, 'designation' => 'Vide', 'actif' => 1, 'couleur' => null],
            ['id_fut' => 4, 'designation' => 'Ambrée 20 l', 'actif' => 0, 'couleur' => null],
            ['id_fut' => 5, 'designation' => 'Négative 30L', 'actif' => 1, 'couleur' => null],
        ]);
        $ancienne->table('fut_stock')->insert([
            // Blonde : inventaire de 10, puis +4 de réception, un ancien inventaire annulé ignoré.
            ['jour' => '2026-01-01 10:00:00', 'id_fut' => 1, 'quantite' => 99, 'type' => 'I', 'statut' => null],
            ['jour' => '2026-02-01 10:00:00', 'id_fut' => 1, 'quantite' => 10, 'type' => 'I', 'statut' => null],
            ['jour' => '2026-02-02 10:00:00', 'id_fut' => 1, 'quantite' => 4, 'type' => 'L', 'statut' => null],
            ['jour' => '2026-02-03 10:00:00', 'id_fut' => 1, 'quantite' => 50, 'type' => 'L', 'statut' => 'Annulée (erreur)'],
            // Brune : aucun inventaire → stock 0.
            ['jour' => '2026-02-02 10:00:00', 'id_fut' => 2, 'quantite' => 3, 'type' => 'L', 'statut' => null],
            // Négative : plus de percussions que de stock.
            ['jour' => '2026-02-01 10:00:00', 'id_fut' => 5, 'quantite' => 1, 'type' => 'I', 'statut' => null],
        ]);
        $ancienne->table('fut_percussion')->insert([
            ['description' => 'Blonde 30L', 'ou' => 1, 'quoi' => 1, 'quand' => '2026-02-05 10:00:00', 'statut' => null],
            ['description' => 'Blonde 30L', 'ou' => 1, 'quoi' => 1, 'quand' => '2026-02-06 10:00:00', 'statut' => null],
            ['description' => 'Blonde 30L', 'ou' => 1, 'quoi' => 1, 'quand' => '2026-02-07 10:00:00', 'statut' => 'Annulée'],
            ['description' => 'Blonde 30L', 'ou' => 1, 'quoi' => 1, 'quand' => '2025-12-07 10:00:00', 'statut' => null],
            ['description' => 'Négative 30L', 'ou' => 1, 'quoi' => 5, 'quand' => '2026-02-05 10:00:00', 'statut' => null],
            ['description' => 'Négative 30L', 'ou' => 1, 'quoi' => 5, 'quand' => '2026-02-06 10:00:00', 'statut' => null],
        ]);

        $this->bar = Pians::factory()->create(['nom' => "Foy's", 'slug' => 'foys-test']);
    }

    private function reprendre(?int $volumeParDefaut = null): RapportMigration
    {
        $rapport = new RapportMigration;
        app(MigrationFuts::class)->reprendre($this->bar, $volumeParDefaut, $rapport, null);

        return $rapport;
    }

    public function test_les_futs_deviennent_des_articles_avec_leur_volume_et_leur_stock(): void
    {
        $rapport = $this->reprendre(volumeParDefaut: 2500);

        $blonde = ArticleStock::where('pians_id', $this->bar->id)->where('nom', 'Blonde 30L')->firstOrFail();
        $this->assertSame(3000, $blonde->fut_volume_cl);
        $this->assertSame(10 + 4 - 2, app(Stock::class)->quantite($blonde), 'Inventaire + mouvements − percussions non annulées depuis l’inventaire');

        $brune = ArticleStock::where('nom', 'Brune')->firstOrFail();
        $this->assertSame(2500, $brune->fut_volume_cl, 'Volume par défaut quand la désignation n’en donne pas');
        $this->assertSame(0, app(Stock::class)->quantite($brune), 'Sans inventaire : stock à 0');

        $ambree = ArticleStock::where('nom', 'Ambrée 20 l')->firstOrFail();
        $this->assertSame(2000, $ambree->fut_volume_cl);
        $this->assertFalse($ambree->actif);

        $this->assertSame(0, app(Stock::class)->quantite(ArticleStock::where('nom', 'Négative 30L')->firstOrFail()));
        $this->assertNull(ArticleStock::where('nom', 'Vide')->first(), 'Le type technique « Vide » n’est pas repris');

        $this->assertSame(4, $rapport->futsCrees);
        $this->assertSame(1, $rapport->futsIgnores);
        $this->assertSame(12, $rapport->futsEnStock);
        $this->assertSame(2, $rapport->futsSansInventaire, 'Brune et Ambrée n’ont aucun inventaire');
        $this->assertSame(1, $rapport->futsStockNegatif);
        $this->assertSame(0, $rapport->futsSansVolume);
    }

    public function test_sans_volume_par_defaut_le_fut_sans_volume_est_signale(): void
    {
        $rapport = $this->reprendre();

        $this->assertNull(ArticleStock::where('nom', 'Brune')->value('fut_volume_cl'));
        $this->assertSame(1, $rapport->futsSansVolume);
    }

    public function test_la_couleur_et_le_lien_passent_sur_la_conso_du_meme_nom(): void
    {
        $blonde = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'blonde 30l', 'couleur' => null]);
        $brune = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Brune', 'couleur' => '#112233']);
        $autreBar = Produit::factory()->create(['nom' => 'Blonde 30L', 'couleur' => null]);

        $rapport = $this->reprendre(volumeParDefaut: 2500);

        $this->assertSame('#c8a000', $blonde->refresh()->couleur);
        $this->assertSame(ArticleStock::where('nom', 'Blonde 30L')->value('id'), $blonde->fut_article_id);

        $this->assertSame('#112233', $brune->refresh()->couleur, 'Une couleur déjà choisie n’est pas écrasée');
        $this->assertNull($autreBar->refresh()->fut_article_id, 'Les consos des autres bars ne bougent pas');

        $this->assertSame(1, $rapport->couleursReprises);
        $this->assertSame(1, $rapport->couleursIgnorees, '« jaune » n’est pas une couleur #rrggbb');
        $this->assertSame(2, $rapport->consosLieesAuxFuts);
    }

    public function test_un_fut_deja_present_n_est_pas_repris_deux_fois(): void
    {
        $this->reprendre(volumeParDefaut: 2500);
        $rapport = $this->reprendre(volumeParDefaut: 2500);

        $this->assertSame(0, $rapport->futsCrees);
        $this->assertSame(4, ArticleStock::where('pians_id', $this->bar->id)->count());
    }
}
