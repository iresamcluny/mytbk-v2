<?php

namespace Tests\Feature\Stock;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Caisse\ConsoRefusee;
use App\Domaines\Caisse\GestionConsos;
use App\Domaines\Caisse\Produit;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Stock\ArticleStock;
use App\Domaines\Stock\Futs;
use App\Domaines\Stock\Stock;
use App\Domaines\Stock\StockRefuse;
use App\Livewire\Caisse\FutsEnPerce;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Les fûts (étape 4) : le lien pinte → fût, le restant en perce, plusieurs
 * fûts en même temps, l'annulation d'un buquage, la bande de la caisse.
 */
class FutsTest extends TestCase
{
    use RefreshDatabase;

    private Pians $bar;

    private Pg $zident;

    private Pg $client;

    private Stock $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bar = Pians::factory()->create(['nom' => "foy's"]);
        $this->zident = Pg::factory()->create();
        $this->donnerRole($this->zident, [Permission::Buquer, Permission::GererStock, Permission::GererProduits], $this->bar);
        $this->stock = app(Stock::class);

        $this->client = Pg::factory()->create();
        $journal = app(Journal::class);
        $journal->ouvrirCompte($this->bar->entite, $this->client->id);
        $journal->enregistrer(new NouvelleEcriture($this->bar->entite, $this->client->id, TypeMouvement::RechargeCb, 40000, Canal::Prestataire));
    }

    private function fut(string $nom, int $litres, int $recus = 2): ArticleStock
    {
        $fut = $this->stock->enregistrerArticle($this->bar, $this->zident, ['nom' => $nom, 'unite' => 'fût', 'fut_volume_cl' => $litres * 100]);
        $this->stock->recevoir($this->bar, $this->zident, [['conditionnement_id' => $fut->conditionnements()->first()->id, 'nombre' => $recus]]);

        return $fut;
    }

    private function pinte(ArticleStock $fut, string $nom, int $volume = 50): Produit
    {
        $produit = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => $nom, 'prix_centimes' => 300, 'volume_cl' => $volume]);
        app(GestionConsos::class)->definirFut($produit, $fut->id, $this->zident);

        return $produit;
    }

    private function vendre(Produit $produit, int $qte): Mouvement
    {
        return app(Buqueur::class)->buquer($this->bar, $this->client, [['id' => $produit->id, 'qte' => $qte]], $this->zident, null, (string) Str::uuid());
    }

    private function ligne(ArticleStock $fut): array
    {
        return app(Futs::class)->etat($this->bar)->firstWhere(fn ($l) => $l['article']->id === $fut->id);
    }

    public function test_sans_percussion_le_fut_est_a_percuter_et_la_reserve_se_voit(): void
    {
        $fut = $this->fut('Blonde 30 L', 30);

        $l = $this->ligne($fut);

        $this->assertSame('aucun', $l['etat']);
        $this->assertSame(2, $l['enReserve']);
        $this->assertNull($l['restantCl']);
    }

    public function test_chaque_vente_retire_son_volume_du_fut_en_perce_et_l_annulation_le_rend(): void
    {
        $fut = $this->fut('Blonde 30 L', 30);
        $pinte = $this->pinte($fut, 'Pinte');
        $this->stock->percuter($fut, $this->zident);

        $this->vendre($pinte, 3);
        $vente = $this->vendre($pinte, 2);

        $l = $this->ligne($fut);
        $this->assertSame(3000 - 250, $l['restantCl']);
        $this->assertSame('ok', $l['etat']);
        $this->assertSame(1, $l['enReserve']);

        app(Buqueur::class)->annuler($vente, $this->zident);
        $this->assertSame(3000 - 150, $this->ligne($fut)['restantCl']);
    }

    public function test_les_ventes_d_avant_la_percussion_ne_comptent_pas(): void
    {
        $fut = $this->fut('Blonde 30 L', 30);
        $pinte = $this->pinte($fut, 'Pinte');
        $this->travel(-5)->minutes();
        $this->vendre($pinte, 4);
        $this->travelBack();

        $this->stock->percuter($fut, $this->zident);

        $this->assertSame(3000, $this->ligne($fut)['restantCl']);
    }

    public function test_plusieurs_futs_en_meme_temps_sont_suivis_separement(): void
    {
        $blonde = $this->fut('Blonde 30 L', 30);
        $ipa = $this->fut('IPA 20 L', 20);
        $pBlonde = $this->pinte($blonde, 'Pinte blonde');
        $pIpa = $this->pinte($ipa, 'Pression IPA', 25);
        $this->stock->percuter($blonde, $this->zident);
        $this->stock->percuter($ipa, $this->zident);

        $this->vendre($pBlonde, 2);
        $this->vendre($pIpa, 4);

        $this->assertSame(2900, $this->ligne($blonde)['restantCl']);
        $this->assertSame(1900, $this->ligne($ipa)['restantCl']);
    }

    public function test_bas_puis_vide_puis_un_deuxieme_fut_percute(): void
    {
        $fut = $this->fut('Blonde 30 L', 30);
        $pinte = $this->pinte($fut, 'Pinte');
        $this->stock->percuter($fut, $this->zident);

        // Réglage par défaut : alerte sous 15 % (450 cl).
        for ($i = 0; $i < 5; $i++) {
            $this->vendre($pinte, 10); // plusieurs buquages : il y a un plafond par buquage
        }
        $this->vendre($pinte, 1);
        $this->assertSame('bas', $this->ligne($fut)['etat']);

        $this->vendre($pinte, 9);
        $this->assertSame('vide', $this->ligne($fut)['etat']);

        // Les temps sont à la seconde : on laisse passer du temps entre les ventes et la percussion.
        $this->travel(1)->minutes();
        $this->stock->percuter($fut, $this->zident);
        $l = $this->ligne($fut);
        $this->assertSame(3000, $l['restantCl']);
        $this->assertSame('ok', $l['etat']);
    }

    public function test_une_percussion_annulee_ne_compte_plus(): void
    {
        $fut = $this->fut('Blonde 30 L', 30);
        $mouvement = $this->stock->percuter($fut, $this->zident);

        $this->stock->annuler($mouvement, $this->zident);

        $this->assertSame('aucun', $this->ligne($fut)['etat']);
    }

    public function test_lier_une_conso_demande_un_vrai_fut_et_un_volume(): void
    {
        $fut = $this->fut('Blonde 30 L', 30);
        $bouteille = $this->stock->enregistrerArticle($this->bar, $this->zident, ['nom' => 'Triple 33 cl']);
        $sansVolume = Produit::factory()->create(['pians_id' => $this->bar->id, 'volume_cl' => null]);
        $gestion = app(GestionConsos::class);

        try {
            $gestion->definirFut($sansVolume, $fut->id, $this->zident);
            $this->fail('Un volume est nécessaire.');
        } catch (ConsoRefusee $e) {
            $this->assertStringContainsString('volume', $e->getMessage());
        }

        $avecVolume = Produit::factory()->create(['pians_id' => $this->bar->id, 'volume_cl' => 25]);
        $this->expectException(ConsoRefusee::class);
        $gestion->definirFut($avecVolume, $bouteille->id, $this->zident);
    }

    public function test_le_volume_d_un_fut_est_borne(): void
    {
        $this->expectException(StockRefuse::class);
        $this->stock->enregistrerArticle($this->bar, $this->zident, ['nom' => 'Cuve', 'fut_volume_cl' => 50000]);
    }

    public function test_la_bande_de_la_caisse_montre_les_futs_discretement(): void
    {
        $fut = $this->fut('Blonde 30 L', 30);
        $pinte = $this->pinte($fut, 'Pinte');
        $this->stock->percuter($fut, $this->zident);
        $this->vendre($pinte, 10);

        Livewire::test(FutsEnPerce::class, ['barId' => $this->bar->id])
            ->assertSee('Blonde 30 L')
            ->assertSee('25,0 L')
            ->assertSeeHtml('data-etat="ok"');
    }

    public function test_la_bande_est_vide_sans_fut(): void
    {
        Livewire::test(FutsEnPerce::class, ['barId' => $this->bar->id])->assertDontSeeHtml('data-test="fut-');
    }

    public function test_declarer_vide_ferme_le_fut_et_peut_percuter_le_suivant(): void
    {
        $fut = $this->fut('Blonde 30 L', 30, 3);
        $pinte = $this->pinte($fut, 'Pinte');
        $this->stock->percuter($fut, $this->zident);
        $this->vendre($pinte, 4);

        $this->stock->viderFut($fut, $this->zident);

        $l = $this->ligne($fut);
        $this->assertSame('aucun', $l['etat']);
        $this->assertSame(2, $l['enReserve']);

        $this->travel(1)->minutes();
        $this->stock->percuter($fut, $this->zident);
        $this->stock->viderFut($fut, $this->zident, true);
        $l = $this->ligne($fut);
        $this->assertSame(3000, $l['restantCl']);
        $this->assertSame(0, $l['enReserve']);
    }

    public function test_declarer_vide_sans_fut_en_perce_est_refuse_et_s_annule(): void
    {
        $fut = $this->fut('Blonde 30 L', 30);

        try {
            $this->stock->viderFut($fut, $this->zident);
            $this->fail('Aucun fût en perce.');
        } catch (StockRefuse $e) {
            $this->assertStringContainsString('en perce', $e->getMessage());
        }

        $this->stock->percuter($fut, $this->zident);
        $vide = $this->stock->viderFut($fut, $this->zident);
        $this->assertSame('aucun', $this->ligne($fut)['etat']);

        $this->stock->annuler($vide, $this->zident);
        $this->assertSame('ok', $this->ligne($fut)['etat']);
    }

    public function test_percuter_le_suivant_sans_reserve_defait_aussi_le_fut_vide(): void
    {
        $fut = $this->fut('Blonde 30 L', 30, 1);
        $this->stock->percuter($fut, $this->zident);

        try {
            $this->stock->viderFut($fut, $this->zident, true);
            $this->fail('Plus de fût en réserve.');
        } catch (StockRefuse) {
        }

        $this->assertSame('ok', $this->ligne($fut)['etat']);
    }

    public function test_les_stats_donnent_les_litres_par_fut_et_l_ecart_d_un_fut_vide_trop_tot(): void
    {
        $fut = $this->fut('Blonde 30 L', 30);
        $pinte = $this->pinte($fut, 'Pinte');
        $this->stock->percuter($fut, $this->zident);

        $this->travel(1)->minutes();
        $this->vendre($pinte, 10); // 5 L
        $this->travel(1)->minutes();
        $this->stock->viderFut($fut, $this->zident);

        $stats = app(Futs::class)->stats($this->bar, now()->startOfDay()->subDay(), now()->endOfDay());

        $this->assertCount(1, $stats);
        $this->assertSame(500, $stats[0]['serviCl']);
        $this->assertSame(1, $stats[0]['percutes']);
        $this->assertSame(1, $stats[0]['vides']);
        $this->assertSame(2500, $stats[0]['ecartCl']);
    }
}
