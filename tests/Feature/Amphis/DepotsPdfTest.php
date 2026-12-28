<?php

namespace Tests\Feature\Amphis;

use App\Domaines\Amphis\AmphiRefuse;
use App\Domaines\Amphis\DepotsPdf;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Reglages\Reglages;
use App\Livewire\Amphis\MesReservations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/** Les PDF des présentations : contrôle, heure limite, remplacement, zip, conservation. */
class DepotsPdfTest extends TestCase
{
    use AvecAmphis, RefreshDatabase;

    private Pg $pg;

    private DepotsPdf $depots;

    protected function setUp(): void
    {
        parent::setUp();
        $this->decorAmphis();
        $this->pg = Pg::factory()->create();
        $this->depots = app(DepotsPdf::class);
    }

    public function test_le_pg_depose_son_pdf_hors_du_dossier_public(): void
    {
        $r = $this->reserver($this->pg);

        $this->depots->deposer($this->pg, $r, $this->pdf('Ma présentation.pdf'));

        $r = $r->fresh();
        $this->assertTrue($r->aUnPdf());
        $this->assertSame('Ma présentation.pdf', $r->fichier_nom);
        $this->assertStringStartsWith('amphis/'.$this->plage->id.'/', $r->fichier_chemin);
        Storage::disk('local')->assertExists($r->fichier_chemin);
        $this->assertNotNull($this->depots->chemin($r));
        $this->assertDatabaseHas('historique', ['action' => 'amphi.pdf_depose']);
    }

    public function test_un_fichier_qui_n_est_pas_un_pdf_est_refuse_meme_avec_l_extension_pdf(): void
    {
        $r = $this->reserver($this->pg);

        $this->expectException(AmphiRefuse::class);
        $this->expectExceptionMessage('n’est pas un PDF');
        $this->depots->deposer($this->pg, $r, $this->pdf('faux.pdf', '<?php echo "pas un pdf";'));
    }

    public function test_un_fichier_vide_est_refuse(): void
    {
        $r = $this->reserver($this->pg);

        $this->expectException(AmphiRefuse::class);
        $this->depots->deposer($this->pg, $r, $this->pdf('vide.pdf', ''));
    }

    public function test_la_taille_maximale_est_un_reglage(): void
    {
        Reglages::definir('amphis.pdf_taille_max_mo', 1, null);
        $r = $this->reserver($this->pg);
        $gros = "%PDF-1.4\n".str_repeat('x', 1024 * 1024 + 10);

        try {
            $this->depots->deposer($this->pg, $r, $this->pdf('gros.pdf', $gros));
            $this->fail('PDF trop lourd accepté.');
        } catch (AmphiRefuse $e) {
            $this->assertStringContainsString('1 Mo', $e->getMessage());
        }
        $this->assertFalse($r->fresh()->aUnPdf());
    }

    public function test_le_pg_depose_jusqu_a_dix_minutes_avant_la_plage_puis_plus(): void
    {
        $r = $this->reserver($this->pg);

        Carbon::setTestNow('2026-12-15 12:49:00');   // 11 minutes avant 13:00
        $this->depots->deposer($this->pg, $r, $this->pdf());
        $this->assertTrue($r->fresh()->aUnPdf());

        Carbon::setTestNow('2026-12-15 12:50:00');   // 10 minutes avant : fermé
        try {
            $this->depots->deposer($this->pg, $r->fresh(), $this->pdf('autre.pdf'));
            $this->fail('Dépôt accepté après l’heure limite.');
        } catch (AmphiRefuse $e) {
            $this->assertStringContainsString('dépôt est fermé', $e->getMessage());
        }
        $this->assertFalse($this->depots->peutDeposer($this->pg, $r->fresh()));
    }

    public function test_le_delai_de_depot_est_un_reglage(): void
    {
        Reglages::definir('amphis.depot_pdf_minutes_avant', 60, null);
        $r = $this->reserver($this->pg);
        Carbon::setTestNow('2026-12-15 12:30:00');   // 30 minutes avant la plage, mais la limite est à 60

        $this->expectException(AmphiRefuse::class);
        $this->depots->deposer($this->pg, $r, $this->pdf());
    }

    public function test_apres_l_heure_limite_le_gestionnaire_peut_encore_ajouter_un_fichier(): void
    {
        $r = $this->reserver($this->pg);
        Carbon::setTestNow('2026-12-15 12:55:00');

        $this->depots->deposer($this->gestionnaire, $r, $this->pdf('rattrapage.pdf'));

        $this->assertTrue($r->fresh()->aUnPdf());
        $this->assertSame($this->gestionnaire->id, $r->fresh()->fichier_depose_par_pg_id);
    }

    public function test_une_fois_la_plage_terminee_plus_personne_ne_depose(): void
    {
        $r = $this->reserver($this->pg);
        Carbon::setTestNow('2026-12-15 16:30:00');

        $this->expectException(AmphiRefuse::class);
        $this->depots->deposer($this->gestionnaire, $r, $this->pdf());
    }

    public function test_un_autre_pg_ne_depose_pas_sur_la_reservation_d_un_autre(): void
    {
        $r = $this->reserver($this->pg);

        $this->expectException(AmphiRefuse::class);
        $this->expectExceptionMessage('pas la tienne');
        $this->depots->deposer(Pg::factory()->create(), $r, $this->pdf());
    }

