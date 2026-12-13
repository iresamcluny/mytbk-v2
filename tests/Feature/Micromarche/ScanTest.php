<?php

namespace Tests\Feature\Micromarche;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Caisse\GestionConsos;
use App\Domaines\Caisse\Produit;
use App\Domaines\Micromarche\AchatRefuse;
use App\Domaines\Micromarche\Micromarche;
use App\Domaines\Pians\Pians;
use App\Domaines\Stock\Stock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ce que veut dire un code scanné au micromarché (§ 5 ter).
 */
class ScanTest extends TestCase
{
    use RefreshDatabase;

    private Pians $bar;

    private Produit $barre;

    private Micromarche $micromarche;

    protected function setUp(): void
    {
        parent::setUp();
        $this->micromarche = app(Micromarche::class);
        $this->bar = Pians::factory()->create(['nom' => 'micromarché', 'libre_service' => true, 'a_une_caisse' => false]);
        $this->barre = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Barre']);

        $gestionnaire = Pg::factory()->create();
        $stock = app(Stock::class);
        $article = $stock->enregistrerArticle($this->bar, $gestionnaire, ['nom' => 'Barre céréales']);
        app(GestionConsos::class)->definirComposition($this->barre, [$article->id => 1], $gestionnaire);
        $stock->definirCode($article->conditionnements()->first(), '2000000000017');
        $stock->ajouterConditionnement($article, 'Carton de 20', 20, '2000000000024');
    }

    public function test_un_code_barres_donne_l_article_vendu_a_l_unite(): void
    {
        $this->assertSame($this->barre->id, $this->micromarche->parCode($this->bar, '2000000000017')->id);
        $this->assertSame($this->barre->id, $this->micromarche->parCode($this->bar, ' 2000000000017 ')->id);
    }

    public function test_un_code_interne_donne_l_article(): void
    {
        $libre = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Pomme']);

        $this->assertSame($libre->id, $this->micromarche->parCode($this->bar, Micromarche::codeInterne($libre))->id);
        $this->assertSame($libre->id, $this->micromarche->parCode($this->bar, 'mmk-'.$libre->id)->id);
    }

    public function test_un_code_inconnu_ou_d_un_autre_bar_est_inconnu(): void
    {
        $autre = Produit::factory()->create(['nom' => 'Ailleurs']);

        foreach (['123', 'MMK-'.$autre->id, 'MMK-99999'] as $code) {
            try {
                $this->micromarche->parCode($this->bar, $code);
                $this->fail("Le code $code aurait dû être refusé.");
            } catch (AchatRefuse) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_un_carton_n_est_pas_un_article(): void
    {
        try {
            $this->micromarche->parCode($this->bar, '2000000000024');
            $this->fail('Un carton ne se vend pas.');
        } catch (AchatRefuse $e) {
            $this->assertStringContainsString('carton', $e->getMessage());
        }
    }

    public function test_un_article_masque_n_est_plus_en_vente(): void
    {
        $this->barre->update(['actif' => false]);

        $this->expectException(AchatRefuse::class);
        $this->micromarche->parCode($this->bar, '2000000000017');
    }
}
