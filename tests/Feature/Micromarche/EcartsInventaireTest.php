<?php

namespace Tests\Feature\Micromarche;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\GestionConsos;
use App\Domaines\Caisse\Produit;
use App\Domaines\Micromarche\EcartsInventaire;
use App\Domaines\Micromarche\Micromarche;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Stock\ArticleStock;
use App\Domaines\Stock\Stock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Le suivi des écarts d'inventaire du micromarché (§ 5 ter).
 */
class EcartsInventaireTest extends TestCase
{
    use RefreshDatabase;

    private Pians $bar;

    private Pg $gestionnaire;

    private Pg $pg;

    private Produit $barre;

    private ArticleStock $article;

    private Stock $stock;

    private Micromarche $micromarche;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stock = app(Stock::class);
        $this->micromarche = app(Micromarche::class);
        $this->bar = Pians::factory()->create(['nom' => 'micromarché', 'libre_service' => true, 'a_une_caisse' => false]);
        $this->gestionnaire = Pg::factory()->create();

        $this->article = $this->stock->enregistrerArticle($this->bar, $this->gestionnaire, ['nom' => 'Barre céréales']);
        $this->barre = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Barre', 'prix_centimes' => 100]);
        app(GestionConsos::class)->definirComposition($this->barre, [$this->article->id => 1], $this->gestionnaire);
        $carton = $this->stock->ajouterConditionnement($this->article, 'Carton de 50', 50, '2000000000024');
        // 1 carton de 50 payé 25 € : 0,50 € l'unité.
        $this->stock->recevoir($this->bar, $this->gestionnaire, [['conditionnement_id' => $carton->id, 'nombre' => 1, 'prix_centimes' => 2500]]);

