<?php

namespace Tests\Feature\Justificatifs;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Harpags\EcritureCsv;
use App\Domaines\Justificatifs\Justificatif;
use App\Domaines\Justificatifs\JustificatifRefuse;
use App\Domaines\Justificatifs\Justificatifs;
use App\Domaines\Justificatifs\StatutJustificatif;
use App\Domaines\Pians\Pians;
use App\Domaines\Stock\ArticleStock;
use App\Domaines\Stock\BonReception;
use App\Livewire\Justificatifs\Verification;
use App\Livewire\Stock\Reception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/**
 * Les justificatifs des entrées de stock : obligatoires pour un achat,
 * vérifiés par les harpag's de l'entité du bar, gardés hors du dossier public.
 */
class JustificatifsTest extends TestCase
{
    use RefreshDatabase;

    private Pians $bar;

    private Pg $zident;

    private Pg $harpags;

    private Justificatifs $service;

    private int $conditionnement;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->service = app(Justificatifs::class);

        $this->bar = Pians::factory()->create(['nom' => 'bb']);
        $this->zident = Pg::factory()->create();
        $this->donnerRole($this->zident, [Permission::GererStock], $this->bar);

        $this->harpags = Pg::factory()->create();
        $serie = $this->donnerRole($this->harpags, [Permission::VerifierJustificatifs]);
        $serie->update(['entite' => Entite::Asso]);

