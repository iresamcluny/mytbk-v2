<?php

namespace Tests\Feature\Amphis;

use App\Domaines\Amphis\DepotsPdf;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Rgpd\DonneesPersonnelles;
use App\Domaines\Rgpd\ExportDonnees;
use App\Domaines\Rgpd\PurgeDonnees;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Les données d'amphi d'un PG : export, anonymisation, purge. */
class RgpdAmphisTest extends TestCase
{
    use AvecAmphis, RefreshDatabase;

    private Pg $pg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->decorAmphis();
        $this->pg = Pg::factory()->create();
    }

    public function test_l_export_contient_les_reservations_du_pg_et_pas_celles_des_autres(): void
    {
        $r = $this->reserver($this->pg, 0, 15, 'Ma présentation');
        $this->reserver(Pg::factory()->create(), 30, 15, 'Celle d’un autre');
        app(DepotsPdf::class)->deposer($this->pg, $r, $this->pdf('slides.pdf'));

        $export = app(ExportDonnees::class)->pour($this->pg);

        $this->assertCount(1, $export['reservations_d_amphi']);
        $ligne = $export['reservations_d_amphi'][0];
        $this->assertSame('Amphi A', $ligne['amphi']);
        $this->assertSame('Ma présentation', $ligne['titre']);
        $this->assertSame('Une description', $ligne['description']);
        $this->assertSame('slides.pdf', $ligne['pdf_depose']['nom']);
        $this->assertStringNotContainsString('Celle d’un autre', json_encode($export));
    }

    public function test_l_anonymisation_efface_les_textes_et_les_pdf_mais_garde_le_creneau(): void
    {
        $r = $this->reserver($this->pg, 0, 15, 'Titre qui nomme Jean Dupont');
        app(DepotsPdf::class)->deposer($this->pg, $r, $this->pdf());
        $chemin = $r->fresh()->fichier_chemin;

        app(DonneesPersonnelles::class)->anonymiser($this->pg, $this->adminIresam()->id);

        $r = $r->fresh();
        $this->assertSame('Effacé (compte anonymisé)', $r->titre);
        $this->assertNull($r->description);
        $this->assertFalse($r->aUnPdf());
        Storage::disk('local')->assertMissing($chemin);
        $this->assertSame('2026-12-15 13:00:00', $r->debut->utc()->format('Y-m-d H:i:s'));
    }

    public function test_la_purge_de_la_nuit_efface_les_pdf_d_amphi_et_le_dit(): void
    {
        $r = $this->reserver($this->pg);
        app(DepotsPdf::class)->deposer($this->pg, $r, $this->pdf());
        Carbon::setTestNow('2026-12-23 03:20:00');

        $resultat = app(PurgeDonnees::class)->purger();

        $this->assertSame(1, $resultat['amphis']);
        $this->assertFalse($r->fresh()->aUnPdf());
    }

    public function test_la_conservation_par_defaut_est_une_semaine(): void
    {
        $this->assertSame(7, Reglages::valeur('amphis.pdf_conservation_jours'));
        $this->assertSame(10, Reglages::valeur('amphis.depot_pdf_minutes_avant'));
        $this->assertSame(1, Reglages::valeur('amphis.creneaux_par_personne'));
    }
}
