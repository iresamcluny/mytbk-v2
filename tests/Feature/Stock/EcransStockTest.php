<?php

namespace Tests\Feature\Stock;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Caisse\Produit;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Justificatifs\Justificatifs;
use App\Domaines\Pians\Pians;
use App\Domaines\Stock\ArticleStock;
use App\Domaines\Stock\Futs;
use App\Domaines\Stock\MouvementStock;
use App\Domaines\Stock\Saisie;
use App\Domaines\Stock\Stock;
use App\Domaines\Stock\TypeMouvementStock;
use App\Livewire\Stock\EtatStock;
use App\Livewire\Stock\InventaireStock;
use App\Livewire\Stock\Reception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Les écrans du stock : réception par scan (code connu, code inconnu),
 * annulation d'un bon, inventaire.
 */
class EcransStockTest extends TestCase
{
    use RefreshDatabase;

    private Pians $bar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bar = Pians::factory()->create();
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::GererStock], $this->bar);
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);
    }

    public function test_le_champ_de_scan_propose_la_camera_et_explique_un_refus(): void
    {
        Livewire::test(Reception::class)
            ->assertSee('scanCamera', false)
            ->assertSee('Caméra')
            ->assertSeeHtml('x-text="message"');
    }

    /** Entre minuit et 1 h (2 h l'été), le serveur en UTC est encore à la veille. */
    public function test_une_livraison_rangee_apres_minuit_porte_la_date_du_jour(): void
    {
        $this->travelTo('2026-12-14 23:30:00');

        Livewire::test(Reception::class)->assertSet('recuLe', '2026-12-15');
    }

    public function test_reception_par_scan_puis_annulation_du_bon(): void
    {
        $article = ArticleStock::factory()->create(['pians_id' => $this->bar->id]);
        $article->conditionnements()->first()->update(['ean' => '2000000000017']);

        $ecran = Livewire::test(Reception::class)
            ->call('scanner', '2000000000017')
            ->call('scanner', '2000000000017')
            ->assertSet('lignes.0.nombre', 2)
            ->set('lignes.0.prix', '1,80')
            ->set('ticketPerdu', true)
            ->set('motifPerdu', 'Livraison sans ticket')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $stock = app(Stock::class);
        $this->assertSame(2, $stock->quantite($article));
        $this->assertSame(90, $stock->prixAchatMoyen($article));

        $ecran->call('annulerBon', $ecran->get('dernierBon'));
        $this->assertSame(0, $stock->quantite($article));
    }

    public function test_un_code_inconnu_cree_l_article(): void
    {
        Livewire::test(Reception::class)
            ->call('scanner', '2000000000099')
            ->assertSet('codeInconnu', '2000000000099')
            ->set('nomNouveau', 'Cidre 33 cl')->set('conditionnementNouveau', 'Pack de 6')->set('unitesNouveau', '6')
            ->call('creerDepuisCode')
            ->assertHasNoErrors()
            ->call('enregistrer');

        $article = ArticleStock::where('nom', 'Cidre 33 cl')->firstOrFail();
        $this->assertSame(6, app(Stock::class)->quantite($article));
    }

    public function test_inventaire_au_scan(): void
    {
        $article = ArticleStock::factory()->create(['pians_id' => $this->bar->id]);
        $article->conditionnements()->first()->update(['ean' => '2000000000031']);

        Livewire::test(InventaireStock::class)
            ->call('scanner', '2000000000031')
            ->call('scanner', '2000000000031')
            ->assertSet('comptes.'.$article->id, '2')
            ->call('valider')
            ->assertSee('Inventaire enregistré');

        $this->assertSame(2, app(Stock::class)->quantite($article));
    }

    public function test_percussion_depuis_l_ecran_du_stock(): void
    {
        $fut = ArticleStock::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Fût de blonde']);
        $fut->conditionnements()->first()->update(['ean' => '2000000000048']);
        app(Stock::class)->recevoir($this->bar, auth()->user(), [['conditionnement_id' => $fut->conditionnements()->first()->id, 'nombre' => 2]]);

        Livewire::test(EtatStock::class)
            ->call('ouvrirPercussion', $fut->id)
            ->set('tireuse', 'Tireuse 2')
            ->call('percuter')
            ->assertHasNoErrors();

        $this->assertSame(1, app(Stock::class)->quantite($fut));
    }

    public function test_fut_declare_vide_depuis_l_ecran_du_stock(): void
    {
        $stock = app(Stock::class);
        $fut = $stock->enregistrerArticle($this->bar, auth()->user(), ['nom' => 'Fût de blanche', 'unite' => 'fût', 'fut_volume_cl' => 3000]);
        $stock->recevoir($this->bar, auth()->user(), [['conditionnement_id' => $fut->conditionnements()->first()->id, 'nombre' => 2]]);
        $stock->percuter($fut, auth()->user());

        Livewire::test(EtatStock::class)
            ->assertSee('fût en perce')
            ->call('ouvrirFutVide', $fut->id)
            ->call('viderFut', true)
            ->assertHasNoErrors()
            ->assertSee('le suivant est percuté');

        $this->assertSame(0, $stock->quantite($fut));
        $this->assertSame(3000, app(Futs::class)->etat($this->bar)->first()['restantCl']);
    }

    public function test_un_mouvement_annule_perd_son_bouton_annuler(): void
    {
        $article = ArticleStock::factory()->create(['pians_id' => $this->bar->id]);
        app(Stock::class)->recevoir($this->bar, auth()->user(), [['conditionnement_id' => $article->conditionnements()->first()->id, 'nombre' => 2]]);
        $mouvement = MouvementStock::where('article_id', $article->id)->sole();

        Livewire::test(EtatStock::class)
            ->assertSeeHtml("annulerMouvement({$mouvement->id})")
            ->call('annulerMouvement', $mouvement->id)
            ->assertDontSeeHtml("annulerMouvement({$mouvement->id})");
    }

    private function article(string $nom = 'Triple', ?string $ean = '2000000000017'): ArticleStock
    {
        $article = ArticleStock::factory()->create(['pians_id' => $this->bar->id, 'nom' => $nom]);
        $article->conditionnements()->first()->update(['ean' => $ean]);

        return $article;
    }

    private function vendre(ArticleStock $article, int $combien): void
    {
        MouvementStock::create(['pians_id' => $this->bar->id, 'article_id' => $article->id, 'type' => TypeMouvementStock::Vente, 'quantite' => -$combien, 'saisie' => Saisie::Auto, 'entite' => 'asso', 'buquage_id' => random_int(1, 1_000_000)]);
    }

    public function test_une_vente_pendant_le_comptage_ne_fait_pas_d_ecart(): void
    {
        $article = $this->article();
        $stock = app(Stock::class);
        $stock->recevoir($this->bar, auth()->user(), [['conditionnement_id' => $article->conditionnements()->first()->id, 'nombre' => 10]]);

        // Compté juste (10), puis 3 ventes avant de valider : aucun écart, il en reste 7.
        $ecran = Livewire::test(InventaireStock::class)->set("comptes.{$article->id}", '10');
        $this->vendre($article, 3);
        $ecran->call('valider')->assertHasNoErrors()->assertSee('Aucun écart');
        $this->assertSame(7, $stock->quantite($article));
    }

    public function test_deux_personnes_qui_comptent_le_meme_article_ne_corrigent_qu_une_fois(): void
    {
        $article = $this->article();
        $stock = app(Stock::class);
        $stock->recevoir($this->bar, auth()->user(), [['conditionnement_id' => $article->conditionnements()->first()->id, 'nombre' => 10]]);

        $un = Livewire::test(InventaireStock::class)->set("comptes.{$article->id}", '8');
        $deux = Livewire::test(InventaireStock::class)->set("comptes.{$article->id}", '8');
        $un->call('valider');
        $deux->call('valider');
        $this->assertSame(8, $stock->quantite($article));
    }

    public function test_un_article_plus_suivi_revient_quand_on_le_recoit(): void
    {
        $article = $this->article('Triple karmeliet');
        $article->update(['actif' => false]);

        // À l'inventaire, il n'est pas dans la liste : on le dit au lieu de compter dans le vide.
        Livewire::test(InventaireStock::class)->call('scanner', '2000000000017')->assertHasErrors('scan')->assertSet('comptes', []);

        // À la réception, la ligne porte son nom, et l'article est de nouveau suivi.
        Livewire::test(Reception::class)->call('scanner', '2000000000017')->assertSee('Triple karmeliet')->call('enregistrer')->assertHasNoErrors();
        $this->assertTrue($article->refresh()->actif);
    }

    public function test_une_fiche_refusee_ne_laisse_pas_d_article_en_double(): void
    {
        $this->article();

        Livewire::test(EtatStock::class)->call('editer')
            ->set('nom', 'Blanche')->set('nomConditionnement', 'Caisse de 24')->set('unitesConditionnement', '24')->set('eanConditionnement', '2000000000017')
            ->call('enregistrer')->assertHasErrors('article')
            ->set('eanConditionnement', '2000000000024')
            ->call('enregistrer')->assertHasNoErrors();
        $this->assertSame(1, ArticleStock::where('nom', 'Blanche')->count());

        Livewire::test(Reception::class)->call('scanner', '2000000000031')
            ->set('nomNouveau', 'Brune')->set('conditionnementNouveau', '')->set('unitesNouveau', '24')
            ->call('creerDepuisCode')->assertHasErrors('inconnu')
            ->set('conditionnementNouveau', 'Caisse')
            ->call('creerDepuisCode')->assertHasNoErrors();
        $this->assertSame(1, ArticleStock::where('nom', 'Brune')->count());
    }

    public function test_une_reception_annulee_se_voit_et_ne_s_annule_plus(): void
    {
        $article = $this->article();
        $bon = app(Stock::class)->recevoir($this->bar, auth()->user(), [['conditionnement_id' => $article->conditionnements()->first()->id, 'nombre' => 10, 'prix_centimes' => 1000]]);

        Livewire::test(Reception::class)->assertSeeHtml('data-test="annuler-bon-'.$bon->id.'"')->assertDontSee('Réception annulée')
            ->call('annulerBon', $bon->id)
            ->assertSee('Réception annulée')->assertDontSeeHtml('data-test="annuler-bon-'.$bon->id.'"');
        // Les harpag's ne voient plus ce bon comme payé.
        $this->assertSame(0, app(Justificatifs::class)->totalAchat($bon));
        $this->assertSame(0, (int) (app(Justificatifs::class)->totauxAchat(collect([$bon->id]))[$bon->id] ?? 0));
    }

    public function test_les_consos_de_la_caisse_s_ajoutent_au_stock_sans_doublon(): void
    {
        $biere = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Triple 33 cl']);
        $cidre = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Cidre']);
        $pinte = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Pinte blonde']);
        $existant = ArticleStock::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Cidre', 'actif' => false]);

        Livewire::test(EtatStock::class)
            ->assertSee('Les ajouter au stock')
            ->call('ouvrirAjoutConsos')
            ->assertSet('aAjouter.'.$biere->id, true)
            ->assertSet('aAjouter.'.$pinte->id, false)
            ->call('ajouterLesConsos')
            ->assertHasNoErrors();

        $this->assertSame('Triple 33 cl', $biere->articles()->sole()->nom);
        $this->assertSame(1, (int) $biere->articles()->sole()->pivot->quantite);
        $this->assertSame($existant->id, $cidre->articles()->sole()->id);
        $this->assertTrue($existant->fresh()->actif);
        $this->assertFalse($pinte->articles()->exists());
        $this->assertSame(2, ArticleStock::where('pians_id', $this->bar->id)->count());
    }

    public function test_une_conso_d_un_autre_bar_ou_sur_un_fut_n_est_pas_ajoutee(): void
    {
        $ailleurs = Produit::factory()->create(['pians_id' => Pians::factory()->create()->id]);
        $fut = ArticleStock::factory()->create(['pians_id' => $this->bar->id, 'fut_volume_cl' => 3000]);
        Produit::factory()->create(['pians_id' => $this->bar->id, 'volume_cl' => 25, 'fut_article_id' => $fut->id]);

        Livewire::test(EtatStock::class)
            ->assertDontSee('Les ajouter au stock')
            ->set('aAjouter', [$ailleurs->id => true])
            ->call('ajouterLesConsos')
            ->assertHasErrors('ajoutConsos');

        $this->assertFalse($ailleurs->articles()->exists());
    }
}