    public function test_on_ne_depose_pas_sur_une_reservation_annulee(): void
    {
        $r = $this->reserver($this->pg);
        $this->amphis->annuler($this->pg, $r);

        $this->expectException(AmphiRefuse::class);
        $this->depots->deposer($this->pg, $r->fresh(), $this->pdf());
    }

    public function test_remplacer_efface_l_ancien_fichier(): void
    {
        $r = $this->reserver($this->pg);
        $this->depots->deposer($this->pg, $r, $this->pdf('v1.pdf'));
        $ancien = $r->fresh()->fichier_chemin;

        $this->depots->deposer($this->pg, $r->fresh(), $this->pdf('v2.pdf', "%PDF-1.4\nversion 2"));

        $nouveau = $r->fresh()->fichier_chemin;
        $this->assertNotSame($ancien, $nouveau);
        Storage::disk('local')->assertMissing($ancien);
        Storage::disk('local')->assertExists($nouveau);
        $this->assertSame('v2.pdf', $r->fresh()->fichier_nom);
        $this->assertDatabaseHas('historique', ['action' => 'amphi.pdf_remplace']);
    }

    public function test_retirer_efface_le_fichier(): void
    {
        $r = $this->reserver($this->pg);
        $this->depots->deposer($this->pg, $r, $this->pdf());
        $chemin = $r->fresh()->fichier_chemin;

        $this->depots->retirer($this->pg, $r->fresh());

        $this->assertFalse($r->fresh()->aUnPdf());
        Storage::disk('local')->assertMissing($chemin);
    }

    public function test_le_zip_range_les_pdf_dans_l_ordre_de_passage_avec_la_liste(): void
    {
        $premier = $this->reserver($this->pg, 0, 15, 'Premier');
        $troisieme = $this->reserver(Pg::factory()->create(), 40, 15, 'Troisième');
        $sansPdf = $this->reserver(Pg::factory()->create(), 20, 15, 'Deuxième sans PDF');
        $this->depots->deposer($troisieme->pg, $troisieme, $this->pdf('c.pdf', "%PDF-1.4\nC"));
        $this->depots->deposer($premier->pg, $premier, $this->pdf('a.pdf', "%PDF-1.4\nA"));

        $fichier = $this->depots->zip($this->plage);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($fichier));
        $noms = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->all();
        $pdf = collect($noms)->filter(fn ($n) => str_ends_with($n, '.pdf'))->values()->all();
        $this->assertCount(2, $pdf);
        $this->assertStringStartsWith('01-14h00-', $pdf[0]);
        $this->assertStringStartsWith('03-14h40-', $pdf[1]);
        $this->assertSame("%PDF-1.4\nA", $zip->getFromName($pdf[0]));
        $liste = $zip->getFromName('ordre-de-passage.txt');
        $this->assertStringContainsString('Deuxième sans PDF', $liste);
        $this->assertStringContainsString('(pas de PDF)', $liste);
        $zip->close();
        unlink($fichier);
        $this->assertNotNull($sansPdf);
    }

    public function test_le_zip_est_vide_sans_aucun_pdf(): void
    {
        $this->reserver($this->pg);

        $this->assertNull($this->depots->zip($this->plage));
    }

    public function test_les_pdf_sont_effaces_une_semaine_apres_la_plage_et_pas_avant(): void
    {
        $r = $this->reserver($this->pg);
        $this->depots->deposer($this->pg, $r, $this->pdf());
        $chemin = $r->fresh()->fichier_chemin;

        Carbon::setTestNow('2026-12-22 15:59:00');   // 6 j 23 h 59 après la fin de la plage (16:00 le 15)
        $this->assertSame(0, $this->depots->purger());
        Storage::disk('local')->assertExists($chemin);

        Carbon::setTestNow('2026-12-22 16:01:00');
        $this->assertSame(1, $this->depots->purger());

        Storage::disk('local')->assertMissing($chemin);
        $r = $r->fresh();
        $this->assertFalse($r->aUnPdf());
        $this->assertSame('Mon projet', $r->titre);   // la réservation reste, seul le fichier part
        $this->assertDatabaseHas('historique', ['action' => 'amphi.pdf_purges']);
    }

    public function test_la_duree_de_conservation_est_un_reglage(): void
    {
        Reglages::definir('amphis.pdf_conservation_jours', 1, null);
        $r = $this->reserver($this->pg);
        $this->depots->deposer($this->pg, $r, $this->pdf());

        Carbon::setTestNow('2026-12-16 16:01:00');

        $this->assertSame(1, $this->depots->purger());
    }

    public function test_un_pdf_refuse_a_l_envoi_dit_pourquoi_au_lieu_de_demander_d_en_choisir_un(): void
    {
        $pg = Pg::factory()->create();
        $r = $this->reserver($pg);

        Livewire::actingAs($pg)->test(MesReservations::class)
            ->call('_uploadErrored', "pdfs.{$r->id}", null, false)
            ->assertSee('Ce PDF n’est pas arrivé')
            ->call('deposer', $r->id)
            ->assertSee('Ce PDF n’est pas arrivé')
            ->assertDontSee('Choisis d’abord ton PDF');
    }
}