        $article = ArticleStock::factory()->create(['pians_id' => $this->bar->id]);
        $this->conditionnement = $article->conditionnements()->first()->id;
    }

    private function lignes(?int $prix = 5420): array
    {
        return [['conditionnement_id' => $this->conditionnement, 'nombre' => 24, 'prix_centimes' => $prix]];
    }

    private function photo(string $nom = 'ticket.png'): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($nom, $png);
    }

    private function recevoirAvecPiece(int $ttc = 5420): BonReception
    {
        return $this->service->recevoir($this->bar, $this->zident, $this->lignes(), 'Metro', null, $this->photo(), $ttc, false, null);
    }

    private function passerEnModeService(Pg $pg, ?Pians $bar = null): void
    {
        $membre = MembreRole::where('pg_id', $pg->id)->value('id');
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => $membre]);
    }

    public function test_un_achat_exige_une_piece(): void
    {
        $this->expectException(JustificatifRefuse::class);
        $this->service->recevoir($this->bar, $this->zident, $this->lignes(), null, null, null, null, false, null);
    }

    public function test_rien_n_est_enregistre_si_la_piece_manque(): void
    {
        try {
            $this->service->recevoir($this->bar, $this->zident, $this->lignes(), null, null, null, null, false, null);
        } catch (JustificatifRefuse) {
        }

        $this->assertSame(0, BonReception::count());
        $this->assertSame(0, Justificatif::count());
    }

    public function test_un_don_ou_une_correction_sans_prix_n_exige_rien(): void
    {
        $bon = $this->service->recevoir($this->bar, $this->zident, $this->lignes(null), null, null, null, null, false, null);

        $this->assertNotNull($bon->id);
        $this->assertSame(0, Justificatif::count());
    }

    public function test_une_piece_avec_son_ttc_est_gardee_hors_du_public(): void
    {
        $bon = $this->recevoirAvecPiece();
        $j = Justificatif::where('bon_reception_id', $bon->id)->firstOrFail();

        $this->assertSame(StatutJustificatif::AVerifier, $j->statut);
        $this->assertSame(5420, $j->montant_ttc_centimes);
        $this->assertSame(Entite::Asso, $j->entite);
        $this->assertSame(64, strlen($j->empreinte));
        $this->assertStringStartsWith('justificatifs/', $j->fichier);
        Storage::disk('local')->assertExists($j->fichier);
        $this->assertDatabaseHas('historique', ['action' => 'justificatif.joint']);
    }

    public function test_une_piece_exige_son_ttc(): void
    {
        $this->expectException(JustificatifRefuse::class);
        $this->service->recevoir($this->bar, $this->zident, $this->lignes(), null, null, $this->photo(), null, false, null);
    }

    public function test_un_fichier_d_un_mauvais_type_est_refuse(): void
    {
        $this->expectException(JustificatifRefuse::class);
        $this->service->recevoir($this->bar, $this->zident, $this->lignes(), null, null, UploadedFile::fake()->createWithContent('script.php', '<?php echo 1;'), 1000, false, null);
    }

    public function test_un_fichier_trop_gros_est_refuse(): void
    {
        $gros = UploadedFile::fake()->create('facture.pdf', 9 * 1024, 'application/pdf');

        $this->expectException(JustificatifRefuse::class);
        $this->service->recevoir($this->bar, $this->zident, $this->lignes(), null, null, $gros, 1000, false, null);
    }

    public function test_un_pdf_est_accepte(): void
    {
        $pdf = UploadedFile::fake()->createWithContent('facture.pdf', "%PDF-1.4\n%%EOF");
        $bon = $this->service->recevoir($this->bar, $this->zident, $this->lignes(), null, null, $pdf, 5420, false, null);

        $this->assertStringEndsWith('.pdf', Justificatif::where('bon_reception_id', $bon->id)->value('fichier'));
    }

    public function test_ticket_perdu_demande_un_motif(): void
    {
        try {
            $this->service->recevoir($this->bar, $this->zident, $this->lignes(), null, null, null, null, true, '  ');
            $this->fail('Le motif aurait dû être exigé.');
        } catch (JustificatifRefuse) {
            $this->assertSame(0, BonReception::count());
        }

        $bon = $this->service->recevoir($this->bar, $this->zident, $this->lignes(), null, null, null, null, true, 'Livraison sans ticket');
        $j = Justificatif::where('bon_reception_id', $bon->id)->firstOrFail();

        $this->assertTrue($j->ticket_perdu);
        $this->assertNull($j->fichier);
        $this->assertSame('Livraison sans ticket', $j->motif_perdu);
    }

    public function test_aucun_fichier_ne_reste_si_la_reception_echoue(): void
    {
        try {
            $this->service->recevoir($this->bar, $this->zident, [['conditionnement_id' => 999999, 'nombre' => 1, 'prix_centimes' => 100]], null, null, $this->photo(), 100, false, null);
        } catch (\Throwable) {
        }

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, Justificatif::count());
    }

    public function test_le_harpags_verifie_une_seule_fois_et_peut_annuler(): void
    {
        $j = Justificatif::where('bon_reception_id', $this->recevoirAvecPiece()->id)->firstOrFail();

        $this->service->verifier($this->harpags, $j);
        $this->assertSame(StatutJustificatif::Verifie, $j->fresh()->statut);
        $this->assertSame($this->harpags->id, $j->fresh()->verifie_par_pg_id);

        try {
            $this->service->verifier($this->harpags, $j);
            $this->fail('Une pièce ne se vérifie qu’une fois.');
        } catch (JustificatifRefuse) {
        }

        $this->service->annulerLaDecision($this->harpags, $j);
        $this->assertSame(StatutJustificatif::AVerifier, $j->fresh()->statut);
        $this->assertNull($j->fresh()->verifie_le);
        $this->assertDatabaseHas('historique', ['action' => 'justificatif.verifie']);
        $this->assertDatabaseHas('historique', ['action' => 'justificatif.decision_annulee']);
    }

    public function test_a_refaire_exige_un_motif_puis_le_bar_remplace_la_piece(): void
    {
        $bon = $this->recevoirAvecPiece();
        $j = Justificatif::where('bon_reception_id', $bon->id)->firstOrFail();
        $ancien = $j->fichier;

        try {
            $this->service->demanderUneAutre($this->harpags, $j, ' ');
            $this->fail('Le motif est obligatoire.');
        } catch (JustificatifRefuse) {
        }

        $this->service->demanderUneAutre($this->harpags, $j, 'Photo floue');
        $this->assertSame('Photo floue', $j->fresh()->motif_rejet);

        $nouveau = $this->service->joindre($this->zident, $bon, $this->photo('autre.png'), 5420, false, null);

        $this->assertSame(StatutJustificatif::AVerifier, $nouveau->statut);
        $this->assertNull($nouveau->motif_rejet);
        $this->assertSame(1, Justificatif::count());
        Storage::disk('local')->assertMissing($ancien);
        Storage::disk('local')->assertExists($nouveau->fichier);
    }

    public function test_une_piece_verifiee_ne_se_remplace_pas(): void
    {
        $bon = $this->recevoirAvecPiece();
        $this->service->verifier($this->harpags, Justificatif::firstOrFail());

        $this->expectException(JustificatifRefuse::class);
        $this->service->joindre($this->zident, $bon, $this->photo(), 5420, false, null);
    }

    public function test_on_peut_joindre_une_piece_a_un_bon_sans_piece(): void
    {
        $bon = $this->service->recevoir($this->bar, $this->zident, $this->lignes(null), null, null, null, null, false, null);

        $this->service->joindre($this->zident, $bon, $this->photo(), 1200, false, null);

        $this->assertSame(1200, Justificatif::where('bon_reception_id', $bon->id)->value('montant_ttc_centimes'));
    }

    public function test_seul_le_harpags_de_la_bonne_entite_verifie(): void
    {
        $j = Justificatif::where('bon_reception_id', $this->recevoirAvecPiece()->id)->firstOrFail();

        $mp = Pg::factory()->create();
        $this->donnerRole($mp, [Permission::VerifierJustificatifs])->update(['entite' => Entite::Mp]);

        $this->expectException(JustificatifRefuse::class);
        $this->service->verifier($mp, $j);
    }

    public function test_un_zident_ne_peut_pas_verifier_sa_propre_piece(): void
    {
        $j = Justificatif::where('bon_reception_id', $this->recevoirAvecPiece()->id)->firstOrFail();

        $this->expectException(JustificatifRefuse::class);
        $this->service->verifier($this->zident, $j);
    }

    public function test_qui_peut_voir_une_piece(): void
    {
        $j = Justificatif::where('bon_reception_id', $this->recevoirAvecPiece()->id)->firstOrFail();

        $this->assertTrue($this->service->peutVoir($this->zident, $j));
        $this->assertTrue($this->service->peutVoir($this->harpags, $j));
        $this->assertTrue($this->service->peutVoir($this->adminIresam(), $j));
        $this->assertFalse($this->service->peutVoir(Pg::factory()->create(), $j));

        $autre = Pg::factory()->create();
        $this->donnerRole($autre, [Permission::GererStock], Pians::factory()->create());
        $this->assertFalse($this->service->peutVoir($autre, $j));
    }

    public function test_le_fichier_n_est_servi_qu_aux_personnes_autorisees(): void
    {
        $j = Justificatif::where('bon_reception_id', $this->recevoirAvecPiece()->id)->firstOrFail();

        $this->get(route('justificatifs.voir', $j))->assertRedirect();
        $this->actingAs(Pg::factory()->create())->get(route('justificatifs.voir', $j))->assertForbidden();

        $reponse = $this->actingAs($this->harpags)->get(route('justificatifs.voir', $j));
        $reponse->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_un_ticket_perdu_n_a_pas_de_fichier_a_servir(): void
    {
        $bon = $this->service->recevoir($this->bar, $this->zident, $this->lignes(), null, null, null, null, true, 'Perdu');
        $j = Justificatif::where('bon_reception_id', $bon->id)->firstOrFail();

        $this->actingAs($this->harpags)->get(route('justificatifs.voir', $j))->assertNotFound();
    }

    public function test_le_total_paye_selon_le_bon_et_l_export_csv(): void
    {
        $bon = $this->recevoirAvecPiece(5000);

        $this->assertSame(5420, $this->service->totalAchat($bon));

        $csv = $this->service->csv(Entite::Asso);
        $this->assertStringContainsString('bb', $csv);
        $this->assertStringContainsString('54,20', $csv);
        $this->assertStringContainsString('50,00', $csv);
        $this->assertStringContainsString('4,20', $csv);
        $this->assertStringContainsString('À vérifier', $csv);
    }

    public function test_l_export_csv_donne_le_total_de_chaque_bon_meme_sans_ligne_de_reception(): void
    {
        $plein = $this->recevoirAvecPiece(5000);
        $vide = $this->recevoirAvecPiece(5420);
        // Un bon dont il ne reste aucune ligne de réception : son total payé vaut 0.
        DB::table('mouvements_stock')->where('bon_id', $vide->id)->delete();

        $totaux = $this->service->totauxAchat(collect([$plein->id, $vide->id, $plein->id]));
        $this->assertSame([$plein->id => 5420], $totaux->all());
        $this->assertSame(5420, $this->service->totalAchat($plein));
        $this->assertSame(0, $this->service->totalAchat($vide));

        $lignes = explode("\r\n", $this->service->csv(Entite::Asso));
        $debut = fn (BonReception $bon, array $montants) => rtrim(EcritureCsv::ligne([
            'bb', $bon->id, $bon->fresh()->recu_le->format('d/m/Y'), 'Metro', ...$montants, 'À vérifier', 'non',
        ]), "\r\n").';';

        // Une ligne d'en-tête, les deux pièces (la plus récente d'abord), puis la fin du fichier.
        $this->assertCount(4, $lignes);
        $this->assertStringStartsWith($debut($vide, [EcritureCsv::euros(0), '54,20', EcritureCsv::euros(-5420)]), $lignes[1]);
        $this->assertStringStartsWith($debut($plein, ['54,20', '50,00', '4,20']), $lignes[2]);
        $this->assertSame('', $lignes[3]);
    }

    public function test_l_archive_contient_les_pieces_et_le_csv(): void
    {
        $this->recevoirAvecPiece();

        $chemin = $this->service->archive(Entite::Asso, now()->startOfMonth(), now()->endOfMonth());
        $this->assertNotNull($chemin);

        $zip = new ZipArchive;
        $zip->open($chemin);
        $noms = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $noms[] = $zip->getNameIndex($i);
        }
        $zip->close();
        @unlink($chemin);

        $this->assertContains('justificatifs.csv', $noms);
        $this->assertCount(2, $noms);
        $this->assertTrue(collect($noms)->contains(fn ($n) => str_starts_with($n, 'bb/')));
    }

    public function test_pas_d_archive_sans_piece(): void
    {
        $this->assertNull($this->service->archive(Entite::Asso, now()->startOfMonth(), now()->endOfMonth()));
    }

    // --- Écrans -------------------------------------------------------------------------------

    public function test_l_ecran_de_reception_refuse_un_achat_sans_piece_puis_accepte_avec(): void
    {
        $this->passerEnModeService($this->zident);

        Livewire::test(Reception::class)
            ->set('lignes', [['conditionnement_id' => $this->conditionnement, 'nombre' => 2, 'prix' => '18,50', 'saisie' => 'main']])
            ->call('enregistrer')
            ->assertHasErrors('bon');
        $this->assertSame(0, BonReception::count());

        Livewire::test(Reception::class)
            ->set('lignes', [['conditionnement_id' => $this->conditionnement, 'nombre' => 2, 'prix' => '18,50', 'saisie' => 'main']])
            ->set('justificatif', $this->photo())
            ->set('ttc', '18,50')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame(1850, Justificatif::firstOrFail()->montant_ttc_centimes);
    }

    public function test_l_ecran_de_reception_accepte_un_ticket_perdu(): void
    {
        $this->passerEnModeService($this->zident);

        Livewire::test(Reception::class)
            ->set('lignes', [['conditionnement_id' => $this->conditionnement, 'nombre' => 2, 'prix' => '18,50', 'saisie' => 'main']])
            ->set('ticketPerdu', true)
            ->set('motifPerdu', 'Ticket mouillé')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertTrue(Justificatif::firstOrFail()->ticket_perdu);
    }

    public function test_le_bar_voit_le_motif_et_remplace_la_piece_depuis_l_ecran(): void
    {
        $bon = $this->recevoirAvecPiece();
        $this->service->demanderUneAutre($this->harpags, Justificatif::firstOrFail(), 'Montant illisible');
        $this->passerEnModeService($this->zident);

        Livewire::test(Reception::class)
            ->assertSee('Montant illisible')
            ->call('ouvrirPiece', $bon->id)
            ->set('justificatifBon', $this->photo('nouveau.png'))
            ->set('ttcBon', '54,20')
            ->call('joindrePiece')
            ->assertHasNoErrors();

        $this->assertSame(StatutJustificatif::AVerifier, Justificatif::firstOrFail()->statut);
    }

    public function test_l_ecran_harpags_verifie_refuse_et_annule(): void
    {
        $this->recevoirAvecPiece();
        $id = Justificatif::value('id');
        $this->passerEnModeService($this->harpags);

        Livewire::test(Verification::class)
            ->assertSee('bb')
            ->call('verifier', $id)
            ->assertSet('erreur', null);
        $this->assertSame(StatutJustificatif::Verifie, Justificatif::find($id)->statut);

        Livewire::test(Verification::class)
            ->call('annulerLaDecision', $id)
            ->set("motifs.$id", 'Illisible')
            ->call('demanderUneAutre', $id);
        $this->assertSame('Illisible', Justificatif::find($id)->motif_rejet);
    }

    public function test_l_ecran_harpags_signale_l_ecart_et_le_ticket_perdu(): void
    {
        $this->recevoirAvecPiece(5000);
        $this->service->recevoir($this->bar, $this->zident, $this->lignes(), null, null, null, null, true, 'Perdu en route');
        $this->passerEnModeService($this->harpags);

        Livewire::test(Verification::class)
            ->assertSeeHtml('data-test="ecart"')
            ->assertSee('Perdu en route');
    }

    public function test_l_ecran_harpags_telecharge_csv_et_archive(): void
    {
        $this->recevoirAvecPiece();
        $this->passerEnModeService($this->harpags);

        Livewire::test(Verification::class)->call('exporterCsv')->assertFileDownloaded();
        Livewire::test(Verification::class)->set('fin', now()->addDays(2)->toDateString())->call('telechargerArchive')->assertRedirectContains('pieces.zip');
        $this->get(route('service.justificatifs.archive', ['debut' => '2000-01-01', 'fin' => '2100-01-01']))->assertOk()->assertDownload();
        $this->assertDatabaseHas('historique', ['action' => 'justificatifs.export_archive']);

        $this->get(route('service.justificatifs.archive', ['debut' => '2000-01-01', 'fin' => '2000-01-02']))->assertNotFound();
        $this->passerEnModeService($this->zident);
        $this->get(route('service.justificatifs.archive', ['debut' => '2000-01-01', 'fin' => '2100-01-01']))->assertForbidden();
    }

    public function test_l_ecran_harpags_est_ferme_a_un_zident(): void
    {
        $this->passerEnModeService($this->zident);

        Livewire::test(Verification::class)->assertForbidden();
    }

    public function test_les_pieces_d_une_autre_entite_ne_sont_pas_listees(): void
    {
        $this->recevoirAvecPiece();
        $mp = Pg::factory()->create();
        $this->donnerRole($mp, [Permission::VerifierJustificatifs])->update(['entite' => Entite::Mp]);

        $this->assertCount(0, $this->service->liste(Entite::Mp));
        $this->assertCount(1, $this->service->liste(Entite::Asso));
        $this->assertSame(1, $this->service->compte(Entite::Asso)['a_verifier']);
    }
}
