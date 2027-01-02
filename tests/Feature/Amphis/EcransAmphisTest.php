<?php

namespace Tests\Feature\Amphis;

use App\Domaines\Amphis\DepotsPdf;
use App\Domaines\Amphis\Horloge;
use App\Domaines\Amphis\PlageAmphi;
use App\Domaines\Amphis\ReservationAmphi;
use App\Domaines\Amphis\StatutReservation;
use App\Domaines\Annuaire\Pg;
use App\Livewire\Amphis\Calendrier;
use App\Livewire\Amphis\Gestion;
use App\Livewire\Amphis\GestionPlage;
use App\Livewire\Amphis\MesReservations;
use App\Livewire\Amphis\Projection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Les écrans et les téléchargements d'amphi, vus par un PG, un gestionnaire et un intrus. */
class EcransAmphisTest extends TestCase
{
    use AvecAmphis, RefreshDatabase;

    private Pg $pg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->decorAmphis();
        $this->pg = Pg::factory()->create();
    }

    // --- Calendrier ----------------------------------------------------------------------

    public function test_tout_pg_voit_le_calendrier_avec_les_titres_sans_les_noms_ni_les_descriptions(): void
    {
        $autre = Pg::factory()->create(['prenom' => 'Zacharie', 'nom' => 'Unique', 'buque' => null]);
        $this->amphis->reserver($autre, $this->plage, Carbon::parse('2026-12-15 13:00:00'), 15, 'Robot trieur', 'Description secrète');

        $this->actingAs($this->pg)->get(route('amphis'))->assertOk()
            ->assertSee('Amphi A')
            ->assertSee('Soutenances')
            ->assertSee('Robot trieur')
            ->assertDontSee('Description secrète')
            ->assertDontSee('Zacharie')
            ->assertSee('Libre');
    }

    public function test_le_calendrier_ne_lit_pas_qui_a_reserve(): void
    {
        $this->reserver($this->pg);

        $plage = $this->amphis->plagesDeLaSemaine(Horloge::lundiDe('2026-12-14'))->firstOrFail();

        $this->assertFalse($plage->reservations->firstOrFail()->relationLoaded('pg'));
    }

    public function test_le_menu_propose_les_amphis_a_tous_et_la_gestion_aux_gestionnaires_seulement(): void
    {
        $this->actingAs($this->pg)->get(route('accueil'))->assertSee('data-test="menu-amphis"', false);
        $this->actingAs($this->pg)->get(route('amphis'))->assertDontSee('Gérer les amphis');
        $this->actingAs($this->gestionnaire)->get(route('amphis'))->assertSee('Gérer les amphis');
    }

    public function test_une_autre_semaine_ou_un_amphi_archive_ne_montrent_pas_la_plage(): void
    {
        Livewire::actingAs($this->pg)->test(Calendrier::class)
            ->assertSee('Soutenances')
            ->call('semaineSuivante')
            ->assertDontSee('Soutenances')
            ->assertSee('Aucune plage');

        $this->amphis->archiver($this->gestionnaire, $this->amphi, true);
        Livewire::actingAs($this->pg)->test(Calendrier::class)->assertDontSee('Soutenances');
    }

    public function test_reserver_depuis_le_calendrier(): void
    {
        Livewire::actingAs($this->pg)->test(Calendrier::class)
            ->call('choisir', $this->plage->id)
            // Le formulaire s'ouvre sous la plage : la page l'amène à l'écran.
            ->assertDispatched('montrer', cible: 'formulaire-reservation')
            ->assertSeeHtml('id="formulaire-reservation"')
            ->assertSet('depart', (string) Carbon::parse('2026-12-15 13:00:00')->getTimestamp())
            ->assertSee('Réserver un créneau')
            ->set('minutes', 20)
            ->set('titre', 'Mon projet de fin d’année')
            ->call('reserver')
            ->assertHasNoErrors()
            ->assertRedirect(route('amphis.mes-reservations'));

        $r = ReservationAmphi::firstOrFail();
        $this->assertSame($this->pg->id, $r->pg_id);
        $this->assertSame(20, $r->minutes());
        $this->assertSame(StatutReservation::EnAttente, $r->statut);
    }

    public function test_une_erreur_de_reservation_s_affiche_sans_planter(): void
    {
        $this->reserver($this->pg);

        Livewire::actingAs($this->pg)->test(Calendrier::class)
            ->call('choisir', $this->plage->id)
            ->set('titre', 'Deuxième')
            ->call('reserver')
            ->assertSet('erreur', 'Tu as déjà un créneau dans cette plage. Annule-le d’abord si tu veux en changer.');
    }

    public function test_reporter_une_plage_depuis_sa_page(): void
    {
        $r = $this->reserver($this->pg);

        Livewire::actingAs($this->gestionnaire)->test(GestionPlage::class, ['plage' => $this->plage])
            ->call('ouvrirModification')
            ->assertSet('nouveauJour', '2026-12-15')
            ->assertSet('nouvelleHeureDebut', '14:00')
            ->set('nouveauJour', '2026-12-16')
            ->call('enregistrerLaPlage')
            ->assertSet('erreur', null)
            ->assertSet('modifierLaPlage', false)
            ->assertSee('Mercredi 16 décembre');

        $this->assertSame('2026-12-16 13:00:00', $r->fresh()->debut->utc()->format('Y-m-d H:i:s'));
    }

    // --- Mes réservations ---------------------------------------------------------------------

    public function test_mes_reservations_ne_montre_que_les_miennes(): void
    {
        $this->reserver($this->pg, 0, 15, 'Ma présentation');
        $this->reserver(Pg::factory()->create(), 30, 15, 'Celle d’un autre');

        $this->actingAs($this->pg)->get(route('amphis.mes-reservations'))->assertOk()
            ->assertSee('Ma présentation')
            ->assertDontSee('Celle d’un autre');
    }

    public function test_je_ne_touche_pas_a_la_reservation_d_un_autre(): void
    {
        $autre = $this->reserver(Pg::factory()->create(), 30, 15);

        Livewire::actingAs($this->pg)->test(MesReservations::class)->call('annuler', $autre->id)->assertStatus(404);
        $this->assertSame(StatutReservation::EnAttente, $autre->fresh()->statut);
    }

    public function test_deposer_modifier_et_annuler_depuis_mes_reservations(): void
    {
        $r = $this->reserver($this->pg);

        Livewire::actingAs($this->pg)->test(MesReservations::class)
            ->set("pdfs.{$r->id}", $this->pdf('slides.pdf'))
            ->call('deposer', $r->id)
            ->assertSet('erreur', null)
            ->assertSee('slides.pdf')
            ->call('editer', $r->id)
            ->set('titre', 'Titre corrigé')
            ->call('enregistrer')
            ->assertSee('Titre corrigé')
            ->call('annuler', $r->id);

        $r = $r->fresh();
        $this->assertSame('Titre corrigé', $r->titre);
        $this->assertSame(StatutReservation::Annulee, $r->statut);
        $this->assertFalse($r->aUnPdf());
    }

    public function test_un_fichier_pas_pdf_donne_un_message_clair(): void
    {
        $r = $this->reserver($this->pg);

        Livewire::actingAs($this->pg)->test(MesReservations::class)
            ->set("pdfs.{$r->id}", $this->pdf('faux.pdf', 'texte'))
            ->call('deposer', $r->id)
            ->assertSet('erreur', 'Ce fichier n’est pas un PDF. Exporte ta présentation en PDF puis envoie-la.');
    }

    public function test_la_raison_du_gestionnaire_est_visible_par_le_pg(): void
    {
        $r = $this->reserver($this->pg);
        $this->amphis->annuler($this->gestionnaire, $r, 'Amphi inondé');

        $this->actingAs($this->pg)->get(route('amphis.mes-reservations'))->assertSee('Annulée')->assertSee('Amphi inondé');
    }

    // --- Gestion ---------------------------------------------------------------------------------

    public function test_les_pages_de_gestion_sont_fermees_aux_autres_pg_et_aux_autres_gestionnaires(): void
    {
        $autre = $this->autreGestionnaire();

        $this->actingAs($this->pg)->get(route('service.amphis'))->assertForbidden();
        foreach ([route('service.amphis.plage', $this->plage), route('service.amphis.projection', $this->plage), route('service.amphis.zip', $this->plage)] as $url) {
            $this->actingAs($this->pg)->get($url)->assertForbidden();
            $this->actingAs($autre)->get($url)->assertForbidden();
        }
        $this->actingAs($this->gestionnaire)->get(route('service.amphis'))->assertOk()->assertSee('Soutenances');
        $this->actingAs($this->gestionnaire)->get(route('service.amphis.plage', $this->plage))->assertOk();
        $this->actingAs($this->adminIresam())->get(route('service.amphis.plage', $this->plage))->assertOk();
    }

    public function test_ouvrir_une_plage_se_tape_a_l_heure_de_paris(): void
    {
        Livewire::actingAs($this->gestionnaire)->test(Gestion::class)
            ->set('amphiPlage', $this->amphi->id)
            ->set('jour', '2026-12-17')
            ->set('heureDebut', '09:00')
            ->set('heureFin', '11:30')
            ->set('titrePlage', 'Stages')
            ->call('ouvrirPlage')
            ->assertSet('erreur', null);

        $plage = PlageAmphi::where('titre', 'Stages')->firstOrFail();
        // 9 h à Paris en hiver = 8 h UTC.
        $this->assertSame('2026-12-17 08:00:00', $plage->debut->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-17 10:30:00', $plage->fin->utc()->format('Y-m-d H:i:s'));
    }

    public function test_une_heure_illisible_donne_une_erreur(): void
    {
        Livewire::actingAs($this->gestionnaire)->test(Gestion::class)
            ->set('amphiPlage', $this->amphi->id)
            ->set('jour', 'demain')
            ->call('ouvrirPlage')
            ->assertSet('erreur', 'Donne un jour et des heures valides.');
    }

    public function test_creer_un_amphi_depuis_l_ecran(): void
    {
        Livewire::actingAs($this->gestionnaire)->test(Gestion::class)
            ->set('nom', 'Amphi C')
            ->call('creerAmphi')
            ->assertSet('erreur', null);

        $this->assertDatabaseHas('amphis', ['nom' => 'Amphi C', 'role_id' => $this->roleGestion->id]);
    }

    public function test_confirmer_deplacer_et_annuler_depuis_la_plage(): void
    {
        $r = $this->reserver($this->pg, 0, 15);

        $composant = Livewire::actingAs($this->gestionnaire)->test(GestionPlage::class, ['plage' => $this->plage])
            ->assertSee('Mon projet')
            ->call('confirmer', $r->id);
        $this->assertSame(StatutReservation::Confirmee, $r->fresh()->statut);

        $composant->call('demanderDeplacement', $r->id)
            ->set('depart', (string) Carbon::parse('2026-12-15 14:00:00')->getTimestamp())
            ->set('minutes', 15)
            ->call('deplacer')
            ->assertSet('erreur', null);
        $this->assertSame('2026-12-15 14:00:00', $r->fresh()->debut->utc()->format('Y-m-d H:i:s'));

        $composant->call('demanderAnnulation', $r->id)->set('motif', '')->call('annuler');
        $this->assertNotSame(StatutReservation::Annulee, $r->fresh()->statut);   // la raison est obligatoire

        $composant->set('motif', 'Doublon')->call('annuler');
        $this->assertSame(StatutReservation::Annulee, $r->fresh()->statut);
        $composant->call('retablir', $r->id);
        $this->assertSame(StatutReservation::EnAttente, $r->fresh()->statut);
    }

    public function test_la_page_d_une_plage_ne_relit_pas_la_plage_a_chaque_reservation(): void
    {
        $compter = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::actingAs($this->gestionnaire)->test(GestionPlage::class, ['plage' => $this->plage->fresh()])
                ->assertSee('data-test="deposer"', false);
            DB::disableQueryLog();

            return count(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $q) => str_contains($q, 'from `plages_amphi`') || str_contains($q, 'from `amphis`')));
        };

        $this->reserver($this->pg);
        $avecUne = $compter();
        foreach ([15, 30, 45] as $decalage) {
            $this->reserver(Pg::factory()->create(), $decalage);
        }

        $this->assertSame($avecUne, $compter());
    }

    public function test_une_reservation_d_une_autre_plage_ne_se_gere_pas_depuis_celle_ci(): void
    {
        $autrePlage = $this->amphis->ouvrirPlage($this->gestionnaire, $this->amphi, Carbon::parse('2026-12-16 08:00:00'), Carbon::parse('2026-12-16 10:00:00'));
        $r = $this->amphis->reserver($this->pg, $autrePlage, Carbon::parse('2026-12-16 08:00:00'), 15, 'Ailleurs');

        Livewire::actingAs($this->gestionnaire)->test(GestionPlage::class, ['plage' => $this->plage])->call('confirmer', $r->id)->assertStatus(404);
        $this->assertSame(StatutReservation::EnAttente, $r->fresh()->statut);
    }

    public function test_annuler_la_plage_depuis_l_ecran(): void
    {
        $r = $this->reserver($this->pg);

        Livewire::actingAs($this->gestionnaire)->test(GestionPlage::class, ['plage' => $this->plage])
            ->set('motifPlage', 'Panne de projecteur')
            ->call('annulerPlage')
            ->assertSee('Plage annulée');

        $this->assertSame(StatutReservation::Annulee, $r->fresh()->statut);
    }

    public function test_le_gestionnaire_ajoute_un_pdf_apres_l_heure_limite(): void
    {
        $r = $this->reserver($this->pg);
        Carbon::setTestNow('2026-12-15 12:58:00');

        Livewire::actingAs($this->gestionnaire)->test(GestionPlage::class, ['plage' => $this->plage])
            ->set("pdfs.{$r->id}", $this->pdf('rattrapage.pdf'))
            ->call('deposer', $r->id)
            ->assertSet('erreur', null);

        $this->assertTrue($r->fresh()->aUnPdf());
    }

    // --- Projection ------------------------------------------------------------------------------

    public function test_la_projection_suit_l_ordre_de_passage_et_saute_les_annulees(): void
    {
        $premier = $this->reserver($this->pg, 0, 15, 'Premier passage');
        $annule = $this->reserver(Pg::factory()->create(), 20, 15, 'Annulé');
        $this->reserver(Pg::factory()->create(), 40, 15, 'Troisième passage');
        $this->amphis->annuler($this->gestionnaire, $annule, 'Absent');
        app(DepotsPdf::class)->deposer($this->pg, $premier, $this->pdf());

        Livewire::actingAs($this->gestionnaire)->test(Projection::class, ['plage' => $this->plage])
            ->assertSee('1 sur 2')
            ->assertSee('Premier passage')
            ->assertSee(route('amphis.pdf', $premier), false)
            ->assertDontSee('Annulé')
            ->call('suivant')
            ->assertSee('2 sur 2')
            ->assertSee('Pas de PDF pour cette présentation')
            ->call('suivant')
            ->assertSee('2 sur 2')   // on ne dépasse pas la fin
            ->call('precedent')->call('precedent')
            ->assertSee('1 sur 2');
    }

    public function test_la_projection_d_une_plage_vide_le_dit(): void
    {
        Livewire::actingAs($this->gestionnaire)->test(Projection::class, ['plage' => $this->plage])->assertSee('Personne n’est encore inscrit');
    }

    // --- Téléchargements -----------------------------------------------------------------------

    public function test_le_pdf_n_est_servi_qu_a_son_auteur_et_au_gestionnaire(): void
    {
        $r = $this->reserver($this->pg);
        app(DepotsPdf::class)->deposer($this->pg, $r, $this->pdf('a.pdf', "%PDF-1.4\ncontenu"));
        $url = route('amphis.pdf', $r->fresh());

        $reponse = $this->actingAs($this->pg)->get($url)->assertOk();
        $this->assertSame('application/pdf', $reponse->headers->get('Content-Type'));
        $this->assertSame('nosniff', $reponse->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('inline', $reponse->headers->get('Content-Disposition'));
        $this->actingAs($this->gestionnaire)->get($url)->assertOk();
        $this->actingAs($this->adminIresam())->get($url)->assertOk();

        $this->actingAs(Pg::factory()->create())->get($url)->assertForbidden();
        $this->actingAs($this->autreGestionnaire())->get($url)->assertForbidden();
        auth()->logout();
        $this->get($url)->assertRedirect();
    }

    public function test_un_pdf_absent_donne_404_et_telecharger_force_le_telechargement(): void
    {
        $r = $this->reserver($this->pg);
        $this->actingAs($this->pg)->get(route('amphis.pdf', $r))->assertNotFound();

        app(DepotsPdf::class)->deposer($this->pg, $r, $this->pdf());
        $reponse = $this->actingAs($this->pg)->get(route('amphis.pdf', $r).'?telecharger=1')->assertOk();
        $this->assertStringContainsString('attachment', $reponse->headers->get('Content-Disposition'));
    }

    public function test_le_zip_est_pour_le_gestionnaire_et_404_sans_pdf(): void
    {
        $r = $this->reserver($this->pg);
        $this->actingAs($this->gestionnaire)->get(route('service.amphis.zip', $this->plage))->assertNotFound();

        app(DepotsPdf::class)->deposer($this->pg, $r, $this->pdf());
        $reponse = $this->actingAs($this->gestionnaire)->get(route('service.amphis.zip', $this->plage))->assertOk();
        $this->assertStringContainsString('.zip', $reponse->headers->get('Content-Disposition'));
        $this->actingAs($this->pg)->get(route('service.amphis.zip', $this->plage))->assertForbidden();
        $this->assertDatabaseHas('historique', ['action' => 'amphi.zip_telecharge']);
        Storage::disk('local')->assertExists($r->fresh()->fichier_chemin);   // le zip est un fichier temporaire, l'original reste
    }

    public function test_mes_reservations_dit_le_titre_de_qui_passe_juste_avant_sans_nom(): void
    {
        $premier = Pg::factory()->create(['buque' => 'Zzpremier']);
        $this->reserver($premier, 0, 15, 'Projet fusée');
        $this->reserver($this->pg, 30, 15, 'Mon projet');

        Livewire::actingAs($this->pg)->test(MesReservations::class)
            ->assertSee('Juste avant toi : « Projet fusée » (14:00 à 14:15).')
            ->assertDontSee('Zzpremier');
        Livewire::actingAs($premier)->test(MesReservations::class)->assertSee('Personne avant toi ce jour-là.');
    }
}
