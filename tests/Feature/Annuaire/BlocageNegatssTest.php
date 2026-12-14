<?php

namespace Tests\Feature\Annuaire;

use App\Domaines\Annuaire\BlocageNegatss;
use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\GestionComptes;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Historique\Historique;
use App\Domaines\Reglages\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Le négatif est limité à une soirée : blocage automatique à l'heure de coupure (§ 3.3).
 */
class BlocageNegatssTest extends TestCase
{
    use RefreshDatabase;

    private function pgAvecSolde(int $asso, int $mp = 0): Pg
    {
        $pg = Pg::factory()->create();
        $journal = app(Journal::class);
        foreach ([[Entite::Asso, $asso], [Entite::Mp, $mp]] as [$entite, $centimes]) {
            $journal->ouvrirCompte($entite, $pg->id);
            if ($centimes > 0) {
                $journal->enregistrer(new NouvelleEcriture($entite, $pg->id, $entite === Entite::Asso ? TypeMouvement::RechargeCb : TypeMouvement::ApproEspeces, $centimes, $entite === Entite::Asso ? Canal::Prestataire : Canal::Caisse));
            } elseif ($centimes < 0) {
                $journal->enregistrer(new NouvelleEcriture($entite, $pg->id, TypeMouvement::Conso, $centimes, Canal::Caisse));
            }
        }

        return $pg;
    }

    private function blocage(): BlocageNegatss
    {
        return app(BlocageNegatss::class);
    }

    public function test_un_compte_negatif_est_bloque_et_un_compte_positif_ne_bouge_pas(): void
    {
        $negatif = $this->pgAvecSolde(-500);
        $positif = $this->pgAvecSolde(1000);
        $zero = $this->pgAvecSolde(0);

        $this->assertSame([$negatif->id], $this->blocage()->appliquer());

        $this->assertSame(EtatCompte::Bloque, $negatif->fresh()->etat);
        $this->assertSame(BlocageNegatss::MOTIF, $negatif->fresh()->motif_etat);
        $this->assertSame(EtatCompte::Actif, $positif->fresh()->etat);
        $this->assertSame(EtatCompte::Actif, $zero->fresh()->etat);
        $this->assertTrue(Historique::query()->where('action', 'compte.etat')->exists());
    }

    public function test_un_negatif_dans_l_entite_mp_bloque_aussi(): void
    {
        $pg = $this->pgAvecSolde(2000, -300);

        $this->assertSame([$pg->id], $this->blocage()->appliquer());
    }

    public function test_un_compte_qui_a_recharge_avant_l_heure_n_est_jamais_bloque(): void
    {
        $pg = $this->pgAvecSolde(-500);
        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, 1000, Canal::Prestataire));

        $this->assertSame([], $this->blocage()->appliquer());
        $this->assertSame(EtatCompte::Actif, $pg->fresh()->etat);
    }

    public function test_le_compte_est_debloque_des_que_le_solde_n_est_plus_negatif(): void
    {
        $pg = $this->pgAvecSolde(-500);
        $this->blocage()->appliquer();

        $this->assertSame([], $this->blocage()->lever(), 'Toujours négatif : reste bloqué.');

        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, 500, Canal::Prestataire));

        $this->assertSame([$pg->id], $this->blocage()->lever());
        $this->assertSame(EtatCompte::Actif, $pg->fresh()->etat);
        $this->assertNull($pg->fresh()->motif_etat);
    }

    public function test_un_zk_pose_a_la_main_n_est_jamais_leve_automatiquement(): void
    {
        $pg = $this->pgAvecSolde(1000);
        app(GestionComptes::class)->changerEtat($pg, EtatCompte::Bloque, 'Perte de la carte', null);

        $this->assertSame([], $this->blocage()->lever());
        $this->assertSame(EtatCompte::Bloque, $pg->fresh()->etat);
    }

    public function test_les_comptes_deja_bloques_ou_desactives_ne_sont_pas_touches(): void
    {
        $pg = $this->pgAvecSolde(-500);
        app(GestionComptes::class)->changerEtat($pg, EtatCompte::Desactive, 'Départ', null);

        $this->assertSame([], $this->blocage()->appliquer());
        $this->assertSame(EtatCompte::Desactive, $pg->fresh()->etat);
    }

    public function test_la_commande_n_agit_qu_a_l_heure_de_coupure_reglable(): void
    {
        $pg = $this->pgAvecSolde(-500);

        Carbon::setTestNow(Carbon::parse('2026-12-14 20:30:00', 'Europe/Paris'));
        $this->artisan('mytbk:bloquer-negatss')->assertSuccessful();
        $this->assertSame(EtatCompte::Actif, $pg->fresh()->etat, 'À 20 h : trop tôt.');

        Carbon::setTestNow(Carbon::parse('2026-12-15 03:00:00', 'Europe/Paris'));
        $this->artisan('mytbk:bloquer-negatss')->assertSuccessful();
        $this->assertSame(EtatCompte::Bloque, $pg->fresh()->etat, 'À 3 h : bloqué.');

        $this->artisan('mytbk:lever-blocages-negatss')->assertSuccessful();
        $this->assertSame(EtatCompte::Bloque, $pg->fresh()->etat);
    }

    public function test_l_heure_de_coupure_se_regle(): void
    {
        $pg = $this->pgAvecSolde(-500);
        Reglages::definir('argent.heure_blocage_negatss', 5, null);

        Carbon::setTestNow(Carbon::parse('2026-12-15 03:00:00', 'Europe/Paris'));
        $this->artisan('mytbk:bloquer-negatss')->assertSuccessful();
        $this->assertSame(EtatCompte::Actif, $pg->fresh()->etat);

        Carbon::setTestNow(Carbon::parse('2026-12-15 05:10:00', 'Europe/Paris'));
        $this->artisan('mytbk:bloquer-negatss')->assertSuccessful();
        $this->assertSame(EtatCompte::Bloque, $pg->fresh()->etat);
    }

    public function test_l_option_maintenant_force_le_blocage(): void
    {
        $pg = $this->pgAvecSolde(-500);
        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00:00', 'Europe/Paris'));

        $this->artisan('mytbk:bloquer-negatss', ['--maintenant' => true])->assertSuccessful();

        $this->assertSame(EtatCompte::Bloque, $pg->fresh()->etat);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_le_pg_est_prevenu_du_blocage_puis_du_deblocage(): void
    {
        $negatif = $this->pgAvecSolde(-500);
        $this->blocage()->appliquer();
        $this->assertSame(['Compte bloqué (ZK)'], $negatif->fresh()->notifications()->pluck('data')->pluck('titre')->all());

        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $negatif->id, TypeMouvement::RechargeCb, 1000, Canal::Prestataire));
        $this->blocage()->leverPour($negatif);

        $this->assertContains('Compte débloqué', $negatif->fresh()->notifications()->pluck('data')->pluck('titre')->all());
    }
}
