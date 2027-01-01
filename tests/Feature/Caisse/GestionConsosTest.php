<?php

namespace Tests\Feature\Caisse;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Caisse\ConsoRefusee;
use App\Domaines\Caisse\GestionConsos;
use App\Domaines\Caisse\GroupeProduits;
use App\Domaines\Caisse\Produit;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Stock\Stock;
use App\Livewire\Caisse\GestionConsos as EcranConsos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Gestion des consos et personnalisation des tuiles (§ 5 bis, étape 6 bis).
 */
class GestionConsosTest extends TestCase
{
    use RefreshDatabase;

    private Pians $bar;

    private Pg $zident;

    private GestionConsos $gestion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bar = Pians::factory()->create(['nom' => 'bb']);
        $this->zident = Pg::factory()->create();
        $this->donnerRole($this->zident, [Permission::Buquer, Permission::GererProduits, Permission::GererStock], $this->bar);
        $this->gestion = app(GestionConsos::class);
    }

    private function enModeService(Pg $pg): void
    {
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);
    }

    public function test_une_tuile_se_personnalise_couleur_raccourci_favori_groupe(): void
    {
        $groupe = $this->gestion->creerGroupe($this->bar, $this->zident, 'Bières');
        [$p] = $this->gestion->enregistrer($this->bar, $this->zident, [
            'nom' => 'Triple', 'prix_centimes' => 380, 'groupe_id' => $groupe->id,
            'degre_dixiemes' => 85, 'volume_cl' => 33, 'couleur' => '#e0b22c', 'touche' => 'F5', 'favori' => true,
        ]);

        $this->assertSame(['#e0b22c', 'F5', true, $groupe->id], [$p->couleur, $p->touche, $p->favori, $p->groupe_id]);
        $this->assertTrue(Historique::where('action', 'conso.creee')->exists());
    }

    public function test_un_raccourci_deja_pris_passe_a_la_nouvelle_conso(): void
    {
        [$a] = $this->gestion->enregistrer($this->bar, $this->zident, ['nom' => 'Cola', 'prix_centimes' => 150, 'touche' => 'F1']);
        [$b, $message] = $this->gestion->enregistrer($this->bar, $this->zident, ['nom' => 'Limonade', 'prix_centimes' => 150, 'touche' => 'F1']);

        $this->assertNull($a->fresh()->touche);
        $this->assertSame('F1', $b->touche);
        $this->assertStringContainsString('Cola', $message);
    }

    public function test_l_alcool_demande_un_volume(): void
    {
        $this->expectException(ConsoRefusee::class);
        $this->gestion->enregistrer($this->bar, $this->zident, ['nom' => 'Blonde', 'prix_centimes' => 250, 'degre_dixiemes' => 50]);
    }

    public function test_l_ordre_des_tuiles_se_change(): void
    {
        [$a] = $this->gestion->enregistrer($this->bar, $this->zident, ['nom' => 'A', 'prix_centimes' => 100]);
        [$b] = $this->gestion->enregistrer($this->bar, $this->zident, ['nom' => 'B', 'prix_centimes' => 100]);

        $this->gestion->deplacer($b, -1);

        $this->assertSame(['B', 'A'], Produit::enVente($this->bar)->pluck('nom')->all());
    }

    public function test_une_conso_glissee_change_de_place_dans_son_groupe_seulement(): void
    {
        $bieres = $this->gestion->creerGroupe($this->bar, $this->zident, 'Bières');
        $consos = [];
        foreach (['A' => $bieres->id, 'X' => null, 'B' => $bieres->id, 'C' => $bieres->id] as $nom => $groupe) {
            [$consos[$nom]] = $this->gestion->enregistrer($this->bar, $this->zident, ['nom' => $nom, 'prix_centimes' => 100, 'groupe_id' => $groupe]);
        }
        $this->enModeService($this->zident);
        $ecran = Livewire::test(EcranConsos::class);

        // C lâchée en tête de son groupe : la conso sans groupe ne bouge pas.
        $ecran->call('ranger', $consos['C']->id, 0);
        $this->assertSame(['C', 'X', 'A', 'B'], Produit::enVente($this->bar)->pluck('nom')->all());

        // Une place hors de la liste s'arrête au bout.
        $ecran->call('ranger', $consos['C']->id, 99);
        $this->assertSame(['A', 'X', 'B', 'C'], Produit::enVente($this->bar)->pluck('nom')->all());

        $this->get('/service/consos')->assertOk()
            ->assertSee('wire:sort="ranger"', false)
            ->assertSee('data-test="poignee-conso"', false);
    }

    public function test_un_groupe_de_prix_change_le_prix_de_toutes_ses_consos(): void
    {
        $palier = $this->gestion->creerGroupePrix($this->bar, $this->zident, 'Snacks', 30);
        [$a] = $this->gestion->enregistrer($this->bar, $this->zident, ['nom' => 'Chips', 'prix_centimes' => 999, 'groupe_prix_id' => $palier->id]);
        $this->assertSame(30, $a->prix_centimes);

        $this->assertSame(1, $this->gestion->changerPrixDuGroupe($palier, 40, $this->zident));
        $this->assertSame(40, $a->fresh()->prix_centimes);
    }

    public function test_un_groupe_non_vide_ne_se_supprime_pas_et_deux_niveaux_au_plus(): void
    {
        $bieres = $this->gestion->creerGroupe($this->bar, $this->zident, 'Bières');
        $blondes = $this->gestion->creerGroupe($this->bar, $this->zident, 'Blondes', $bieres->id);

        try {
            $this->gestion->creerGroupe($this->bar, $this->zident, 'Trop', $blondes->id);
            $this->fail('Trois niveaux acceptés');
        } catch (ConsoRefusee) {
        }

        $this->expectException(ConsoRefusee::class);
        $this->gestion->supprimerGroupe($bieres, $this->zident);
    }

    public function test_on_ne_touche_pas_aux_consos_d_un_autre_bar(): void
    {
        $autre = GroupeProduits::create(['pians_id' => Pians::factory()->create()->id, 'nom' => 'Ailleurs']);
        $this->expectException(ConsoRefusee::class);
        $this->gestion->enregistrer($this->bar, $this->zident, ['nom' => 'X', 'prix_centimes' => 100, 'groupe_id' => $autre->id]);
    }

    public function test_l_ecran_cree_une_conso_et_masquer_se_rattrape(): void
    {
        $this->enModeService($this->zident);

        $ecran = Livewire::test(EcranConsos::class)
            ->call('editer')
            ->set('nom', 'Croque')->set('prix', '2,50')->set('couleur', '#e8833a')->set('touche', 'F10')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $p = Produit::where('nom', 'Croque')->firstOrFail();
        $this->assertSame([250, 'F10'], [$p->prix_centimes, $p->touche]);

        $ecran->call('masquer', $p->id)->assertSet('derniereMasquee', $p->id);
        $this->assertFalse($p->fresh()->actif);
        $ecran->call('reafficher', $p->id);
        $this->assertTrue($p->fresh()->actif);
    }

    public function test_la_liste_est_rangee_par_groupe_avec_recherche_et_blocs_repliables(): void
    {
        $bieres = $this->gestion->creerGroupe($this->bar, $this->zident, 'Bières');
        $this->gestion->enregistrer($this->bar, $this->zident, ['nom' => 'Triple', 'prix_centimes' => 380, 'groupe_id' => $bieres->id, 'mots_cles' => 'abbaye']);
        $this->gestion->enregistrer($this->bar, $this->zident, ['nom' => 'Chips', 'prix_centimes' => 100]);
        [$vieille] = $this->gestion->enregistrer($this->bar, $this->zident, ['nom' => 'Vieille conso', 'prix_centimes' => 100]);
        $this->gestion->masquer($vieille, $this->zident);
        $this->enModeService($this->zident);

        $this->get('/service/consos')->assertOk()
            // le groupe d'abord, « Sans groupe » à la fin
            ->assertSeeInOrder(['data-repli="groupe-'.$bieres->id.'"', 'Triple', 'data-repli="sans-groupe"', 'Chips'], false)
            // la recherche lit le nom, les mots-clés et le groupe
            ->assertSee('data-test="recherche-consos"', false)
            ->assertSee('abbaye')
            ->assertSee('data-test="tout-replier"', false)
            // groupes de tuiles, groupes de prix et masquées : repliés au départ
            ->assertSeeInOrder(['data-repli="masquees"', 'aria-expanded="false"'], false)
            ->assertSee('data-test="repli-groupes"', false)
            ->assertSee('data-test="repli-paliers"', false)
            ->assertSee('data-test="repli-masquees"', false);
    }

    public function test_les_consos_sans_vente_recente_sont_signalees(): void
    {
        Reglages::definir('consos.jours_sans_vente', 30, null);
        $creer = fn (string $nom, array $plus = []) => Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => $nom, 'prix_centimes' => 100] + $plus);
        $jamais = $creer('Jamais vendue');
        $ancienne = $creer('Vendue il y a longtemps');
        $recente = $creer('Vendue hier');
        $annulee = $creer('Vendue puis annulée');
        $creer('Masquée', ['actif' => false]);
        $ailleurs = Produit::factory()->create(['pians_id' => Pians::factory()->create()->id, 'nom' => 'Autre bar']);

        $client = Pg::factory()->create();
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $client->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $client->id, TypeMouvement::RechargeCb, 5000, Canal::Prestataire));
        $vendre = fn (Produit $p) => app(Buqueur::class)->buquer($this->bar, $client, [['id' => $p->id, 'qte' => 1]], $this->zident, null, (string) Str::uuid());

        $vendre($ancienne);
        $this->travel(60)->days();
        $creer('Toute nouvelle');
        $vendre($recente);
        $vendre($recente);
        app(Buqueur::class)->annuler($vendre($annulee), $this->zident);
        $this->travel(1)->days();

        // Une vente annulée compte comme une vente ; une conso neuve, masquée ou d'un autre bar n'est pas signalée.
        $this->assertEqualsCanonicalizing([$jamais->id, $ancienne->id], $this->gestion->sansVente($this->bar)->pluck('id')->all());
        $this->assertSame([$ailleurs->id], $this->gestion->sansVente($ailleurs->pians)->pluck('id')->all());
    }

    public function test_l_ecran_montre_la_marge_et_ne_propose_que_les_futs_comme_futs(): void
    {
        $stock = app(Stock::class);
        $bouteille = $stock->enregistrerArticle($this->bar, $this->zident, ['nom' => 'Triple 33 cl']);
        $fut = $stock->enregistrerArticle($this->bar, $this->zident, ['nom' => 'Fût blonde', 'fut_volume_cl' => 3000]);
        $stock->recevoir($this->bar, $this->zident, [['conditionnement_id' => $bouteille->conditionnements()->first()->id, 'nombre' => 10, 'prix_centimes' => 1400]]);
        $produit = Produit::factory()->create(['pians_id' => $this->bar->id, 'prix_centimes' => 380]);
        $this->gestion->definirComposition($produit, [$bouteille->id => 1], $this->zident);
        $this->enModeService($this->zident);

        Livewire::test(EcranConsos::class)
            ->assertSee('Coût '.Montant::formater(140).', marge '.Montant::formater(240))
            ->assertViewHas('articles', fn ($articles) => $articles->pluck('id')->sort()->values()->all() === [$bouteille->id, $fut->id])
            ->assertViewHas('futs', fn ($futs) => $futs->pluck('id')->all() === [$fut->id]);
    }

    public function test_les_fleches_ne_changent_que_l_ordre_dans_le_groupe(): void
    {
        $bieres = $this->gestion->creerGroupe($this->bar, $this->zident, 'Bières');
        [$a] = $this->gestion->enregistrer($this->bar, $this->zident, ['nom' => 'A', 'prix_centimes' => 100, 'groupe_id' => $bieres->id]);
        [$chips] = $this->gestion->enregistrer($this->bar, $this->zident, ['nom' => 'Chips', 'prix_centimes' => 100]);
        [$b] = $this->gestion->enregistrer($this->bar, $this->zident, ['nom' => 'B', 'prix_centimes' => 100, 'groupe_id' => $bieres->id]);

        // B monte : il passe devant A (son voisin du groupe), pas devant Chips.
        $this->gestion->deplacer($b, -1);

        $this->assertSame(['B', 'A'], Produit::enVente($this->bar)->where('groupe_id', $bieres->id)->pluck('nom')->all());
        $this->assertSame(['Chips'], Produit::enVente($this->bar)->whereNull('groupe_id')->pluck('nom')->all());

        // Le premier du groupe ne peut plus monter : rien ne change.
        $avant = Produit::enVente($this->bar)->pluck('nom')->all();
        $this->gestion->deplacer($b->fresh(), -1);
        $this->assertSame($avant, Produit::enVente($this->bar)->pluck('nom')->all());
    }

    public function test_sans_la_permission_l_ecran_est_refuse(): void
    {
        $serveur = Pg::factory()->create();
        $this->donnerRole($serveur, [Permission::Buquer], $this->bar);
        $this->enModeService($serveur);

        $this->get('/service/consos')->assertForbidden();
        $this->get('/service/stock')->assertForbidden();
    }

    public function test_les_pages_consos_et_stock_s_affichent(): void
    {
        $this->enModeService($this->zident);

        $this->get('/service/consos')->assertOk()->assertSee('Consos de bb')->assertDontSee('Les flèches changent l’ordre des tuiles');
        $this->get('/service/stock')->assertOk()->assertSee('Stock de bb');
        $this->get('/service/stock/reception')->assertOk()->assertSee('Réception');
        $this->get('/service/stock/inventaire')->assertOk()->assertSee('Inventaire');
        $this->get('/service')->assertSee('Consos et tuiles')->assertSee('Stock');
    }

    public function test_la_caisse_en_mode_service_est_a_cote_du_menu_et_non_dessous(): void
    {
        $this->enModeService($this->zident);

        // Dans <flux:main>, Flux place la page à côté du menu latéral.
        $this->get('/service/caisse')->assertOk()->assertSee('data-flux-main', false)->assertSee('data-flux-sidebar', false);
    }

    public function test_une_nouvelle_conso_est_ajoutee_au_stock_sauf_si_on_le_decoche(): void
    {
        $this->enModeService($this->zident);

        Livewire::test(EcranConsos::class)
            ->call('editer')->set('nom', 'Limonade')->set('prix', '1,00')->call('enregistrer')->assertHasNoErrors()
            ->call('editer')->set('nom', 'Sirop à l’eau')->set('prix', '0,50')->set('suivreEnStock', false)->call('enregistrer')->assertHasNoErrors();

        $limonade = Produit::where('nom', 'Limonade')->sole();
        $this->assertSame('Limonade', $limonade->articles()->sole()->nom);
        $this->assertFalse(Produit::where('nom', 'Sirop à l’eau')->sole()->articles()->exists());

        // La modifier ensuite ne recrée rien si on a retiré son stock.
        Livewire::test(EcranConsos::class)
            ->call('editer', $limonade->id)->set('composition', [])->call('enregistrer')->assertHasNoErrors();

        $this->assertFalse($limonade->articles()->exists());
    }
}
