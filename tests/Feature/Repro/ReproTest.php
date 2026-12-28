<?php

namespace Tests\Feature\Repro;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Caisse\GestionConsos;
use App\Domaines\Caisse\Produit;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Repro\Repro;
use App\Domaines\Repro\ReproRefuse;
use App\Livewire\Pians\ListePians;
use App\Livewire\Repro\GrilleDePrix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Le Repro du bar : grille de prix du zident, puis vente en caisse.
 */
class ReproTest extends TestCase
{
    use RefreshDatabase;

    private Pians $bar;

    private Pg $zident;

    private Repro $repro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bar = Pians::factory()->create(['nom' => 'zapointe', 'repro' => true]);
        $this->zident = Pg::factory()->create();
        $this->donnerRole($this->zident, [Permission::Buquer, Permission::GererProduits], $this->bar);
        $this->repro = app(Repro::class);
    }

    private function enModeService(Pg $pg): void
    {
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);
    }

    public function test_la_grille_couvre_formats_couleurs_faces_et_options(): void
    {
        $lignes = $this->repro->lignes();

        $this->assertCount(3 * 2 * 2 + 3, $lignes);
        $this->assertArrayHasKey('a3-couleur-rectoverso', $lignes);
        $this->assertArrayHasKey('option-plastification', $lignes);
        $this->assertSame(array_fill_keys(array_keys($lignes), 0), $this->repro->grille($this->bar));
    }

    public function test_fixer_un_prix_cree_la_conso_et_l_historique(): void
    {
        $this->repro->fixerPrix($this->bar, $this->zident, 'a4-nb-recto', 10);

        $produit = Produit::where('pians_id', $this->bar->id)->sole();
        $this->assertSame(['Repro A4 N&B recto', 10, true], [$produit->nom, $produit->prix_centimes, $produit->actif]);
        $this->assertSame(['id' => $produit->id, 'prix' => 10], $this->repro->pourLaCaisse($this->bar)['a4-nb-recto']);
        $this->assertTrue(Historique::where('action', 'repro.prix_fixe')->exists());
    }

    public function test_un_prix_a_zero_retire_la_ligne_de_la_caisse_sans_supprimer_la_conso(): void
    {
        $this->repro->fixerPrix($this->bar, $this->zident, 'a4-nb-recto', 10);
        $this->repro->fixerPrix($this->bar, $this->zident, 'a4-nb-recto', 0);

        $this->assertSame([], $this->repro->pourLaCaisse($this->bar));
        $this->assertFalse(Produit::where('pians_id', $this->bar->id)->sole()->actif);

        $this->repro->fixerPrix($this->bar, $this->zident, 'a4-nb-recto', 12);
        $this->assertSame(1, Produit::where('pians_id', $this->bar->id)->count());
        $this->assertSame(12, $this->repro->pourLaCaisse($this->bar)['a4-nb-recto']['prix']);
    }

    /**
     * Chaque ligne est aussi une conso, que l'écran des consos laisse modifier :
     * le panneau Repro annonce le prix qui sera débité, et ne propose pas une ligne masquée.
     */
    public function test_le_panneau_repro_suit_la_conso_modifiee_a_l_ecran_des_consos(): void
    {
        $this->repro->fixerPrix($this->bar, $this->zident, 'a4-nb-recto', 10);
        $this->repro->fixerPrix($this->bar, $this->zident, 'a3-nb-recto', 20);
        $gestion = app(GestionConsos::class);

        $a4 = Produit::where('nom', 'Repro A4 N&B recto')->sole();
        $gestion->enregistrer($this->bar, $this->zident, ['nom' => $a4->nom, 'prix_centimes' => 15], $a4);
        $gestion->masquer(Produit::where('nom', 'Repro A3 N&B recto')->sole(), $this->zident);

        $caisse = $this->repro->pourLaCaisse($this->bar);
        $this->assertSame(15, $caisse['a4-nb-recto']['prix']);
        $this->assertSame(15 * 4, app(Buqueur::class)->total($this->bar, [['id' => $a4->id, 'qte' => 4]]));
        $this->assertArrayNotHasKey('a3-nb-recto', $caisse);
    }

    public function test_une_ligne_inconnue_ou_un_prix_absurde_est_refuse(): void
    {
        try {
            $this->repro->fixerPrix($this->bar, $this->zident, 'a2-nb-recto', 10);
            $this->fail('Ligne inconnue acceptée.');
        } catch (ReproRefuse) {
            $this->assertSame(0, Produit::count());
        }

        $this->expectException(ReproRefuse::class);
        $this->repro->fixerPrix($this->bar, $this->zident, 'a4-nb-recto', 99999999);
    }

    public function test_les_feuilles_se_buquent_comme_une_conso_avec_le_prix_de_la_grille(): void
    {
        $this->repro->fixerPrix($this->bar, $this->zident, 'a3-couleur-rectoverso', 45);
        $this->repro->fixerPrix($this->bar, $this->zident, 'option-plastification', 50);
        $grille = $this->repro->pourLaCaisse($this->bar);

        $client = Pg::factory()->create();
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $client->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $client->id, TypeMouvement::RechargeCb, 2000, Canal::Prestataire));

        $m = app(Buqueur::class)->buquer($this->bar, $client, [
            ['id' => $grille['a3-couleur-rectoverso']['id'], 'qte' => 20],
            ['id' => $grille['option-plastification']['id'], 'qte' => 1],
        ], $this->zident, null, (string) Str::uuid());

        $this->assertSame(-(20 * 45 + 50), $m->montant_centimes);
        $this->assertSame(2000 - 950, $journal->solde(Entite::Asso, $client->id));
    }

    public function test_l_ecran_enregistre_la_grille_en_euros(): void
    {
        $this->enModeService($this->zident);

        Livewire::actingAs($this->zident)->test(GrilleDePrix::class)
            ->set('prix.a4-nb-recto', '0,10')
            ->set('prix.option-trombi', '1')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $grille = $this->repro->grille($this->bar);
        $this->assertSame([10, 100], [$grille['a4-nb-recto'], $grille['option-trombi']]);
    }

    public function test_l_ecran_n_enregistre_rien_si_un_prix_est_illisible(): void
    {
        $this->enModeService($this->zident);

        Livewire::actingAs($this->zident)->test(GrilleDePrix::class)
            ->set('prix.a4-nb-recto', '0,10')
            ->set('prix.a5-nb-recto', 'abc')
            ->call('enregistrer')
            ->assertHasErrors('prix.a5-nb-recto');

        $this->assertSame(0, Produit::count());
    }

    public function test_l_ecran_demande_la_permission_de_gerer_les_consos(): void
    {
        $simple = Pg::factory()->create();
        $this->donnerRole($simple, [Permission::Buquer], $this->bar);
        $this->enModeService($simple);

        $this->actingAs($simple)->get('/service/repro')->assertForbidden();

        $this->enModeService($this->zident);
        $this->actingAs($this->zident)->get('/service/repro')->assertOk()->assertSee('Prix du Repro de zapointe');
    }

    public function test_la_caisse_propose_le_repro_seulement_si_le_bar_a_des_prix(): void
    {
        $this->enModeService($this->zident);

        $this->actingAs($this->zident)->get('/service/caisse')->assertOk()->assertDontSee('data-test="onglet-repro"', false);

        $this->repro->fixerPrix($this->bar, $this->zident, 'a4-nb-recto', 10);

        $this->actingAs($this->zident)->get('/service/caisse')->assertOk()
            ->assertSee('data-test="onglet-repro"', false)
            ->assertSee('data-test="repro-ajouter"', false)
            ->assertSee('a4-nb-recto');
    }

    public function test_un_bar_sans_repro_ne_le_voit_nulle_part(): void
    {
        $this->repro->fixerPrix($this->bar, $this->zident, 'a4-nb-recto', 10);
        $this->bar->update(['repro' => false]);
        $this->enModeService($this->zident);

        $this->assertSame([], $this->repro->pourLaCaisse($this->bar));
        $this->assertSame(0, Produit::enVente($this->bar)->count());
        $this->actingAs($this->zident)->get('/service/repro')->assertForbidden();
        $this->actingAs($this->zident)->get('/service')->assertOk()->assertDontSee('ouvrir-repro')->assertDontSee('Prix du Repro');
        $this->actingAs($this->zident)->get('/service/caisse')->assertOk()->assertDontSee('data-test="onglet-repro"', false);

        $this->expectException(ReproRefuse::class);
        $this->repro->fixerPrix($this->bar, $this->zident, 'a4-nb-recto', 12);
    }

    public function test_l_admin_allume_le_repro_d_un_bar_et_les_prix_reviennent(): void
    {
        $this->repro->fixerPrix($this->bar, $this->zident, 'a4-nb-recto', 10);
        $this->bar->update(['repro' => false]);

        Livewire::actingAs($this->adminIresam())->test(ListePians::class)->call('basculerRepro', $this->bar->id);

        $this->assertTrue($this->bar->fresh()->repro);
        $this->assertSame(10, $this->repro->pourLaCaisse($this->bar->fresh())['a4-nb-recto']['prix']);
        $this->assertTrue(Historique::where('action', 'pians.repro')->exists());
    }
}
