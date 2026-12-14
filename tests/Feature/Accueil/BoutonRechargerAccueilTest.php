<?php

namespace Tests\Feature\Accueil;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Reglages\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * « Recharger mon compte » à l'accueil : toujours à côté d'« Envoyer à un PG »,
 * masqué quand le solde Asso dépasse le seuil réglé (40 € par défaut).
 */
class BoutonRechargerAccueilTest extends TestCase
{
    use RefreshDatabase;

    private function ouvrirHelloAsso(): void
    {
        Reglages::definir('rechargement.helloasso_actif', 1, null);
        Reglages::definir('helloasso.organisation', 'asso-test', null);
        Reglages::definir('helloasso.client_id', 'id-test', null);
        Reglages::definir('helloasso.client_secret', 'secret-test', null);
    }

    private function pgAvecSolde(int $centimes): Pg
    {
        $pg = Pg::factory()->create();
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $pg->id);
        if ($centimes !== 0) {
            $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, $centimes, Canal::Prestataire));
        }

        return $pg;
    }

    public function test_le_bouton_est_actif_sous_le_seuil_et_au_seuil(): void
    {
        $this->ouvrirHelloAsso();

        $this->actingAs($this->pgAvecSolde(1000))->get('/accueil')
            ->assertSeeHtml('data-test="lien-recharger"');

        $this->actingAs($this->pgAvecSolde(4000))->get('/accueil')
            ->assertSeeHtml('data-test="lien-recharger"');
    }

    public function test_le_bouton_disparait_au_dessus_du_seuil_mais_la_page_reste_ouverte(): void
    {
        $this->ouvrirHelloAsso();
        $pg = $this->pgAvecSolde(4001);

        $this->actingAs($pg)->get('/accueil')->assertDontSeeHtml('data-test="lien-recharger"');
        $this->get('/recharger')->assertOk();
    }

    public function test_le_seuil_se_regle(): void
    {
        $this->ouvrirHelloAsso();
        Reglages::definir('rechargement.bouton_accueil_max_centimes', 10000, null);

        $this->actingAs($this->pgAvecSolde(8000))->get('/accueil')
            ->assertSeeHtml('data-test="lien-recharger"');
    }

    public function test_pas_de_bouton_si_le_rechargement_en_ligne_est_ferme(): void
    {
        $this->actingAs($this->pgAvecSolde(0))->get('/accueil')
            ->assertDontSeeHtml('data-test="lien-recharger"');
    }
}
