<?php

namespace Tests\Feature\Stock;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Caisse\GestionConsos;
use App\Domaines\Caisse\Produit;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Stock\ArticleStock;
use App\Domaines\Stock\MouvementStock;
use App\Domaines\Stock\Saisie;
use App\Domaines\Stock\Stock;
use App\Domaines\Stock\StockRefuse;
use App\Domaines\Stock\TypeMouvementStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

/**
 * Le stock (§ 5 bis) : réception, vente, annulation, inventaire, pertes,
 * liste de courses, valeur et marge.
 */
class StockTest extends TestCase
{
    use RefreshDatabase;

    private Pians $bar;

    private Pg $zident;

    private Stock $stock;

    private ArticleStock $triple;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bar = Pians::factory()->create(['nom' => 'bb']);
        $this->zident = Pg::factory()->create();
        $this->donnerRole($this->zident, [Permission::Buquer, Permission::GererStock, Permission::GererProduits], $this->bar);
        $this->stock = app(Stock::class);
        $this->triple = $this->stock->enregistrerArticle($this->bar, $this->zident, ['nom' => 'Triple 33 cl', 'unite' => 'bouteille', 'seuil_alerte' => 12]);
    }

    private function caisse24(): int
    {
        return $this->stock->ajouterConditionnement($this->triple, 'Caisse de 24', 24, '2000000000024')->id;
    }

    public function test_une_reception_ajoute_les_articles_du_conditionnement_et_donne_le_prix_moyen(): void
    {
        $bon = $this->stock->recevoir($this->bar, $this->zident, [
            ['conditionnement_id' => $this->caisse24(), 'nombre' => 2, 'prix_centimes' => 6720, 'saisie' => 'scan'],
        ], 'Grossiste');

        $this->assertSame(48, $this->stock->quantite($this->triple));
        $this->assertSame(140, $this->stock->prixAchatMoyen($this->triple));
        $this->assertSame('Grossiste', $bon->fournisseur);
        $this->assertSame(Saisie::Scan, $bon->lignes()->first()->saisie);
    }

    public function test_un_code_barres_retrouve_son_conditionnement_et_ne_sert_qu_une_fois(): void
    {
        $id = $this->caisse24();
        $this->assertSame($id, $this->stock->parCode($this->bar, ' 2000000000024 ')->id);
        $this->assertNull($this->stock->parCode($this->bar, '999'));

        $this->expectException(StockRefuse::class);
        $this->stock->ajouterConditionnement($this->triple, 'Pack', 6, '2000000000024');
    }

    public function test_un_bon_vide_est_refuse(): void
    {
        $this->expectException(StockRefuse::class);
        $this->stock->recevoir($this->bar, $this->zident, []);
    }

    public function test_la_vente_decompte_le_stock_et_l_annulation_le_remet(): void
    {
        $this->stock->recevoir($this->bar, $this->zident, [['conditionnement_id' => $this->caisse24(), 'nombre' => 1]]);
        $produit = Produit::factory()->create(['pians_id' => $this->bar->id, 'prix_centimes' => 380]);
        app(GestionConsos::class)->definirComposition($produit, [$this->triple->id => 1], $this->zident);

        $client = Pg::factory()->create();
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $client->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $client->id, TypeMouvement::RechargeCb, 2000, Canal::Prestataire));

        $uuid = (string) Str::uuid();
        $buquage = app(Buqueur::class)->buquer($this->bar, $client, [['id' => $produit->id, 'qte' => 3]], $this->zident, null, $uuid);
        // Double envoi : rien de plus.
        app(Buqueur::class)->buquer($this->bar, $client, [['id' => $produit->id, 'qte' => 3]], $this->zident, null, $uuid);
        $this->assertSame(21, $this->stock->quantite($this->triple));

        app(Buqueur::class)->annuler($buquage, $this->zident);
        $this->assertSame(24, $this->stock->quantite($this->triple));
    }

    public function test_l_inventaire_enregistre_les_ecarts_et_s_annule(): void
    {
        $this->stock->recevoir($this->bar, $this->zident, [['conditionnement_id' => $this->caisse24(), 'nombre' => 1, 'prix_centimes' => 2400]]);
        $autre = ArticleStock::factory()->create(['pians_id' => $this->bar->id]);

        $inventaire = $this->stock->inventorier($this->bar, $this->zident, [$this->triple->id => '20', $autre->id => '']);

        $this->assertSame(20, $this->stock->quantite($this->triple));
        $this->assertSame([-4], $inventaire->ecarts()->pluck('quantite')->all());

        $this->stock->annulerInventaire($inventaire, $this->zident);
        $this->assertSame(24, $this->stock->quantite($this->triple));
    }

    public function test_une_perte_demande_un_motif(): void
    {
        $this->expectException(StockRefuse::class);
        $this->stock->perte($this->triple, 2, ' ', $this->zident);
    }

    public function test_une_erreur_de_reception_se_corrige_par_le_mouvement_inverse_une_seule_fois(): void
    {
        $bon = $this->stock->recevoir($this->bar, $this->zident, [['conditionnement_id' => $this->caisse24(), 'nombre' => 1]]);
        $this->assertSame(1, $this->stock->annulerBon($bon, $this->zident));
        $this->assertSame(0, $this->stock->annulerBon($bon, $this->zident));
        $this->assertSame(0, $this->stock->quantite($this->triple));

        $this->expectException(StockRefuse::class);
        $this->stock->annuler($bon->lignes()->first(), $this->zident);
    }

    public function test_le_journal_de_stock_ne_se_modifie_pas(): void
    {
        $this->stock->perte($this->triple, 1, 'Cassée', $this->zident);
        $this->expectException(LogicException::class);
        MouvementStock::first()->update(['quantite' => 5]);
    }

    public function test_liste_de_courses_valeur_et_marge(): void
    {
        $this->stock->recevoir($this->bar, $this->zident, [['conditionnement_id' => $this->caisse24(), 'nombre' => 1, 'prix_centimes' => 3360]]);
        $this->stock->perte($this->triple, 14, 'Inondation', $this->zident);

        $courses = $this->stock->listeDeCourses($this->bar);
        $this->assertCount(1, $courses);
        $this->assertSame(14, $courses[0]['manque']); // 2 × 12 − 10
        $this->assertSame('14 bouteille', $courses[0]['conseil']);
        $this->assertSame(1400, $this->stock->etat($this->bar)->first()['valeur']);

        $produit = Produit::factory()->create(['pians_id' => $this->bar->id, 'prix_centimes' => 380]);
        app(GestionConsos::class)->definirComposition($produit, [$this->triple->id => 1], $this->zident);
        $this->assertSame(['cout' => 140, 'marge' => 240], $this->stock->marge($produit));
        $this->assertSame(TypeMouvementStock::Perte, MouvementStock::latest('id')->first()->type);
    }

    public function test_les_marges_de_plusieurs_consos_se_calculent_ensemble(): void
    {
        // 3370 centimes pour 24 : 140,4 arrondi à 140 avant de multiplier.
        $this->stock->recevoir($this->bar, $this->zident, [['conditionnement_id' => $this->caisse24(), 'nombre' => 1, 'prix_centimes' => 3370]]);
        $sansPrix = ArticleStock::factory()->create(['pians_id' => $this->bar->id]);
        [$double, $incomplete, $libre] = Produit::factory()->count(3)->create(['pians_id' => $this->bar->id, 'prix_centimes' => 380])->all();
        $gestion = app(GestionConsos::class);
        $gestion->definirComposition($double, [$this->triple->id => 2], $this->zident);
        $gestion->definirComposition($incomplete, [$this->triple->id => 1, $sansPrix->id => 1], $this->zident);

        DB::enableQueryLog();
        $marges = $this->stock->marges($this->bar->id, Produit::where('pians_id', $this->bar->id)->get());
        $requetes = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(['cout' => 280, 'marge' => 100], $marges[$double->id]);
        $this->assertNull($marges[$incomplete->id]); // un article n'a pas de prix
        $this->assertNull($marges[$libre->id]); // aucun article lié
        $this->assertSame(3, $requetes); // les consos, leurs articles, les prix : jamais une par conso
    }

    public function test_un_inventaire_de_plusieurs_articles_dont_un_jamais_recu(): void
    {
        $this->stock->recevoir($this->bar, $this->zident, [['conditionnement_id' => $this->caisse24(), 'nombre' => 1]]);
        $jamaisRecu = ArticleStock::factory()->create(['pians_id' => $this->bar->id]);
        $juste = ArticleStock::factory()->create(['pians_id' => $this->bar->id]);

        $inventaire = $this->stock->inventorier($this->bar, $this->zident, [$this->triple->id => 20, $jamaisRecu->id => 5, $juste->id => 0]);

        $this->assertEquals([$this->triple->id => -4, $jamaisRecu->id => 5], $inventaire->ecarts()->pluck('quantite', 'article_id')->all());
        $this->assertSame(20, $this->stock->quantite($this->triple));
        $this->assertSame(5, $this->stock->quantite($jamaisRecu));
    }

    public function test_percuter_un_fut_en_retire_un_du_stock_et_s_annule(): void
    {
        $this->stock->recevoir($this->bar, $this->zident, [['conditionnement_id' => $this->caisse24(), 'nombre' => 1]]);

        $mouvement = $this->stock->percuter($this->triple, $this->zident, 'Tireuse 1');

        $this->assertSame(23, $this->stock->quantite($this->triple));
        $this->assertSame(TypeMouvementStock::Percussion, $mouvement->type);
        $this->assertSame('Tireuse : Tireuse 1', $mouvement->motif);

        $this->stock->annuler($mouvement, $this->zident);
        $this->assertSame(24, $this->stock->quantite($this->triple));
    }

    public function test_on_ne_percute_pas_un_fut_qui_n_est_pas_en_stock(): void
    {
        $this->expectException(StockRefuse::class);
        $this->stock->percuter($this->triple, $this->zident);
    }

    public function test_annuler_une_vente_remet_ce_qui_est_sorti_meme_si_la_conso_a_change(): void
    {
        $pg = Pg::factory()->create();
        app(Journal::class)->ouvrirCompte(Entite::Asso, $pg->id);
        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, 5000, Canal::Prestataire));
        $conso = Produit::factory()->create(['pians_id' => $this->bar->id, 'prix_centimes' => 300]);
        $conso->articles()->sync([$this->triple->id => ['quantite' => 1]]);
        $buqueur = app(Buqueur::class);
        $lie = $buqueur->buquer($this->bar, $pg, [['id' => $conso->id, 'qte' => 2]], $this->zident, null, (string) Str::uuid());
        $this->assertSame(-2, $this->stock->quantite($this->triple));

        // Entre-temps, la conso consomme 6 articles au lieu d'un.
        $conso->articles()->sync([$this->triple->id => ['quantite' => 6]]);
        $buqueur->annuler($lie, $this->zident);
        $this->assertSame(0, $this->stock->quantite($this->triple));

        // Et une conso liée au stock après la vente ne remet rien : rien n'était sorti.
        $conso->articles()->sync([]);
        $sansLien = $buqueur->buquer($this->bar, $pg, [['id' => $conso->id, 'qte' => 1]], $this->zident, null, (string) Str::uuid());
        $conso->articles()->sync([$this->triple->id => ['quantite' => 1]]);
        $buqueur->annuler($sansLien, $this->zident);
        $this->assertSame(0, $this->stock->quantite($this->triple));
    }

    public function test_la_valeur_du_stock_ne_perd_pas_les_fractions_de_centime(): void
    {
        // 500 feuilles à 3,50 € : 0,7 centime la feuille, pas 1.
        $papier = $this->stock->enregistrerArticle($this->bar, $this->zident, ['nom' => 'Papier A4', 'unite' => 'feuille']);
        $ramette = $this->stock->ajouterConditionnement($papier, 'Ramette', 500, null);
        $this->stock->recevoir($this->bar, $this->zident, [
            ['conditionnement_id' => $ramette->id, 'nombre' => 10, 'prix_centimes' => 3500],
            ['conditionnement_id' => $this->caisse24(), 'nombre' => 10, 'prix_centimes' => 18500],
        ]);

        $etat = $this->stock->etat($this->bar)->keyBy(fn ($l) => $l['article']->id);
        $this->assertSame(3500, $etat[$papier->id]['valeur']);
        $this->assertSame(18500, $etat[$this->triple->id]['valeur']);
    }

    public function test_un_code_barres_scanne_dans_une_case_de_quantite_est_refuse(): void
    {
        $essais = [
            fn () => $this->stock->inventorier($this->bar, $this->zident, [$this->triple->id => '3017620422003']),
            fn () => $this->stock->recevoir($this->bar, $this->zident, [['conditionnement_id' => $this->caisse24(), 'nombre' => 3017620422003]]),
            fn () => $this->stock->perte($this->triple, 3017620422003, 'Casse', $this->zident),
            fn () => $this->stock->enregistrerArticle($this->bar, $this->zident, ['nom' => 'Triple', 'seuil_alerte' => 3017620422003], $this->triple),
            fn () => $this->stock->ajouterConditionnement($this->triple, 'Palette', 2, str_repeat('1', 21)),
        ];
        foreach ($essais as $i => $essai) {
            try {
                $essai();
                $this->fail("Essai $i accepté.");
            } catch (StockRefuse) {
                $this->assertSame(0, $this->stock->quantite($this->triple));
            }
        }
    }

    public function test_deux_inventaires_en_meme_temps_passent_l_un_apres_l_autre(): void
    {
        $requetes = [];
        DB::listen(function ($q) use (&$requetes) {
            $requetes[] = str_replace('`', '"', $q->sql); // MariaDB écrit `pians`, sqlite "pians"
        });
        $this->stock->inventorier($this->bar, $this->zident, [$this->triple->id => 5]);

        // Le bar est verrouillé (FOR UPDATE, que sqlite n'écrit pas) avant toute autre lecture de la transaction.
        $debut = array_values(array_filter($requetes, fn ($r) => str_contains($r, 'from "pians"') || str_contains($r, 'into "inventaires"') || str_contains($r, 'SUM(quantite)')));
        $this->assertStringContainsString('from "pians"', $debut[0]);
        $this->assertStringContainsString('into "inventaires"', $debut[1]);
    }
}
