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
use App\Domaines\Argent\Solde;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Historique\Historique;
use App\Domaines\Reglages\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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

        $this->assertTrue($negatif->fresh()->estZk(Entite::Asso));
        $this->assertSame(BlocageNegatss::MOTIF, $negatif->fresh()->motifZk(Entite::Asso));
        $this->assertFalse($positif->fresh()->estZk(Entite::Asso));
        $this->assertFalse($zero->fresh()->estZk(Entite::Asso));
        $this->assertTrue(Historique::query()->where('action', 'compte.zk')->exists());
    }

    public function test_un_negatif_mp_ne_bloque_que_le_compte_mp(): void
    {
        $pg = $this->pgAvecSolde(2000, -300);

        $this->assertSame([$pg->id], $this->blocage()->appliquer());

        $this->assertTrue($pg->fresh()->estZk(Entite::Mp));
        $this->assertFalse($pg->fresh()->estZk(Entite::Asso));
    }

    public function test_recharger_un_compte_ne_debloque_que_celui_la(): void
    {
        $pg = $this->pgAvecSolde(-500, -300);
        $this->assertSame([$pg->id, $pg->id], $this->blocage()->appliquer());

        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, 500, Canal::Prestataire));
        $this->assertTrue($this->blocage()->leverPour($pg));

        $this->assertFalse($pg->fresh()->estZk(Entite::Asso));
        $this->assertTrue($pg->fresh()->estZk(Entite::Mp));
    }

    public function test_la_migration_reprend_les_blocages_d_avant(): void
    {
        $main = $this->pgAvecSolde(1000);
        $auto = $this->pgAvecSolde(-500, 200);
        $libre = $this->pgAvecSolde(0);
        DB::table('pg')->where('id', $main->id)->update(['etat' => 'bloque', 'motif_etat' => 'Perte']);
        DB::table('pg')->where('id', $auto->id)->update(['etat' => 'bloque', 'motif_etat' => BlocageNegatss::MOTIF]);

        (require database_path('migrations/2026_12_28_300001_separer_les_zk_asso_et_mp.php'))->reprendreLesBlocages();

        [$main, $auto, $libre] = [$main->fresh(), $auto->fresh(), $libre->fresh()];
        $this->assertSame([EtatCompte::Actif, null], [$main->etat, $main->motif_etat]);
        $this->assertSame(['Perte', 'Perte'], [$main->motifZk(Entite::Asso), $main->motifZk(Entite::Mp)]);
        $this->assertSame(Entite::cases(), $main->comptesZk(), 'Un ZK à la main reste sur les deux comptes.');
        $this->assertSame([Entite::Asso], $auto->comptesZk(), 'Un blocage automatique reste sur le compte négatif.');
        $this->assertSame(BlocageNegatss::MOTIF, $auto->motifZk(Entite::Asso));
        $this->assertSame([], $libre->comptesZk());
    }

    public function test_un_compte_qui_a_recharge_avant_l_heure_n_est_jamais_bloque(): void
    {
        $pg = $this->pgAvecSolde(-500);
        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, 1000, Canal::Prestataire));

        $this->assertSame([], $this->blocage()->appliquer());
        $this->assertFalse($pg->fresh()->estZk(Entite::Asso));
    }

    public function test_le_compte_est_debloque_des_que_le_solde_n_est_plus_negatif(): void
    {
        $pg = $this->pgAvecSolde(-500);
        $this->blocage()->appliquer();

        $this->assertSame([], $this->blocage()->lever(), 'Toujours négatif : reste bloqué.');

        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, 500, Canal::Prestataire));

        $this->assertSame([$pg->id], $this->blocage()->lever());
        $this->assertFalse($pg->fresh()->estZk(Entite::Asso));
        $this->assertNull($pg->fresh()->motifZk(Entite::Asso));
    }

    public function test_un_zk_pose_a_la_main_n_est_jamais_leve_automatiquement(): void
    {
        $pg = $this->pgAvecSolde(1000);
        app(GestionComptes::class)->changerZk($pg, Entite::Asso, true, 'Perte de la carte', null);

        $this->assertSame([], $this->blocage()->lever());
        $this->assertTrue($pg->fresh()->estZk(Entite::Asso));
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
        $this->assertFalse($pg->fresh()->estZk(Entite::Asso), 'À 20 h : trop tôt.');

        Carbon::setTestNow(Carbon::parse('2026-12-15 03:00:00', 'Europe/Paris'));
        $this->artisan('mytbk:bloquer-negatss')->assertSuccessful();
        $this->assertTrue($pg->fresh()->estZk(Entite::Asso), 'À 3 h : bloqué.');

        $this->artisan('mytbk:lever-blocages-negatss')->assertSuccessful();
        $this->assertTrue($pg->fresh()->estZk(Entite::Asso));
    }

    public function test_l_heure_de_coupure_se_regle(): void
    {
        $pg = $this->pgAvecSolde(-500);
        Reglages::definir('argent.heure_blocage_negatss', 5, null);

        Carbon::setTestNow(Carbon::parse('2026-12-15 03:00:00', 'Europe/Paris'));
        $this->artisan('mytbk:bloquer-negatss')->assertSuccessful();
        $this->assertFalse($pg->fresh()->estZk(Entite::Asso));

        Carbon::setTestNow(Carbon::parse('2026-12-15 05:10:00', 'Europe/Paris'));
        $this->artisan('mytbk:bloquer-negatss')->assertSuccessful();
        $this->assertTrue($pg->fresh()->estZk(Entite::Asso));
    }

    public function test_l_option_maintenant_force_le_blocage(): void
    {
        $pg = $this->pgAvecSolde(-500);
        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00:00', 'Europe/Paris'));

        $this->artisan('mytbk:bloquer-negatss', ['--maintenant' => true])->assertSuccessful();

        $this->assertTrue($pg->fresh()->estZk(Entite::Asso));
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
        $this->assertSame(['Ton compte Asso est bloqué (ZK)'], $negatif->fresh()->notifications()->pluck('data')->pluck('titre')->all());

        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $negatif->id, TypeMouvement::RechargeCb, 1000, Canal::Prestataire));
        $this->blocage()->leverPour($negatif);

        $this->assertContains('Ton compte Asso est débloqué', $negatif->fresh()->notifications()->pluck('data')->pluck('titre')->all());
    }

    public function test_plus_de_mille_comptes_negatifs_se_bloquent_et_se_debloquent_ensemble(): void
    {
        foreach (array_chunk(range(1, 1100), 100) as $lot) {
            Pg::insert(array_map(fn (int $i) => ['email' => "negatif$i@example.test", 'nom' => "Nom$i", 'prenom' => 'Test', 'etat' => EtatCompte::Actif->value], $lot));
            Solde::de(Entite::Asso)->insert(Pg::whereIn('email', array_map(fn (int $i) => "negatif$i@example.test", $lot))->pluck('id')
                ->map(fn (int $id) => ['pg_id' => $id, 'solde_centimes' => -100])->all());
        }

        $this->assertCount(1100, $this->blocage()->appliquer());

        Solde::de(Entite::Asso)->update(['solde_centimes' => 0]);
        $this->assertCount(1100, $this->blocage()->lever());
    }

    public function test_un_report_ne_bloque_personne_avant_son_jour_puis_le_blocage_reprend_seul(): void
    {
        $negatif = $this->pgAvecSolde(-500);
        Reglages::definir('argent.blocage_negatss_des_le', '2027-01-05', null);

        // 3 h à Paris, les nuits d'avant le report : rien.
        foreach (['2027-01-01 02:00', '2027-01-04 02:00'] as $utc) {
            Carbon::setTestNow(Carbon::parse($utc, 'UTC'));
            $this->artisan('mytbk:bloquer-negatss')->assertSuccessful();
            $this->assertFalse($negatif->fresh()->estZk(Entite::Asso));
            $this->assertSame('3 h le 05/01', $this->blocage()->echeance());
        }

        Carbon::setTestNow(Carbon::parse('2027-01-05 02:00', 'UTC'));
        $this->assertSame('3 h', $this->blocage()->echeance());
        $this->artisan('mytbk:bloquer-negatss')->assertSuccessful();
        $this->assertTrue($negatif->fresh()->estZk(Entite::Asso));
    }
}
