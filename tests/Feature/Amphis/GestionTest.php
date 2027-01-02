<?php

namespace Tests\Feature\Amphis;

use App\Domaines\Amphis\Amphi;
use App\Domaines\Amphis\AmphiRefuse;
use App\Domaines\Amphis\DepotsPdf;
use App\Domaines\Amphis\DroitsAmphis;
use App\Domaines\Amphis\ReservationNotification;
use App\Domaines\Amphis\StatutReservation;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\MembreRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Le gestionnaire d'amphi : droits, plages, confirmer, déplacer, annuler, rétablir. */
class GestionTest extends TestCase
{
    use AvecAmphis, RefreshDatabase;

    private Pg $pg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->decorAmphis();
        $this->pg = Pg::factory()->create(['email' => 'pg@example.test']);
    }

    public function test_seul_le_gestionnaire_du_role_de_l_amphi_ou_un_admin_gere_l_amphi(): void
    {
        $droits = app(DroitsAmphis::class);

        $this->assertTrue($droits->peutGerer($this->gestionnaire, $this->amphi));
        $this->assertTrue($droits->peutGerer($this->adminIresam(), $this->amphi));
        $this->assertFalse($droits->peutGerer($this->pg, $this->amphi));
        // Gestionnaire d'un autre rôle : la permission seule ne suffit pas, il faut le rôle de l'amphi.
        $this->assertFalse($droits->peutGerer($this->autreGestionnaire(), $this->amphi));
    }

    public function test_les_droits_d_amphi_sont_lus_une_fois_et_un_role_retire_vaut_tout_de_suite(): void
    {
        $droits = app(DroitsAmphis::class);

        DB::enableQueryLog();
        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue($droits->peutGerer($this->gestionnaire, $this->amphi));
        }
        $lectures = array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $q) => str_contains($q, 'membres_role'));
        $this->assertLessThanOrEqual(1, count($lectures));

        MembreRole::where('pg_id', $this->gestionnaire->id)->firstOrFail()->delete();
        $this->assertFalse($droits->peutGerer($this->gestionnaire, $this->amphi));
    }

    public function test_un_amphi_sans_role_n_est_gere_que_par_les_admins(): void
    {
        $libre = Amphi::create(['nom' => 'Amphi libre', 'actif' => true]);

        $this->assertFalse(app(DroitsAmphis::class)->peutGerer($this->gestionnaire, $libre));
        $this->assertTrue(app(DroitsAmphis::class)->peutGerer($this->adminIresam(), $libre));
    }

    public function test_un_pg_sans_droit_ne_peut_ni_ouvrir_une_plage_ni_confirmer(): void
    {
        $r = $this->reserver($this->pg);

        try {
            $this->amphis->ouvrirPlage($this->pg, $this->amphi, Carbon::parse('2026-12-16 08:00:00'), Carbon::parse('2026-12-16 10:00:00'));
            $this->fail('Plage ouverte sans droit.');
        } catch (AmphiRefuse) {
        }
        try {
            $this->amphis->confirmer($this->pg, $r);
            $this->fail('Confirmation sans droit.');
        } catch (AmphiRefuse) {
        }
        $this->assertSame(StatutReservation::EnAttente, $r->fresh()->statut);
    }

    public function test_ouvrir_une_plage_controle_les_heures_et_les_chevauchements(): void
    {
        $essais = [
            'fin avant le début' => ['2026-12-16 10:00:00', '2026-12-16 08:00:00', 'finir après'],
            'plus courte qu’un créneau' => ['2026-12-16 08:00:00', '2026-12-16 08:03:00', 'plus courte'],
            'déjà passée' => ['2026-12-13 08:00:00', '2026-12-13 10:00:00', 'déjà passée'],
            'chevauche la plage existante' => ['2026-12-15 15:00:00', '2026-12-15 18:00:00', 'autre plage'],
        ];

        foreach ($essais as $nom => [$debut, $fin, $message]) {
            try {
                $this->amphis->ouvrirPlage($this->gestionnaire, $this->amphi, Carbon::parse($debut), Carbon::parse($fin));
                $this->fail("« $nom » aurait dû être refusée.");
            } catch (AmphiRefuse $e) {
                $this->assertStringContainsString($message, $e->getMessage(), $nom);
            }
        }

        // Juste après la première plage : accepté.
        $suite = $this->amphis->ouvrirPlage($this->gestionnaire, $this->amphi, Carbon::parse('2026-12-15 16:00:00'), Carbon::parse('2026-12-15 18:00:00'), 'Suite');
        $this->assertSame('Suite', $suite->titre);
    }

    public function test_confirmer_previent_la_personne(): void
    {
        Notification::fake();
        $r = $this->reserver($this->pg);

        $this->amphis->confirmer($this->gestionnaire, $r);

        $this->assertSame(StatutReservation::Confirmee, $r->fresh()->statut);
        Notification::assertSentTo($this->pg, ReservationNotification::class, fn ($n) => str_contains($n->phrase, 'est confirmée') && str_contains($n->phrase, 'mardi 15 décembre à 14:00'));
    }

    public function test_deplacer_sur_un_creneau_libre_de_la_meme_plage(): void
    {
        Notification::fake();
        $r = $this->reserver($this->pg, 0, 15);

        $this->amphis->deplacer($this->gestionnaire, $r, $this->plage, Carbon::parse('2026-12-15 14:00:00'), 20, 'Un autre passage est prioritaire');

        $r = $r->fresh();
        $this->assertSame(StatutReservation::Deplacee, $r->statut);
        $this->assertSame('2026-12-15 14:00:00', $r->debut->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(20, $r->minutes());
        $this->assertSame('Un autre passage est prioritaire', $r->motif);
        Notification::assertSentTo($this->pg, ReservationNotification::class, fn ($n) => str_contains($n->phrase, 'déplacée') && str_contains($n->phrase, '15:00'));
    }

    public function test_deplacer_sur_un_creneau_pris_est_refuse_mais_pas_sur_son_propre_creneau(): void
    {
        $r = $this->reserver($this->pg, 0, 30);
        $this->reserver(Pg::factory()->create(), 30, 30);

        try {
            $this->amphis->deplacer($this->gestionnaire, $r, $this->plage, Carbon::parse('2026-12-15 13:20:00'), 30);
            $this->fail('Déplacement sur un créneau pris accepté.');
        } catch (AmphiRefuse $e) {
            $this->assertStringContainsString('plus libre', $e->getMessage());
        }

        // Décaler un peu son propre créneau (qui se chevauche lui-même) est permis.
        $this->amphis->deplacer($this->gestionnaire, $r, $this->plage, Carbon::parse('2026-12-15 13:05:00'), 25);
        $this->assertSame('2026-12-15 13:05:00', $r->fresh()->debut->utc()->format('Y-m-d H:i:s'));
    }

    public function test_deplacer_vers_une_autre_plage_du_meme_amphi(): void
    {
        $r = $this->reserver($this->pg, 0, 15);
        $autre = $this->amphis->ouvrirPlage($this->gestionnaire, $this->amphi, Carbon::parse('2026-12-16 08:00:00'), Carbon::parse('2026-12-16 10:00:00'));

        $this->amphis->deplacer($this->gestionnaire, $r, $autre, Carbon::parse('2026-12-16 08:30:00'), 15);

        $this->assertSame($autre->id, $r->fresh()->plage_id);
    }

    public function test_un_gestionnaire_ne_deplace_pas_vers_l_amphi_d_un_autre_role(): void
    {
        $r = $this->reserver($this->pg, 0, 15);
        $autreGestionnaire = $this->autreGestionnaire();
        $roleAutre = $autreGestionnaire->appartenances()->first()->role;
        $amphiAutre = Amphi::create(['nom' => 'Amphi B', 'role_id' => $roleAutre->id, 'actif' => true]);
        $plageAutre = $this->amphis->ouvrirPlage($autreGestionnaire, $amphiAutre, Carbon::parse('2026-12-16 08:00:00'), Carbon::parse('2026-12-16 10:00:00'));

        $this->expectException(AmphiRefuse::class);
        $this->amphis->deplacer($this->gestionnaire, $r, $plageAutre, Carbon::parse('2026-12-16 08:30:00'), 15);
    }

    public function test_le_gestionnaire_annule_avec_une_raison_obligatoire_et_garde_le_pdf(): void
    {
        Notification::fake();
        $r = $this->reserver($this->pg);
        app(DepotsPdf::class)->deposer($this->pg, $r, $this->pdf());
        $chemin = $r->fresh()->fichier_chemin;

        try {
            $this->amphis->annuler($this->gestionnaire, $r->fresh(), '  ');
            $this->fail('Annulation sans raison acceptée.');
        } catch (AmphiRefuse $e) {
            $this->assertStringContainsString('pourquoi', $e->getMessage());
        }

        $this->amphis->annuler($this->gestionnaire, $r->fresh(), 'Amphi indisponible');

        $r = $r->fresh();
        $this->assertSame(StatutReservation::Annulee, $r->statut);
        $this->assertSame('Amphi indisponible', $r->motif);
        Storage::disk('local')->assertExists($chemin);   // gardé pour pouvoir rétablir, effacé à la purge
        Notification::assertSentTo($this->pg, ReservationNotification::class, fn ($n) => str_contains($n->phrase, 'Amphi indisponible'));
    }

    public function test_retablir_defait_l_annulation_si_le_creneau_est_libre(): void
    {
        $r = $this->reserver($this->pg, 0, 15);
        $this->amphis->annuler($this->gestionnaire, $r, 'Erreur de manipulation');

        $this->amphis->retablir($this->gestionnaire, $r->fresh());

        $this->assertSame(StatutReservation::EnAttente, $r->fresh()->statut);
        $this->assertNull($r->fresh()->motif);
    }

    public function test_retablir_est_refuse_si_quelqu_un_a_pris_le_creneau(): void
    {
        $r = $this->reserver($this->pg, 0, 15);
        $this->amphis->annuler($this->gestionnaire, $r, 'Désistement');
        $this->reserver(Pg::factory()->create(), 0, 15);

        $this->expectException(AmphiRefuse::class);
        $this->amphis->retablir($this->gestionnaire, $r->fresh());
    }

    public function test_annuler_la_plage_annule_tout_prevenir_chacun_et_se_defait(): void
    {
        Notification::fake();
        $autre = Pg::factory()->create(['email' => 'autre@example.test']);
        $a = $this->reserver($this->pg, 0, 15);
        $b = $this->reserver($autre, 30, 15);

        $this->assertSame(2, $this->amphis->annulerPlage($this->gestionnaire, $this->plage, 'Grève'));

        $this->assertNotNull($this->plage->fresh()->annulee_le);
        $this->assertSame(StatutReservation::Annulee, $a->fresh()->statut);
        $this->assertSame('Grève', $b->fresh()->motif);
        Notification::assertSentTo([$this->pg, $autre], ReservationNotification::class);

        $this->amphis->rouvrirPlage($this->gestionnaire, $this->plage->fresh());
        $this->assertNull($this->plage->fresh()->annulee_le);
        $this->assertSame(StatutReservation::Annulee, $a->fresh()->statut);   // les réservations se rétablissent une à une
        $this->amphis->retablir($this->gestionnaire, $a->fresh());
        $this->assertSame(StatutReservation::EnAttente, $a->fresh()->statut);
    }

    public function test_une_plage_annulee_ne_se_rouvre_pas_sur_une_autre_plage(): void
    {
        $this->amphis->annulerPlage($this->gestionnaire, $this->plage, 'Erreur');
        $this->amphis->ouvrirPlage($this->gestionnaire, $this->amphi, Carbon::parse('2026-12-15 13:00:00'), Carbon::parse('2026-12-15 16:00:00'), 'Remplaçante');

        $this->expectException(AmphiRefuse::class);
        $this->amphis->rouvrirPlage($this->gestionnaire, $this->plage->fresh());
    }

    public function test_un_mail_qui_ne_part_pas_ne_bloque_pas_la_confirmation(): void
    {
        $sansMail = Pg::factory()->create(['email' => null]);
        $r = $this->reserver($sansMail);

        $this->amphis->confirmer($this->gestionnaire, $r);

        $this->assertSame(StatutReservation::Confirmee, $r->fresh()->statut);
    }

    public function test_un_gestionnaire_cree_un_amphi_pour_son_role_seulement(): void
    {
        $amphi = $this->amphis->creerAmphi($this->gestionnaire, 'Amphi C', 'Annexe', $this->roleGestion->id);
        $this->assertSame($this->roleGestion->id, $amphi->role_id);

        foreach ([null, $this->autreGestionnaire()->appartenances()->first()->role_id] as $role) {
            try {
                $this->amphis->creerAmphi($this->gestionnaire, 'Amphi D', null, $role);
                $this->fail('Amphi créé hors de son rôle.');
            } catch (AmphiRefuse $e) {
                $this->assertStringContainsString('tes rôles', $e->getMessage());
            }
        }

        $this->expectException(AmphiRefuse::class);
        $this->expectExceptionMessage('déjà ce nom');
        $this->amphis->creerAmphi($this->gestionnaire, 'Amphi C', null, $this->roleGestion->id);
    }

    public function test_un_pg_sans_droit_ne_cree_pas_d_amphi_et_un_admin_choisit_le_role(): void
    {
        try {
            $this->amphis->creerAmphi($this->pg, 'Amphi pirate', null, $this->roleGestion->id);
            $this->fail('Amphi créé sans droit.');
        } catch (AmphiRefuse) {
        }

        $sansRole = $this->amphis->creerAmphi($this->adminIresam(), 'Amphi sans rôle', null, null);
        $this->assertNull($sansRole->role_id);
    }

    public function test_archiver_et_remettre_en_service_sont_notes(): void
    {
        $this->amphis->archiver($this->gestionnaire, $this->amphi, true);
        $this->assertFalse($this->amphi->fresh()->actif);
        $this->amphis->archiver($this->gestionnaire, $this->amphi, false);
        $this->assertTrue($this->amphi->fresh()->actif);

        $this->assertDatabaseHas('historique', ['action' => 'amphi.archive']);
        $this->assertDatabaseHas('historique', ['action' => 'amphi.remis_en_service']);
    }

    public function test_un_pg_sans_mail_apprend_aussi_que_sa_reservation_est_annulee(): void
    {
        Notification::fake();
        $sansMail = Pg::factory()->create(['email' => null]);
        $reservation = $this->reserver($sansMail);

        $this->amphis->annuler($this->gestionnaire, $reservation, 'Travaux');

        Notification::assertSentTo($sansMail, ReservationNotification::class);
    }

    public function test_reporter_une_plage_decale_les_creneaux_et_previent(): void
    {
        Notification::fake();
        $r = $this->reserver($this->pg, 30, 15);
        $this->amphis->confirmer($this->gestionnaire, $r);
        $annulee = $this->reserver(Pg::factory()->create(), 60, 15);
        $this->amphis->annuler($this->gestionnaire, $annulee, 'Désistement');
        $this->plage->update(['prevenus_le' => now()]);

        $n = $this->amphis->modifierPlage($this->gestionnaire, $this->plage, $this->amphi, Carbon::parse('2026-12-17 08:00:00'), Carbon::parse('2026-12-17 11:00:00'), 'Soutenances', true, 'Amphi pris');

        $this->assertSame(1, $n);
        $r = $r->fresh();
        $this->assertSame('2026-12-17 08:30:00', $r->debut->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(15, $r->minutes());
        $this->assertSame(StatutReservation::Confirmee, $r->statut);
        $this->assertNull($this->plage->fresh()->prevenus_le);
        $this->assertDatabaseHas('historique', ['action' => 'amphi.plage_modifiee']);
        Notification::assertSentTo($this->pg, ReservationNotification::class, fn ($notif) => str_contains($notif->phrase, 'jeudi 17 décembre à 09:30') && str_contains($notif->phrase, 'Amphi pris'));
        // La réservation annulée a suivi : elle reste rétablissable.
        $this->amphis->retablir($this->gestionnaire, $annulee->fresh());
        $this->assertSame('2026-12-17 09:00:00', $annulee->fresh()->debut->utc()->format('Y-m-d H:i:s'));
    }

    public function test_changer_d_amphi_previent_du_nouveau_lieu_sans_toucher_aux_heures(): void
    {
        Notification::fake();
        $r = $this->reserver($this->pg);
        $autre = Amphi::create(['nom' => 'Amphi B', 'lieu' => 'Annexe', 'role_id' => $this->roleGestion->id, 'actif' => true]);

        $this->amphis->modifierPlage($this->gestionnaire, $this->plage, $autre, $this->plage->debut, $this->plage->fin, 'Soutenances');

        $this->assertSame($autre->id, $this->plage->fresh()->amphi_id);
        $this->assertTrue($r->fresh()->debut->equalTo($r->debut));
        Notification::assertSentTo($this->pg, ReservationNotification::class, fn ($n) => str_contains($n->phrase, 'Amphi B (Annexe) au lieu de Amphi A'));
    }

    public function test_changer_le_titre_ou_elargir_sans_decaler_ne_previent_personne(): void
    {
        Notification::fake();
        $r = $this->reserver($this->pg);

        $n = $this->amphis->modifierPlage($this->gestionnaire, $this->plage, $this->amphi, Carbon::parse('2026-12-15 12:00:00'), Carbon::parse('2026-12-15 17:00:00'), 'Oraux', false);

        $this->assertSame(0, $n);
        $this->assertSame('Oraux', $this->plage->fresh()->titre);
        $this->assertTrue($r->fresh()->debut->equalTo($r->debut));
        Notification::assertNothingSent();
    }

    public function test_modifier_une_plage_est_refuse_si_un_creneau_ne_tient_pas_ou_si_l_amphi_est_pris(): void
    {
        $r = $this->reserver($this->pg, 60, 30);
        $autre = Amphi::create(['nom' => 'Amphi B', 'role_id' => $this->roleGestion->id, 'actif' => true]);
        $this->amphis->ouvrirPlage($this->gestionnaire, $autre, Carbon::parse('2026-12-15 12:00:00'), Carbon::parse('2026-12-15 14:00:00'));

        $essais = [
            'trop courte' => [$this->amphi, '2026-12-15 13:00:00', '2026-12-15 14:00:00', 'ne tiennent pas'],
            'amphi déjà pris' => [$autre, '2026-12-15 13:00:00', '2026-12-15 16:00:00', 'autre plage'],
            'dans le passé' => [$this->amphi, '2026-12-13 13:00:00', '2026-12-13 16:00:00', 'passé'],
        ];
        foreach ($essais as $nom => [$amphi, $debut, $fin, $message]) {
            try {
                $this->amphis->modifierPlage($this->gestionnaire, $this->plage->fresh(), $amphi, Carbon::parse($debut), Carbon::parse($fin));
                $this->fail("« $nom » aurait dû être refusée.");
            } catch (AmphiRefuse $e) {
                $this->assertStringContainsString($message, $e->getMessage(), $nom);
            }
        }

        $this->assertSame($this->amphi->id, $this->plage->fresh()->amphi_id);
        $this->assertTrue($r->fresh()->debut->equalTo($r->debut));
    }

    public function test_seul_le_gestionnaire_des_deux_amphis_modifie_la_plage(): void
    {
        $amphiAutre = Amphi::create(['nom' => 'Amphi B', 'actif' => true]);

        foreach ([[$this->pg, $this->amphi], [$this->gestionnaire, $amphiAutre]] as [$auteur, $amphi]) {
            try {
                $this->amphis->modifierPlage($auteur, $this->plage->fresh(), $amphi, $this->plage->debut, $this->plage->fin);
                $this->fail('Plage modifiée sans droit.');
            } catch (AmphiRefuse $e) {
                $this->assertStringContainsString('ne gères pas', $e->getMessage());
            }
        }
    }
}