        $this->pg = Pg::factory()->create();
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $this->pg->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $this->pg->id, TypeMouvement::RechargeCb, 5000, Canal::Prestataire));
        Reglages::definir('micromarche.plafond_achat_centimes', 20000, null);
        Reglages::definir('micromarche.plafond_jour_centimes', 50000, null);
    }

    private function vendre(int $nombre): void
    {
        $this->micromarche->acheter($this->pg, [['id' => $this->barre->id, 'qte' => $nombre]], (string) Str::uuid());
    }

    private function releves()
    {
        return app(EcartsInventaire::class)->releves($this->bar);
    }

    public function test_sans_inventaire_rien_a_montrer(): void
    {
        $this->assertTrue($this->releves()->isEmpty());
    }

    public function test_les_manquants_se_comparent_aux_ventes_et_declenchent_l_alerte(): void
    {
        $this->vendre(10);                     // théorique 40
        $this->stock->inventorier($this->bar, $this->gestionnaire, [$this->article->id => 32]); // 8 manquants

        $r = $this->releves()->first();

        $this->assertSame(8, $r['manquants']);
        $this->assertSame(0, $r['surplus']);
        $this->assertSame(10, $r['vendus']);
        $this->assertSame(44.4, $r['taux']);                // 8 / (10 + 8)
        $this->assertTrue($r['alerte']);                    // seuil par défaut : 10 %
        $this->assertSame(400, $r['manquantsCentimes']);    // 8 × 0,50 €
        $this->assertSame([['nom' => 'Barre céréales', 'ecart' => -8]], $r['articles']);
    }

    public function test_un_inventaire_juste_n_alerte_pas_et_chaque_periode_repart_du_precedent(): void
    {
        $this->vendre(10);
        $this->stock->inventorier($this->bar, $this->gestionnaire, [$this->article->id => 32]); // théorique 40, compté 32

        $this->travel(1)->hours();
        $this->vendre(5);                                                                         // théorique 27
        $this->stock->inventorier($this->bar, $this->gestionnaire, [$this->article->id => 26]);   // 1 manquant

        $releves = $this->releves();
        $this->assertCount(2, $releves);
        // Le plus récent d'abord ; il ne compte que les ventes depuis l'inventaire précédent.
        $this->assertSame([5, 1], [$releves[0]['vendus'], $releves[0]['manquants']]);
        $this->assertSame(16.7, $releves[0]['taux']);       // 1 / (5 + 1)
        $this->assertSame(10, $releves[1]['vendus']);
    }

    public function test_les_releves_ne_melangent_pas_les_inventaires_et_se_lisent_d_un_coup(): void
    {
        foreach ([45, 44, 40] as $compte) {
            $this->stock->inventorier($this->bar, $this->gestionnaire, [$this->article->id => $compte]);
            $this->travel(1)->hours();
        }

        $releves = $this->releves();

        // Le plus récent d'abord : chacun garde ses propres écarts et son auteur.
        $this->assertSame([4, 1, 5], $releves->pluck('manquants')->all());
        foreach ($releves as $r) {
            $this->assertTrue($r['inventaire']->relationLoaded('auteur'));
            $this->assertTrue($r['inventaire']->ecarts->first()->relationLoaded('article'));
        }

        // La limite n'affiche que les derniers, sans changer leur contenu.
        $this->assertSame([4], app(EcartsInventaire::class)->releves($this->bar, 1)->pluck('manquants')->all());
    }

    public function test_un_seuil_plus_haut_evite_l_alerte(): void
    {
        Reglages::definir('micromarche.ecart_alerte_pourcent', 50, null);
        $this->vendre(10);
        $this->stock->inventorier($this->bar, $this->gestionnaire, [$this->article->id => 32]);

        $this->assertFalse($this->releves()->first()['alerte']);
    }

    public function test_un_surplus_est_compte_a_part_et_un_inventaire_annule_ne_compte_plus(): void
    {
        $this->vendre(10);
        $inventaire = $this->stock->inventorier($this->bar, $this->gestionnaire, [$this->article->id => 45]); // 5 de trop

        $r = $this->releves()->first();
        $this->assertSame([0, 5], [$r['manquants'], $r['surplus']]);
        $this->assertSame(0.0, $r['taux']);
        $this->assertFalse($r['alerte']);

        $this->stock->annulerInventaire($inventaire, $this->gestionnaire);
        $r = $this->releves()->first();
        $this->assertSame([0, 0, []], [$r['manquants'], $r['surplus'], $r['articles']]);
    }

    public function test_un_achat_annule_n_est_pas_une_vente(): void
    {
        $achat = $this->micromarche->acheter($this->pg, [['id' => $this->barre->id, 'qte' => 10]], (string) Str::uuid());
        $this->micromarche->annuler($achat, $this->pg);
        $this->stock->inventorier($this->bar, $this->gestionnaire, [$this->article->id => 48]);

        $r = $this->releves()->first();
        $this->assertSame([0, 2], [$r['vendus'], $r['manquants']]);
    }

    public function test_les_ventes_par_periode(): void
    {
        $this->vendre(3);
        $this->vendre(2);
        $achat = $this->micromarche->acheter($this->pg, [['id' => $this->barre->id, 'qte' => 4]], (string) Str::uuid());
        $this->micromarche->annuler($achat, $this->pg);

        $ventes = $this->micromarche->ventes($this->bar, now()->startOfDay());
        $this->assertSame(['achats' => 2, 'acheteurs' => 1, 'centimes' => 500], $ventes);

        $this->travel(2)->days();
        $this->assertSame(0, $this->micromarche->ventes($this->bar, now()->startOfDay())['achats']);
        $this->assertSame(2, $this->micromarche->ventes($this->bar, now()->subDays(6)->startOfDay())['achats']);
    }

    public function test_les_ventes_comptent_chaque_acheteur_une_fois(): void
    {
        $this->vendre(1);
        $this->vendre(1);
        $autre = Pg::factory()->create();
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $autre->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $autre->id, TypeMouvement::RechargeCb, 1000, Canal::Prestataire));
        $this->micromarche->acheter($autre, [['id' => $this->barre->id, 'qte' => 2]], (string) Str::uuid());

        $this->assertSame(['achats' => 3, 'acheteurs' => 2, 'centimes' => 400], $this->micromarche->ventes($this->bar, now()->startOfDay()));
    }

    public function test_les_articles_sans_code_barres_sont_ceux_a_imprimer(): void
    {
        $pomme = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Pomme']);
        // La barre a un article de stock dont l'unité n'a pas de code : il faut un code imprimé aussi.
        $this->assertEqualsCanonicalizing([$this->barre->id, $pomme->id], $this->micromarche->produitsSansCodeBarres($this->bar)->pluck('id')->all());

        $this->stock->definirCode($this->article->conditionnements()->first(), '2000000000017');
        $this->assertSame([$pomme->id], $this->micromarche->produitsSansCodeBarres($this->bar)->pluck('id')->all());
    }
}
