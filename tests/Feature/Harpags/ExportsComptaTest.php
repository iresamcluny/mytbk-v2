<?php

namespace Tests\Feature\Harpags;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\ImportDeComptes;
use App\Domaines\Annuaire\LecteurTableur;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\BuquagesLibres;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\MoyenDeRechargement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\Rechargements;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Harpags\BuquagesDeService;
use App\Domaines\Harpags\ExportsCompta;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Livewire\Harpags\ExportsCompta as EcranExports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Ce qu'un harpag's exporte pour sa compta, et les modèles CSV des imports.
 */
class ExportsComptaTest extends TestCase
{
    use RefreshDatabase;

    private Journal $journal;

    private BuquagesDeService $buquages;

    private ExportsCompta $exports;

    private Pg $harpags;

    private $serie;

    private Pians $cvis;

    private Pians $gala;

    protected function setUp(): void
    {
        parent::setUp();
        $this->journal = app(Journal::class);
        $this->buquages = app(BuquagesDeService::class);
        $this->exports = app(ExportsCompta::class);

        $this->cvis = Pians::factory()->create(['nom' => 'C-vis', 'a_une_caisse' => false]);
        $this->gala = Pians::factory()->create(['nom' => 'Gala', 'a_une_caisse' => false]);
        $this->harpags = Pg::factory()->create();
        $this->serie = $this->donnerRole($this->harpags, [Permission::BuquerPourUnService, Permission::ExporterCompta]);
        $this->serie->update(['entite' => Entite::Asso]);
    }

