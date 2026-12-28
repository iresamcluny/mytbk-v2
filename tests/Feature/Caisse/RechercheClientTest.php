<?php

namespace Tests\Feature\Caisse;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\RechercheClient;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Recherche tolérante du client en caisse (§ 7.1).
 */
class RechercheClientTest extends TestCase
{
    use RefreshDatabase;

    private Pians $bar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bar = Pians::factory()->create();
    }

    private function pg(array $attributs, bool $avecCompte = true): Pg
    {
        $pg = Pg::factory()->create($attributs);
        if ($avecCompte) {
            app(Journal::class)->ouvrirCompte(Entite::Asso, $pg->id);
        }

        return $pg;
    }

    /** @return list<int> */
    private function chercher(string $texte): array
    {
        return app(RechercheClient::class)->chercher($texte, $this->bar)->pluck('id')->all();
    }

    public function test_par_buque_sans_accent_ni_majuscule(): void
    {
        $zebulon = $this->pg(['buque' => 'Zébulon', 'prenom' => 'Aa', 'nom' => 'Bb']);

        $this->assertContains($zebulon->id, $this->chercher('zebu'));
    }

    public function test_avec_une_faute_de_frappe(): void
    {
        $chacal = $this->pg(['buque' => 'Chacal', 'prenom' => 'Aa', 'nom' => 'Bb']);

        $this->assertContains($chacal->id, $this->chercher('chacl'));
    }

    public function test_par_fams_exacte(): void
    {
        $a = $this->pg(['fams' => '92']);
        $b = $this->pg(['fams' => '92-12']);
        $c = $this->pg(['fams' => '192']);

        $trouves = $this->chercher('92');
        $this->assertContains($a->id, $trouves);
        $this->assertContains($b->id, $trouves);
        $this->assertNotContains($c->id, $trouves);
    }

    public function test_sans_compte_dans_l_entite_du_bar_il_n_est_pas_propose(): void
    {
        $sansCompte = $this->pg(['buque' => 'Fennec'], avecCompte: false);

        $this->assertNotContains($sansCompte->id, $this->chercher('Fennec'));
    }

    public function test_un_compte_archive_n_est_pas_propose_mais_un_zk_oui(): void
    {
        $archive = $this->pg(['buque' => 'Pistache A', 'etat' => EtatCompte::Archive]);
        $zk = $this->pg(['buque' => 'Pistache B', 'zk_asso' => true]);

        $trouves = $this->chercher('Pistache');
        $this->assertNotContains($archive->id, $trouves);
        $this->assertContains($zk->id, $trouves);
    }

    public function test_les_clients_servis_dans_l_heure_passent_en_tete(): void
    {
        $ancien = $this->pg(['buque' => 'Castor A']);
        $recent = $this->pg(['buque' => 'Castor B']);
        $journal = app(Journal::class);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $recent->id, TypeMouvement::RechargeCb, 1000, Canal::Prestataire));
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $recent->id, TypeMouvement::Conso, -100, Canal::Caisse, piansId: $this->bar->id));

        $this->assertSame($recent->id, $this->chercher('castor')[0]);
        // Recherche vide : les clients récents, pour les resservir d'un geste.
        $this->assertSame([$recent->id], $this->chercher(''));
        $this->assertNotContains($ancien->id, $this->chercher(''));
    }

    public function test_la_recherche_propose_au_plus_le_nombre_de_noms_regle(): void
    {
        foreach (range(1, 8) as $i) {
            $this->pg(['buque' => 'Tartiflette '.$i]);
        }

        $this->assertCount(5, $this->chercher('tar'));

        Reglages::definir('caisse.resultats_recherche', 3, null);
        $this->assertCount(3, $this->chercher('tar'));
    }

    /** Bar où peu de PG ont un compte : le bon PG ne doit pas se perdre derrière les homonymes sans compte. */
    public function test_un_client_se_trouve_meme_derriere_beaucoup_d_homonymes_sans_compte(): void
    {
        Pg::factory()->count(60)->create(['prenom' => 'Martin', 'promo' => 224]);
        $cible = $this->pg(['prenom' => 'Martin', 'nom' => 'Cible', 'promo' => 220]);

        $this->assertContains($cible->id, $this->chercher('Martin'));
    }
}
