<?php

namespace Tests\Feature\Amphis;

use App\Domaines\Amphis\AmphiRefuse;
use App\Domaines\Amphis\DepotsPdf;
use App\Domaines\Amphis\StatutReservation;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Reglages\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Réserver un créneau : les règles de la plage, des durées, des chevauchements. */
class ReservationTest extends TestCase
{
    use AvecAmphis, RefreshDatabase;

    private Pg $pg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->decorAmphis();
        $this->pg = Pg::factory()->create();
    }

    public function test_un_pg_reserve_un_creneau_dans_une_plage_ouverte(): void
    {
        $r = $this->reserver($this->pg, 30, 20, 'Le robot trieur');

        $this->assertSame(StatutReservation::EnAttente, $r->statut);
        $this->assertSame('2026-12-15 13:30:00', $r->debut->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-15 13:50:00', $r->fin->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('Le robot trieur', $r->titre);
        $this->assertDatabaseHas('historique', ['action' => 'amphi.reservee', 'auteur_pg_id' => $this->pg->id]);
    }

    public function test_un_creneau_qui_chevauche_est_refuse_et_un_creneau_voisin_est_accepte(): void
    {
        $this->reserver($this->pg, 30, 20);
        $autre = Pg::factory()->create();

        foreach ([[20, 15], [40, 15], [30, 5], [45, 15]] as [$decalage, $minutes]) {
            // 13:20 à 13:35, 13:40 à 13:55, 13:30 à 13:35 : tous touchent 13:30 à 13:50 ; 13:45 aussi.
            try {
                $this->reserver($autre, $decalage, $minutes);
                $this->fail("Le créneau +$decalage ($minutes min) aurait dû être refusé.");
            } catch (AmphiRefuse $e) {
                $this->assertStringContainsString('plus libre', $e->getMessage());
            }
        }

        $voisin = $this->reserver($autre, 50, 10);   // 13:50 à 14:00, juste après
        $this->assertSame(StatutReservation::EnAttente, $voisin->statut);
    }

    public function test_hors_de_la_plage_rien_n_est_reservable(): void
    {
        $avant = fn () => $this->amphis->reserver($this->pg, $this->plage, Carbon::parse('2026-12-15 12:55:00'), 15, 'Trop tôt');
        $apres = fn () => $this->amphis->reserver($this->pg, $this->plage, Carbon::parse('2026-12-15 15:50:00'), 15, 'Trop tard');
        $finOk = fn () => $this->amphis->reserver($this->pg, $this->plage, Carbon::parse('2026-12-15 15:45:00'), 15, 'Juste à la fin');

        foreach ([$avant, $apres] as $essai) {
            try {
                $essai();
                $this->fail('Créneau hors plage accepté.');
            } catch (AmphiRefuse $e) {
                $this->assertStringContainsString('en dehors de la plage', $e->getMessage());
            }
        }
        $this->assertSame('2026-12-15 16:00:00', $finOk()->fin->utc()->format('Y-m-d H:i:s'));
    }

    public function test_la_duree_doit_etre_entre_le_minimum_et_le_maximum_par_pas(): void
    {
        foreach ([4, 12, 31, 35] as $minutes) {
            try {
                $this->reserver($this->pg, 0, $minutes);
                $this->fail("$minutes minutes aurait dû être refusé.");
            } catch (AmphiRefuse $e) {
                $this->assertStringContainsString('5 à 30 minutes', $e->getMessage());
            }
        }

        $this->assertSame(5, $this->reserver($this->pg, 0, 5)->minutes());
    }

    public function test_les_durees_et_le_pas_sont_des_reglages(): void
    {
        Reglages::definir('amphis.duree_max_minutes', 60, null);
        Reglages::definir('amphis.pas_minutes', 10, null);

        $this->assertSame(60, $this->reserver($this->pg, 0, 60)->minutes());

        $autre = Pg::factory()->create();
        $this->expectException(AmphiRefuse::class);
        $this->reserver($autre, 60, 15);   // 15 n'est pas un multiple de 10
    }

    public function test_un_pg_n_a_qu_un_creneau_par_plage_par_defaut_et_c_est_un_reglage(): void
    {
        $this->reserver($this->pg, 0, 15);

        try {
            $this->reserver($this->pg, 60, 15);
            $this->fail('Deuxième créneau accepté.');
        } catch (AmphiRefuse $e) {
            $this->assertStringContainsString('déjà un créneau', $e->getMessage());
        }

        Reglages::definir('amphis.creneaux_par_personne', 2, null);
        $this->assertSame(StatutReservation::EnAttente, $this->reserver($this->pg, 60, 15)->statut);
    }

    public function test_un_creneau_annule_ne_compte_plus_dans_la_limite_et_se_reprend(): void
    {
        $r = $this->reserver($this->pg, 0, 15);
        $this->amphis->annuler($this->pg, $r);

        $this->assertSame(StatutReservation::Annulee, $r->fresh()->statut);
        $autre = $this->reserver(Pg::factory()->create(), 0, 15);   // le créneau est de nouveau libre
        $this->assertSame(StatutReservation::EnAttente, $autre->statut);
        $this->assertSame(StatutReservation::EnAttente, $this->reserver($this->pg, 60, 15)->statut);
    }

    public function test_on_ne_reserve_pas_un_creneau_deja_commence(): void
    {
        Carbon::setTestNow('2026-12-15 13:40:00');

        $this->expectException(AmphiRefuse::class);
        $this->expectExceptionMessage('déjà commencé');
        $this->reserver($this->pg, 30, 15);   // 13:30, il est 13:40
    }

    public function test_plage_annulee_ou_amphi_archive_ne_se_reservent_pas(): void
    {
        $this->amphis->archiver($this->gestionnaire, $this->amphi, true);
        try {
            $this->reserver($this->pg);
            $this->fail('Amphi archivé réservé.');
        } catch (AmphiRefuse $e) {
            $this->assertStringContainsString('archivé', $e->getMessage());
        }

        $this->amphis->archiver($this->gestionnaire, $this->amphi, false);
        $this->amphis->annulerPlage($this->gestionnaire, $this->plage, 'Amphi en travaux');
        $this->expectExceptionMessage('plage est annulée');
        $this->reserver($this->pg);
    }

    public function test_le_titre_est_obligatoire_mais_pas_la_description(): void
    {
        try {
            $this->amphis->reserver($this->pg, $this->plage, Carbon::parse('2026-12-15 13:00:00'), 15, ' x ');
            $this->fail('Titre trop court accepté.');
        } catch (AmphiRefuse $e) {
            $this->assertStringContainsString('titre', $e->getMessage());
        }

        $r = $this->amphis->reserver($this->pg, $this->plage, Carbon::parse('2026-12-15 13:00:00'), 15, 'Un titre', '   ');
        $this->assertNull($r->description);
    }

    public function test_les_departs_possibles_sautent_les_creneaux_pris_et_respectent_le_pas(): void
    {
        $this->reserver($this->pg, 0, 30);   // 13:00 à 13:30

        $departs = collect($this->amphis->departsPossibles($this->plage));

        $this->assertNull($departs->first(fn ($d) => $d['debut']->utc()->format('H:i') === '13:25'));
        $premier = $departs->first();
        $this->assertSame('13:30', $premier['debut']->utc()->format('H:i'));
        $this->assertSame(30, $premier['minutes']);   // plafonné à la durée maximale
        $dernier = $departs->last();
        $this->assertSame('15:55', $dernier['debut']->utc()->format('H:i'));
        $this->assertSame(5, $dernier['minutes']);   // il ne reste que 5 minutes avant la fin
    }

    public function test_les_departs_possibles_s_arretent_devant_le_creneau_suivant(): void
    {
        $this->reserver($this->pg, 60, 15);   // 14:00 à 14:15

        $depart = collect($this->amphis->departsPossibles($this->plage))->first(fn ($d) => $d['debut']->utc()->format('H:i') === '13:50');

        $this->assertSame(10, $depart['minutes']);
    }

    public function test_les_trous_montrent_ce_qui_reste_libre_et_ecartent_le_passe(): void
    {
        $this->reserver($this->pg, 30, 30);   // 13:30 à 14:00
        Carbon::setTestNow('2026-12-15 13:12:00');

        $trous = $this->amphis->trous($this->plage->fresh('reservations'));

        $this->assertCount(2, $trous);
        $this->assertSame('13:15', $trous[0]['debut']->utc()->format('H:i'));   // aligné sur le pas, après « maintenant »
        $this->assertSame('13:30', $trous[0]['fin']->utc()->format('H:i'));
        $this->assertSame('14:00', $trous[1]['debut']->utc()->format('H:i'));
        $this->assertSame('16:00', $trous[1]['fin']->utc()->format('H:i'));
    }

    public function test_le_pg_modifie_son_titre_jusqu_au_debut_de_la_plage_puis_plus(): void
    {
        $r = $this->reserver($this->pg);
        $this->amphis->modifier($this->pg, $r, 'Nouveau titre', 'Nouvelle description');
        $this->assertSame('Nouveau titre', $r->fresh()->titre);

        Carbon::setTestNow('2026-12-15 13:01:00');
        $this->expectException(AmphiRefuse::class);
        $this->amphis->modifier($this->pg, $r->fresh(), 'Trop tard', null);
    }

    public function test_un_autre_pg_ne_modifie_ni_n_annule_la_reservation_d_un_autre(): void
    {
        $r = $this->reserver($this->pg);
        $autre = Pg::factory()->create();

        try {
            $this->amphis->modifier($autre, $r, 'Pirate', null);
            $this->fail('Modification par un autre PG acceptée.');
        } catch (AmphiRefuse) {
        }
        try {
            $this->amphis->annuler($autre, $r, 'Pirate');
            $this->fail('Annulation par un autre PG acceptée.');
        } catch (AmphiRefuse) {
        }
        $this->assertSame(StatutReservation::EnAttente, $r->fresh()->statut);
    }

    public function test_le_pg_annule_jusqu_au_debut_de_la_plage_et_son_pdf_est_efface(): void
    {
        $r = $this->reserver($this->pg);
        app(DepotsPdf::class)->deposer($this->pg, $r, $this->pdf());
        $chemin = $r->fresh()->fichier_chemin;
        Storage::disk('local')->assertExists($chemin);

        $this->amphis->annuler($this->pg, $r->fresh());

        $this->assertSame(StatutReservation::Annulee, $r->fresh()->statut);
        $this->assertNull($r->fresh()->fichier_chemin);
        Storage::disk('local')->assertMissing($chemin);
    }

    public function test_apres_le_debut_de_la_plage_seul_le_gestionnaire_annule(): void
    {
        $r = $this->reserver($this->pg, 60);
        Carbon::setTestNow('2026-12-15 13:05:00');

        try {
            $this->amphis->annuler($this->pg, $r);
            $this->fail('Annulation tardive acceptée.');
        } catch (AmphiRefuse $e) {
            $this->assertStringContainsString('gestionnaire', $e->getMessage());
        }

        $this->amphis->annuler($this->gestionnaire, $r, 'Désistement signalé par téléphone');
        $this->assertSame(StatutReservation::Annulee, $r->fresh()->statut);
    }

    public function test_le_delai_d_annulation_est_un_reglage(): void
    {
        $r = $this->reserver($this->pg);
        Reglages::definir('amphis.annulation_minutes_avant', 120, null);
        Carbon::setTestNow('2026-12-15 11:30:00');   // 90 minutes avant la plage

        $this->expectException(AmphiRefuse::class);
        $this->amphis->annuler($this->pg, $r);
    }

    public function test_les_creneaux_ne_se_chevauchent_jamais_meme_en_base(): void
    {
        $this->reserver($this->pg, 0, 30);
        $this->reserver(Pg::factory()->create(), 30, 30);
        $this->reserver(Pg::factory()->create(), 60, 30);

        $creneaux = DB::table('reservations_amphi')->orderBy('debut')->get(['debut', 'fin']);
        foreach ($creneaux as $i => $c) {
            if ($i > 0) {
                $this->assertGreaterThanOrEqual($creneaux[$i - 1]->fin, $c->debut);
            }
        }
    }
}