    private function pg(array $attributs = []): Pg
    {
        $pg = Pg::factory()->create($attributs);
        $this->journal->ouvrirCompte(Entite::Asso, $pg->id);
        $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::ApproEspeces, 50000, Canal::Tresorerie));

        return $pg;
    }

    private function jour(): array
    {
        return [Horloge::local(now())->startOfDay(), Horloge::local(now())->endOfDay()];
    }

    public function test_le_bilan_par_service_donne_buque_annule_et_net(): void
    {
        $a = $this->pg();
        $b = $this->pg();
        $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $a, 2500, 'Pull');
        $annule = $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $b, 1000, 'Pull');
        $this->buquages->buquer($this->harpags, $this->serie, $this->gala, $a, 1500, 'Billet');
        $this->buquages->annulerBuquage($this->harpags, $this->serie, $annule);

        [$debut, $fin] = $this->jour();
        $bilan = $this->exports->bilanParService(Entite::Asso, $debut, $fin);

        $this->assertSame(['C-vis', 'Gala'], $bilan->pluck('service')->all());
        $this->assertSame([3500, 1000, 2500, 2], [$bilan[0]['buque'], $bilan[0]['annule'], $bilan[0]['net'], $bilan[0]['nombre']]);
        $this->assertSame(1500, $bilan[1]['net']);
        $this->assertSame([1500], $this->exports->bilanParService(Entite::Asso, $debut, $fin, $this->gala->id)->pluck('net')->all());
    }

    public function test_la_periode_et_l_entite_filtrent(): void
    {
        $a = $this->pg();
        $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $a, 2500, 'Pull');

        $hier = now()->subDay();
        $this->assertCount(0, $this->exports->bilanParService(Entite::Asso, $hier->copy()->subDays(5), $hier));
        $this->assertCount(1, $this->exports->bilanParService(Entite::Asso, $hier, now()->addDay()));
        $this->assertCount(0, $this->exports->bilanParService(Entite::Mp, $hier, now()->addDay()));
    }

    public function test_les_buquages_hors_canal_harpags_ne_sont_pas_comptes(): void
    {
        $a = $this->pg(); // son appro de 500 € est un crédit « trésorerie », pas harpag's

        [$debut, $fin] = $this->jour();
        $this->assertCount(0, $this->exports->bilanParService(Entite::Asso, $debut, $fin));
        $this->assertSame(1, substr_count($this->exports->mouvementsCsv(Entite::Asso, $debut, $fin), "\r\n"));
        $this->assertNotNull($a);
    }

    public function test_les_ventes_des_bars_sont_exportables_a_part_ou_avec_les_buquages_harpags(): void
    {
        $a = $this->pg();
        $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $a, 2500, 'Pull taille M');
        $conso = $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $a->id, TypeMouvement::Conso, -300, Canal::Caisse, piansId: $this->gala->id));
        // Un appro en caisse n'est pas une vente.
        $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $a->id, TypeMouvement::ApproEspeces, 1000, Canal::Caisse, piansId: $this->gala->id));
        $this->assertNotNull($conso);

        [$debut, $fin] = $this->jour();
        $tout = $this->exports->bilanParService(Entite::Asso, $debut, $fin, null, ExportsCompta::SOURCE_TOUT);
        $this->assertSame(2800, $tout->sum('buque'));
        $this->assertSame(300, $this->exports->bilanParService(Entite::Asso, $debut, $fin, null, ExportsCompta::SOURCE_CAISSE)->sum('buque'));
        $this->assertSame(2500, $this->exports->bilanParService(Entite::Asso, $debut, $fin)->sum('buque'));

        $detail = $this->exports->mouvementsCsv(Entite::Asso, $debut, $fin, null, ExportsCompta::SOURCE_TOUT);
        $this->assertSame(3, substr_count($detail, "\r\n"));
        $this->assertStringContainsString('Caisse du bar', $detail);

        $this->modeService();
        Livewire::test(EcranExports::class)->assertSet('source', 'tout')->assertSee('Ventes des bars')
            ->call('exporterBilan')->assertFileDownloaded();
    }

    public function test_une_vente_ou_un_buquage_annule_par_le_tresorier_compte_comme_annule(): void
    {
        $a = $this->pg();
        $achat = $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $a->id, TypeMouvement::Conso, -300, Canal::Micromarche, piansId: $this->gala->id));
        $pull = $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $a, 2500, 'Pull');
        // Historique des comptes ou contestation acceptée : l'annulation passe par la trésorerie.
        $this->journal->annuler($achat, Canal::Tresorerie, $this->harpags->id, 'Contestation');
        $this->journal->annuler($pull, Canal::Tresorerie, $this->harpags->id, 'Contestation');

        [$debut, $fin] = $this->jour();
        foreach ([ExportsCompta::SOURCE_CAISSE => 300, ExportsCompta::SOURCE_HARPAGS => 2500, ExportsCompta::SOURCE_TOUT => 2800] as $source => $annule) {
            $bilan = $this->exports->bilanParService(Entite::Asso, $debut, $fin, null, $source);
            $this->assertSame([$annule, 0], [$bilan->sum('annule'), $bilan->sum('net')], $source);
        }
        $this->assertStringContainsString('"Trésorerie"', $this->exports->mouvementsCsv(Entite::Asso, $debut, $fin));
    }

    public function test_les_ventes_de_l_e_boutique_sont_dans_les_ventes_des_bars(): void
    {
        $a = $this->pg();
        $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $a->id, TypeMouvement::Conso, -1200, Canal::Mytbk, piansId: $this->cvis->id));

        [$debut, $fin] = $this->jour();
        $this->assertSame(1200, $this->exports->bilanParService(Entite::Asso, $debut, $fin, null, ExportsCompta::SOURCE_CAISSE)->sum('net'));
        $this->assertStringContainsString('"E-boutique"', $this->exports->mouvementsCsv(Entite::Asso, $debut, $fin, null, ExportsCompta::SOURCE_CAISSE));
        $this->assertSame(0, $this->exports->bilanParService(Entite::Asso, $debut, $fin)->sum('net'));
    }

    public function test_un_rechargement_au_bar_annule_ne_compte_pas_comme_une_vente(): void
    {
        $a = $this->pg();
        $appro = $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $a->id, TypeMouvement::ApproEspeces, 1000, Canal::Caisse, piansId: $this->gala->id));
        $this->journal->annuler($appro, Canal::Caisse, $this->harpags->id, 'Erreur');

        [$debut, $fin] = $this->jour();
        $this->assertCount(0, $this->exports->bilanParService(Entite::Asso, $debut, $fin, null, ExportsCompta::SOURCE_CAISSE));
    }

    public function test_le_detail_des_mouvements_est_complet_et_protege(): void
    {
        $a = $this->pg(['buque' => '=cmd', 'fams' => '92-1', 'promo' => '225']);
        $m = $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $a, 2500, 'Pull taille M');
        $this->buquages->annulerBuquage($this->harpags, $this->serie, $m);

        [$debut, $fin] = $this->jour();
        $csv = $this->exports->mouvementsCsv(Entite::Asso, $debut, $fin);
        $lignes = explode("\r\n", trim($csv));

        $this->assertStringStartsWith("\u{FEFF}\"N°\";\"Date\";\"Type\";\"Service\"", $lignes[0]);
        $this->assertCount(3, $lignes);
        $this->assertStringContainsString('"Buquage pour un service";"C-vis";"\'=cmd";"92-1";"225";"-25,00"', $lignes[1]);
        $this->assertStringContainsString("Harpag's (C-vis) : Pull taille M", $lignes[1]);
        $this->assertStringContainsString('"Annulation";"C-vis"', $lignes[2]);
        $this->assertStringContainsString('"25,00"', $lignes[2]);
        $this->assertStringEndsWith('"'.$m->id.'"', $lignes[2]);
    }

    public function test_le_detail_et_le_bilan_se_recoupent(): void
    {
        $pgs = [$this->pg(), $this->pg(), $this->pg()];
        foreach ($pgs as $i => $pg) {
            $this->buquages->buquer($this->harpags, $this->serie, $i % 2 ? $this->cvis : $this->gala, $pg, 1000 * ($i + 1), 'x');
        }

        [$debut, $fin] = $this->jour();
        $somme = 0;
        foreach (array_slice(explode("\r\n", trim($this->exports->mouvementsCsv(Entite::Asso, $debut, $fin))), 1) as $ligne) {
            $somme += (int) round(((float) str_replace(',', '.', str_getcsv($ligne, ';', '"', '')[7])) * 100);
        }

        $this->assertSame(-6000, $somme);
        $this->assertSame(6000, $this->exports->bilanParService(Entite::Asso, $debut, $fin)->sum('net'));
        $this->assertStringContainsString('"Total";"3";"60,00";"0,00";"60,00"', $this->exports->bilanCsv(Entite::Asso, $debut, $fin));
    }

    public function test_un_compte_anonymise_n_apparait_pas_avec_son_nom(): void
    {
        $a = $this->pg(['buque' => 'Secret', 'fams' => '1']);
        $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $a, 500, 'x');
        $a->forceFill(['anonymise_le' => now()])->save();

        [$debut, $fin] = $this->jour();
        $csv = $this->exports->mouvementsCsv(Entite::Asso, $debut, $fin);

        $this->assertStringNotContainsString('Secret', $csv);
        $this->assertStringContainsString("Compte anonymisé n° {$a->id}", $csv);
    }

    public function test_les_rechargements_s_exportent_a_part_avec_un_bilan_par_moyen(): void
    {
        $tresorier = Pg::factory()->create();
        $this->donnerRole($tresorier, [Permission::RechargerALAncienne]);
        $a = $this->pg(); // appro « trésorerie » de 500 € (liquide)
        $r = app(Rechargements::class);
        $cheque = $r->crediter($tresorier, $a, Entite::Asso, MoyenDeRechargement::Cheque, 3000, 'n° 1');
        $cb = $r->crediter($tresorier, $a, Entite::Asso, MoyenDeRechargement::CbHarpags, 2000, 'ticket 12');
        $r->annuler($tresorier, $cheque, 'Chèque refusé');
        $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $a->id, TypeMouvement::RechargeCb, 1500, Canal::Prestataire, motif: 'HelloAsso : commande n° 1'));
        $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $a, 2500, 'Pull');

        [$debut, $fin] = $this->jour();

        // La CB des harpag's (canal harpag's) n'est pas un buquage : le bilan harpag's ne la voit pas.
        $this->assertSame([2500, 0], [$this->exports->bilanParService(Entite::Asso, $debut, $fin)->sum('buque'), $this->exports->bilanParService(Entite::Asso, $debut, $fin)->sum('annule')]);
        $this->assertSame(2, substr_count($this->exports->mouvementsCsv(Entite::Asso, $debut, $fin), "\r\n"));

        $bilan = $this->exports->bilanRechargements(Entite::Asso, $debut, $fin)->keyBy('moyen');
        $this->assertSame([3000, 3000, 0, 1], [$bilan['Chèque']['recu'], $bilan['Chèque']['annule'], $bilan['Chèque']['net'], $bilan['Chèque']['nombre']]);
        $this->assertSame(2000, $bilan['CB (TPE des harpag’s)']['net']);
        $this->assertSame(1500, $bilan['HelloAsso (en ligne)']['net']);
        $this->assertSame(50000, $bilan['Liquide']['net']);

        // Le détail et le bilan se recoupent.
        $detail = $this->exports->mouvementsCsv(Entite::Asso, $debut, $fin, null, ExportsCompta::SOURCE_RECHARGEMENTS);
        $this->assertSame(6, substr_count($detail, "\r\n"));
        $this->assertStringContainsString('Chèque : n° 1', $detail);
        $this->assertStringContainsString('"HelloAsso"', $detail);
        $this->assertStringContainsString('"Total";"4";"565,00";"30,00";"535,00"', $this->exports->bilanCsv(Entite::Asso, $debut, $fin, null, ExportsCompta::SOURCE_RECHARGEMENTS));
        $this->assertNotNull($cb);

        $this->modeService();
        Livewire::test(EcranExports::class)->set('source', 'rechargements')
            ->assertSee('HelloAsso (en ligne)')->assertSee('Bilan par moyen (CSV)')
            ->call('exporterBilan')->assertFileDownloaded()
            ->call('exporterMouvements')->assertRedirectContains('mouvements.csv');
    }

    public function test_les_buquages_libres_s_exportent_a_part_avec_un_bilan_debits_credits(): void
    {
        $tresorier = Pg::factory()->create();
        $this->donnerRole($tresorier, [Permission::BuquageLibre]);
        $a = $this->pg();
        $libres = app(BuquagesLibres::class);
        $pull = $libres->buquer($tresorier, $a, Entite::Asso, BuquagesLibres::DEBIT, 2500, 'Pull taille M', 'Commande du gala');
        $libres->buquer($tresorier, $a, Entite::Asso, BuquagesLibres::DEBIT, 1000, 'Verre cassé', 'Casse au foy’s');
        $rendu = $libres->buquer($tresorier, $a, Entite::Asso, BuquagesLibres::CREDIT, 400, 'Trop-perçu', 'Erreur de prix');
        $libres->annuler($tresorier, $pull, 'Mauvaise personne');
        $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $a, 700, 'Pull');

        [$debut, $fin] = $this->jour();

        // Les bilans harpag's et caisse ne les voient pas.
        $this->assertSame(700, $this->exports->bilanParService(Entite::Asso, $debut, $fin, null, ExportsCompta::SOURCE_TOUT)->sum('net'));
        $this->assertSame([], $this->exports->bilanParService(Entite::Asso, $debut, $fin, null, ExportsCompta::SOURCE_LIBRES)->all());

        $bilan = $this->exports->bilanLibres(Entite::Asso, $debut, $fin)->keyBy('sens');
        $this->assertSame(['sens' => 'Débits', 'nombre' => 2, 'montant' => 3500, 'annule' => 2500, 'net' => 1000], $bilan['Débits']);
        $this->assertSame(['sens' => 'Crédits', 'nombre' => 1, 'montant' => 400, 'annule' => 0, 'net' => 400], $bilan['Crédits']);

        // Le détail : 3 buquages + 1 annulation, avec l'auteur, le type et le motif.
        $detail = $this->exports->mouvementsCsv(Entite::Asso, $debut, $fin, null, ExportsCompta::SOURCE_LIBRES);
        $this->assertSame(5, substr_count($detail, "\r\n"));
        $this->assertStringContainsString('"Buquage libre"', $detail);
        $this->assertStringContainsString('Pull taille M (motif : Commande du gala)', $detail);
        $this->assertStringContainsString('"Trésorerie"', $detail);
        $this->assertStringContainsString($tresorier->nomAffiche(), $detail);
        $this->assertStringContainsString('"Débits";"2";"35,00";"25,00";"10,00"', $this->exports->bilanCsv(Entite::Asso, $debut, $fin, null, ExportsCompta::SOURCE_LIBRES));
        $this->assertNotNull($rendu);

        $this->modeService();
        Livewire::test(EcranExports::class)->set('source', 'libres')
            ->assertSee('Crédits')->assertSee('Bilan débits / crédits (CSV)')
            ->call('exporterBilan')->assertFileDownloaded()
            ->call('exporterMouvements')->assertRedirectContains('mouvements.csv');
    }

    // --- Écran ---------------------------------------------------------------------------

    private function modeService(): void
    {
        $this->actingAs($this->harpags)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $this->harpags->id)->value('id')]);
    }

    public function test_l_ecran_affiche_le_bilan_et_telecharge_les_exports(): void
    {
        $a = $this->pg();
        $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $a, 2500, 'Pull');
        $this->modeService();

        Livewire::test(EcranExports::class)
            ->assertSee('C-vis')->assertSee('25,00')
            ->call('exporterBilan')->assertFileDownloaded()
            ->call('exporterMouvements')->assertRedirectContains('mouvements.csv');

        $jour = Horloge::aujourdhui();
        $adresse = fn (array $de = []) => route('service.exports-compta.mouvements', $de + ['debut' => $jour, 'fin' => $jour, 'source' => 'harpags']);
        $reponse = $this->get($adresse())->assertOk()->assertDownload("mouvements-compta-asso-$jour-$jour.csv");
        $this->assertStringContainsString('"-25,00"', $reponse->streamedContent());
        $this->assertSame('harpags.export_mouvements', Historique::latest('id')->first()->action);

        $this->get($adresse(['source' => 'nimporte']))->assertSessionHasErrors('source');
        $this->get($adresse(['fin' => '2020-01-01']))->assertSessionHasErrors('fin');
    }

    public function test_le_fichier_des_mouvements_exige_la_permission_et_ne_sort_que_son_entite(): void
    {
        $a = $this->pg();
        $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $a, 2500, 'Pull');
        $adresse = route('service.exports-compta.mouvements', ['debut' => Horloge::aujourdhui(), 'fin' => Horloge::aujourdhui(), 'source' => 'tout', 'service' => $this->cvis->id]);
        $this->actingAs($this->harpags)->get($adresse)->assertForbidden(); // pas en mode service

        $mp = Pg::factory()->create();
        $this->donnerRole($mp, [Permission::ExporterCompta])->update(['entite' => Entite::Mp]);
        $this->actingAs($mp)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $mp->id)->value('id')]);
        $this->assertStringNotContainsString('Pull', $this->get($adresse)->assertOk()->streamedContent());
    }

    public function test_dates_invalides_ou_inversees_refusees(): void
    {
        $this->modeService();

        Livewire::test(EcranExports::class)
            ->set('debut', 'pas une date')->call('exporterBilan')->assertSet('erreur', 'Choisis deux dates valides.')
            ->set('debut', now()->toDateString())->set('fin', now()->subDay()->toDateString())->call('exporterMouvements')->assertSet('erreur', 'La fin est avant le début.');
    }

    public function test_l_ecran_exige_la_permission_et_une_entite(): void
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::ExporterCompta]); // sans entité
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);
        Livewire::test(EcranExports::class)->assertForbidden();

        $autre = Pg::factory()->create();
        $role = $this->donnerRole($autre, [Permission::VoirNegatss]);
        $role->update(['entite' => Entite::Asso]);
        $this->actingAs($autre)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $autre->id)->value('id')]);
        Livewire::test(EcranExports::class)->assertForbidden();
    }

    // --- Modèles CSV : chaque import propose le sien ---------------------------------------

    public function test_chaque_import_propose_un_modele_que_son_aperçu_comprend(): void
    {
        // Import de comptes : le modèle a les colonnes attendues, et une ligne d'exemple lisible.
        $comptes = LecteurTableur::lireCsv(ImportDeComptes::modeleCsv());
        $this->assertSame(ImportDeComptes::COLONNES, array_keys($comptes[0]));

        // Import de buquages : idem, et l'aperçu n'y voit aucune colonne manquante.
        $buquages = LecteurTableur::lireCsv(BuquagesDeService::modeleCsv());
        $this->assertSame(BuquagesDeService::COLONNES, array_keys($buquages[0]));
        $apercu = $this->buquages->apercu($this->serie, $this->cvis, BuquagesDeService::modeleCsv());
        $this->assertNull($apercu['erreur_globale']);
    }

    public function test_les_pages_d_import_proposent_le_telechargement_du_modele(): void
    {
        $this->get('/service/harpags/modele.csv')->assertRedirect(); // pas connecté

        $this->actingAs($this->adminIresam());
        $this->get('/admin/import-comptes')->assertOk()->assertSee(route('admin.import-comptes.modele'));
        $this->get('/admin/import-comptes/modele.csv')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $this->modeService();
        $this->get('/service/harpags/buquer')->assertOk()->assertSee(route('harpags.modele'));
        $this->get('/service/harpags/modele.csv')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }
}
