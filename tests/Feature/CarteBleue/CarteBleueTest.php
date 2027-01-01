<?php

namespace Tests\Feature\CarteBleue;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\LecteurTableur;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\CarteBleue\BudgetCb;
use App\Domaines\CarteBleue\CarteBancaire;
use App\Domaines\CarteBleue\CarteBleue;
use App\Domaines\CarteBleue\CarteBleueRefusee;
use App\Domaines\CarteBleue\DepenseCb;
use App\Domaines\CarteBleue\LigneReleve;
use App\Domaines\CarteBleue\PretCarte;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Justificatifs\Justificatif;
use App\Domaines\Justificatifs\JustificatifRefuse;
use App\Domaines\Justificatifs\Justificatifs;
use App\Domaines\Justificatifs\StatutJustificatif;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Rgpd\ExportDonnees;
use App\Livewire\CarteBleue\Budgets;
use App\Livewire\CarteBleue\Depenses;
use App\Livewire\CarteBleue\Releve;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/**
 * La carte bleue de l'asso : prêt, dépenses avec pièce, relevé bancaire
 * rapproché, budgets, exports.
 */
class CarteBleueTest extends TestCase
{
    use RefreshDatabase;

    private CarteBleue $carte;

    private Pg $harpags;

    private Pg $tresorier;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->carte = app(CarteBleue::class);

        $this->harpags = Pg::factory()->create();
        $this->donnerRole($this->harpags, [Permission::DeclarerDepenseCb])->update(['entite' => Entite::Asso]);

        $this->tresorier = Pg::factory()->create();
        $this->donnerRole($this->tresorier, [Permission::GererCarteBleue])->update(['entite' => Entite::Asso]);
    }

    private function photo(string $nom = 'ticket.png'): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($nom, $png);
    }

    private function declarer(int $montant = 5420, ?string $date = null, string $commercant = 'Metro', ?Pg $par = null): DepenseCb
    {
        return $this->carte->declarer($par ?? $this->harpags, $montant, $date ?? now()->toDateString(), $commercant, 'Courses du gala', null, $this->photo(), false, null);
    }

    private function releve(string ...$lignes): string
    {
        return "Date;Libellé;Montant\r\n".implode("\r\n", $lignes)."\r\n";
    }

    private function enModeService(Pg $pg): void
    {
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);
    }

    // --- Droits ---------------------------------------------------------------------------------------

    public function test_il_faut_un_role_de_l_asso_pour_declarer(): void
    {
        $this->expectException(CarteBleueRefusee::class);
        $this->declarer(par: Pg::factory()->create());
    }

    public function test_un_role_mp_ne_peut_pas_declarer(): void
    {
        $mp = Pg::factory()->create();
        $this->donnerRole($mp, [Permission::DeclarerDepenseCb, Permission::GererCarteBleue])->update(['entite' => Entite::Mp]);

        $this->assertFalse($this->carte->peutDeclarer($mp));
        $this->assertFalse($this->carte->peutGerer($mp));
    }

    public function test_declarer_ne_donne_pas_le_droit_de_gerer(): void
    {
        $this->assertTrue($this->carte->peutDeclarer($this->harpags));
        $this->assertFalse($this->carte->peutGerer($this->harpags));
        $this->assertTrue($this->carte->peutDeclarer($this->tresorier));
    }

    // --- Dépenses ---------------------------------------------------------------------------------------

    public function test_une_depense_exige_sa_piece(): void
    {
        try {
            $this->carte->declarer($this->harpags, 5420, now()->toDateString(), 'Metro', 'Courses', null, null, false, null);
            $this->fail('La pièce est obligatoire.');
        } catch (JustificatifRefuse) {
            $this->assertSame(0, DepenseCb::count());
        }
    }

    public function test_une_depense_declaree_a_sa_piece_et_son_historique(): void
    {
        $budget = $this->carte->creerBudget($this->tresorier, 'Gala', 50000);
        $d = $this->carte->declarer($this->harpags, 5420, now()->toDateString(), 'Metro', 'Courses du gala', $budget->id, $this->photo(), false, null);

        $j = Justificatif::where('depense_cb_id', $d->id)->firstOrFail();
        $this->assertSame(5420, $j->montant_ttc_centimes);
        $this->assertSame(Entite::Asso, $j->entite);
        $this->assertNull($j->bon_reception_id);
        $this->assertSame($budget->id, $d->budget_id);
        $this->assertDatabaseHas('historique', ['action' => 'carte_bleue.depense_declaree']);
    }

    public function test_ticket_perdu_avec_motif(): void
    {
        $d = $this->carte->declarer($this->harpags, 1000, now()->toDateString(), 'Boulangerie', 'Viennoiseries', null, null, true, 'Pas de ticket donné');

        $this->assertTrue($d->justificatif->ticket_perdu);
    }

    public function test_les_champs_de_la_depense_sont_controles(): void
    {
        $cas = [
            [0, now()->toDateString(), 'Metro', 'Courses'],
            // Demain à l'école : entre minuit et 1 h ou 2 h, la date UTC est encore celle de la veille.
            [100, Horloge::local(now())->addDay()->toDateString(), 'Metro', 'Courses'],
            [100, 'pas une date', 'Metro', 'Courses'],
            [100, now()->toDateString(), 'M', 'Courses'],
            [100, now()->toDateString(), 'Metro', 'ab'],
        ];
        foreach ($cas as [$montant, $date, $commercant, $motif]) {
            try {
                $this->carte->declarer($this->harpags, $montant, $date, $commercant, $motif, null, $this->photo(), false, null);
                $this->fail("Aurait dû être refusé : $montant $date $commercant $motif");
            } catch (CarteBleueRefusee) {
            }
        }
        $this->assertSame(0, DepenseCb::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_apres_minuit_on_declare_la_depense_du_jour(): void
    {
        // 0 h 30 à l'école, le 1er août : la base (UTC) est encore le 31 juillet.
        $this->travelTo(Carbon::parse('2026-07-31 22:30:00', 'UTC'));
        $this->enModeService($this->tresorier);

        $this->assertSame('2026-08-01', $this->declarer(date: '2026-08-01')->depense_le->toDateString());
        Livewire::actingAs($this->tresorier)->test(Depenses::class)
            ->assertSet('date', '2026-08-01')->assertSet('debut', '2026-08-01')->assertSet('fin', '2026-08-01');

        $this->expectException(CarteBleueRefusee::class);
        $this->declarer(date: '2026-08-02');
    }

    public function test_la_meme_depense_renvoyee_apres_une_coupure_ne_compte_pas_deux_fois(): void
    {
        $premiere = $this->declarer();

        try {
            $this->declarer();
            $this->fail('La même dépense est déjà déclarée.');
        } catch (CarteBleueRefusee $e) {
            $this->assertStringContainsString("n° {$premiere->id}", $e->getMessage());
        }
        $this->carte->retirer($this->harpags, $premiere);
        $this->declarer();
        $this->declarer(5421);

        $this->assertSame(3, DepenseCb::count());
    }

    public function test_un_budget_ferme_est_refuse(): void
    {
        $budget = $this->carte->creerBudget($this->tresorier, 'Vieux', 1000);
        $this->carte->basculerBudget($this->tresorier, $budget);

        $this->expectException(CarteBleueRefusee::class);
        $this->carte->declarer($this->harpags, 100, now()->toDateString(), 'Metro', 'Courses', $budget->id, $this->photo(), false, null);
    }

    public function test_retirer_puis_retablir_une_depense(): void
    {
        $d = $this->declarer();

        $this->carte->retirer($this->harpags, $d);
        $this->assertNotNull($d->fresh()->annulee_le);

        $this->carte->retablir($this->harpags, $d);
        $this->assertNull($d->fresh()->annulee_le);

        try {
            $this->carte->retablir($this->harpags, $d);
            $this->fail('Elle n’est plus retirée.');
        } catch (CarteBleueRefusee) {
        }
    }

    public function test_on_ne_retire_pas_la_depense_d_un_autre_sauf_gestionnaire(): void
    {
        $d = $this->declarer();
        $autre = Pg::factory()->create();
        $this->donnerRole($autre, [Permission::DeclarerDepenseCb])->update(['entite' => Entite::Asso]);

        try {
            $this->carte->retirer($autre, $d);
            $this->fail('Interdit.');
        } catch (CarteBleueRefusee) {
        }

        $this->carte->retirer($this->tresorier, $d);
        $this->assertNotNull($d->fresh()->annulee_le);
    }

    public function test_une_depense_rapprochee_ou_verifiee_ne_se_retire_pas(): void
    {
        $d = $this->declarer();
        app(Justificatifs::class)->verifier($this->tresorier, $d->justificatif);

        try {
            $this->carte->retirer($this->harpags, $d);
            $this->fail('La pièce est vérifiée.');
        } catch (CarteBleueRefusee) {
        }

        app(Justificatifs::class)->annulerLaDecision($this->tresorier, $d->justificatif);
        $this->carte->importerReleve($this->tresorier, $this->releve(now()->format('d/m/Y').';CB METRO;-54,20'), 'releve.csv');

        $this->expectException(CarteBleueRefusee::class);
        $this->carte->retirer($this->harpags, $d);
    }

    public function test_le_tresorier_verifie_la_piece_et_pas_un_harpags_de_bar(): void
    {
        $d = $this->declarer();
        $justificatifs = app(Justificatifs::class);

        $verificateur = Pg::factory()->create();
        $this->donnerRole($verificateur, [Permission::VerifierJustificatifs])->update(['entite' => Entite::Asso]);

        try {
            $justificatifs->verifier($verificateur, $d->justificatif);
            $this->fail('Seuls ceux qui gèrent la carte vérifient ses pièces.');
        } catch (JustificatifRefuse) {
        }

        $justificatifs->verifier($this->tresorier, $d->justificatif);
        $this->assertSame(StatutJustificatif::Verifie, $d->justificatif->fresh()->statut);
    }

    public function test_remplacer_la_piece_apres_un_a_refaire(): void
    {
        $d = $this->declarer();
        app(Justificatifs::class)->demanderUneAutre($this->tresorier, $d->justificatif, 'Flou');

        $this->carte->remplacerLaPiece($this->harpags, $d, $this->photo('bis.png'), 5420, false, null);

        $this->assertSame(StatutJustificatif::AVerifier, $d->fresh()->justificatif->statut);
        $this->assertSame(1, Justificatif::where('depense_cb_id', $d->id)->count());
    }

    public function test_les_pieces_de_la_carte_ne_sont_pas_dans_les_justificatifs_de_stock(): void
    {
        $this->declarer();

        $this->assertCount(0, app(Justificatifs::class)->liste(Entite::Asso));
    }

    public function test_la_piece_se_voit_par_ceux_de_la_carte(): void
    {
        $d = $this->declarer();
        $justificatifs = app(Justificatifs::class);

        $this->assertTrue($justificatifs->peutVoir($this->tresorier, $d->justificatif));
        $this->assertTrue($justificatifs->peutVoir($this->harpags, $d->justificatif));
        $this->assertFalse($justificatifs->peutVoir(Pg::factory()->create(), $d->justificatif));
        $this->actingAs($this->tresorier)->get(route('justificatifs.voir', $d->justificatif))->assertOk();
    }

    // --- Prêt ---------------------------------------------------------------------------------------------

    public function test_pret_et_retour_de_la_carte(): void
    {
        $this->assertNull($this->carte->detenteur());

        $pret = $this->carte->preter($this->tresorier, $this->harpags, 'Courses');
        $this->assertSame($this->harpags->id, $this->carte->detenteur()->pg_id);

        try {
            $this->carte->preter($this->tresorier, Pg::factory()->create());
            $this->fail('Une seule personne à la fois.');
        } catch (CarteBleueRefusee) {
        }

        $this->carte->rendre($this->tresorier, $pret);
        $this->assertNull($this->carte->detenteur());

        $this->carte->annulerLeRetour($this->tresorier, $pret->fresh());
        $this->assertNotNull($this->carte->detenteur());
        $this->assertDatabaseHas('historique', ['action' => 'carte_bleue.retour_annule']);
    }

    public function test_seul_un_gestionnaire_prete_la_carte(): void
    {
        $this->expectException(CarteBleueRefusee::class);
        $this->carte->preter($this->harpags, $this->harpags);
    }

    // --- Relevé -------------------------------------------------------------------------------------------

    public function test_le_modele_de_releve_est_compris_par_l_apercu(): void
    {
        $lignes = LecteurTableur::lireCsv(CarteBleue::modeleReleveCsv());
        $this->assertSame(['date', 'libelle', 'montant'], array_keys($lignes[0]));

        $apercu = $this->carte->apercuReleve(CarteBleue::modeleReleveCsv());
        $this->assertSame([], $apercu['erreurs']);
        $this->assertSame(5420, $apercu['lignes'][0]['montant']);
        $this->assertSame('2026-12-11', $apercu['lignes'][0]['date']);
    }

    public function test_la_page_du_releve_propose_le_modele(): void
    {
        $this->actingAs($this->tresorier)->get('/service/carte-bleue/modele.csv')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $this->enModeService($this->tresorier);
        $this->get('/service/carte-bleue/releve')->assertOk()->assertSee(route('service.carte-bleue.modele'));
    }

    public function test_l_apercu_signale_les_erreurs_et_ignore_les_credits(): void
    {
        $apercu = $this->carte->apercuReleve($this->releve('pas une date;X;-1,00', '11/12/2026;;-1,00', '11/12/2026;Y;abc', '11/12/2026;REMBOURSEMENT;25,00', '11/12/2026;Z;-3,00'));

        $this->assertCount(3, $apercu['erreurs']);
        $this->assertSame(1, $apercu['credits']);
        $this->assertCount(1, $apercu['lignes']);
    }

    public function test_les_colonnes_debit_credit_sont_comprises(): void
    {
        $apercu = $this->carte->apercuReleve("Date;Libellé;Débit;Crédit\r\n11/12/2026;METRO;54,20;\r\n12/12/2026;VIREMENT;;100,00\r\n");

        $this->assertSame([], $apercu['erreurs']);
        $this->assertCount(1, $apercu['lignes']);
        $this->assertSame(5420, $apercu['lignes'][0]['montant']);
        $this->assertSame(1, $apercu['credits']);
    }

    public function test_les_credits_ecrits_a_la_facon_des_banques_sont_ignores(): void
    {
        $zero = $this->carte->apercuReleve("Date;Libellé;Débit;Crédit\r\n10/12/2026;VIR ASSO;0,00;150,00\r\n10/12/2026;CB METRO;54,20;0,00\r\n");
        $signe = $this->carte->apercuReleve($this->releve('10/12/2026;VIR ASSO;+150,00', '10/12/2026;CB METRO;-54,20'));

        foreach ([$zero, $signe] as $apercu) {
            $this->assertSame([], $apercu['erreurs']);
            $this->assertSame([1, [5420]], [$apercu['credits'], array_column($apercu['lignes'], 'montant')]);
        }
    }

    public function test_un_releve_ou_les_debits_sont_positifs_dit_quoi_corriger(): void
    {
        $this->expectExceptionMessage('signe moins');
        $this->carte->importerReleve($this->tresorier, $this->releve('10/12/2026;CB METRO;54,20'), 'r.csv');
    }

    public function test_un_releve_avec_erreur_n_importe_rien(): void
    {
        try {
            $this->carte->importerReleve($this->tresorier, $this->releve('11/12/2026;OK;-1,00', 'oups;KO;-2,00'), 'r.csv');
            $this->fail('Tout ou rien.');
        } catch (CarteBleueRefusee) {
        }

        $this->assertSame(0, LigneReleve::count());
    }

    public function test_le_meme_fichier_ne_s_importe_qu_une_fois_et_les_lignes_connues_sont_sautees(): void
    {
        $contenu = $this->releve('10/12/2026;CB A;-10,00', '11/12/2026;CB B;-20,00');
        $this->carte->importerReleve($this->tresorier, $contenu, 'a.csv');
        $this->assertSame(2, LigneReleve::count());

        try {
            $this->carte->importerReleve($this->tresorier, $contenu, 'a.csv');
            $this->fail('Déjà importé.');
        } catch (CarteBleueRefusee) {
        }

        $this->carte->importerReleve($this->tresorier, $this->releve('11/12/2026;CB B;-20,00', '12/12/2026;CB C;-30,00'), 'b.csv');
        $this->assertSame(3, LigneReleve::count());
    }

    public function test_deux_lignes_identiques_d_un_meme_fichier_restent_deux_lignes(): void
    {
        $this->carte->importerReleve($this->tresorier, $this->releve('11/12/2026;CB CAFE;-2,00', '11/12/2026;CB CAFE;-2,00'), 'a.csv');

        $this->assertSame(2, LigneReleve::count());
    }

    public function test_seul_un_gestionnaire_importe(): void
    {
        $this->expectException(CarteBleueRefusee::class);
        $this->carte->importerReleve($this->harpags, $this->releve('11/12/2026;CB A;-10,00'), 'a.csv');
    }

    // --- Rapprochement -----------------------------------------------------------------------------------------

    public function test_le_rapprochement_automatique_prend_le_meme_montant_a_la_date_la_plus_proche(): void
    {
        $proche = $this->declarer(5420, '2026-12-10');
        $loin = $this->declarer(5420, '2026-12-08');
        $autreMontant = $this->declarer(1000, '2026-12-10');

        $this->carte->importerReleve($this->tresorier, $this->releve('11/12/2026;CB METRO;-54,20'), 'r.csv');

        $ligne = LigneReleve::firstOrFail();
        $this->assertSame($proche->id, $ligne->depense_cb_id);
        $this->assertTrue($ligne->rapprochee_auto);
        $this->assertNull($loin->fresh()->ligne);
        $this->assertNull($autreMontant->fresh()->ligne);
    }

    public function test_la_ligne_du_jour_meme_passe_avant_une_ligne_plus_ancienne(): void
    {
        $depense = $this->declarer(2000, '2026-12-12');

        $this->carte->importerReleve($this->tresorier, $this->releve('10/12/2026;CB INCONNU;-20,00', '12/12/2026;CB METRO;-20,00'), 'r.csv');

        $this->assertSame('CB METRO', LigneReleve::where('depense_cb_id', $depense->id)->value('libelle'));
        $this->assertSame(['CB INCONNU'], $this->carte->anomalies()['sans_depense']->pluck('libelle')->all());
    }

    public function test_un_rapprochement_defait_a_la_main_ne_revient_pas_au_releve_suivant(): void
    {
        $fausse = $this->declarer(2000, '2026-12-10');
        $this->carte->importerReleve($this->tresorier, $this->releve('11/12/2026;CB AUTRE;-20,00'), 'r.csv');
        $ligne = LigneReleve::firstOrFail();
        $this->carte->defaireLeRapprochement($this->tresorier, $ligne);

        $this->carte->importerReleve($this->tresorier, $this->releve('20/12/2026;CB CAFE;-5,00'), 'r2.csv');
        $this->assertNull($ligne->fresh()->depense_cb_id);

        // La bonne dépense, déclarée après, est prise ; et la main reste au trésorier.
        $bonne = $this->declarer(2000, '2026-12-11');
        $this->assertSame(1, $this->carte->rapprocher($this->tresorier));
        $this->assertSame($bonne->id, $ligne->fresh()->depense_cb_id);
        $this->carte->defaireLeRapprochement($this->tresorier, $ligne->fresh());
        $this->carte->rapprocherAMain($this->tresorier, $ligne, $fausse);
        $this->assertSame($fausse->id, $ligne->fresh()->depense_cb_id);
    }

    public function test_une_depense_ne_sert_qu_une_fois(): void
    {
        $this->declarer(500, '2026-12-10');

        $this->carte->importerReleve($this->tresorier, $this->releve('10/12/2026;CB CAFE;-5,00', '10/12/2026;CB CAFE BIS;-5,00'), 'r.csv');

        $this->assertSame(1, LigneReleve::whereNotNull('depense_cb_id')->count());
        $this->assertSame(1, LigneReleve::whereNull('depense_cb_id')->count());
    }

    public function test_hors_tolerance_pas_de_rapprochement_puis_reglage_elargi(): void
    {
        $this->declarer(500, '2026-12-01');
        $this->carte->importerReleve($this->tresorier, $this->releve('10/12/2026;CB CAFE;-5,00'), 'r.csv');
        $this->assertNull(LigneReleve::firstOrFail()->depense_cb_id);

        Reglages::definir('carte_bleue.tolerance_jours', 15, $this->tresorier->id);
        $this->assertSame(1, $this->carte->rapprocher($this->tresorier));
        $this->assertNotNull(LigneReleve::firstOrFail()->depense_cb_id);
    }

    public function test_une_depense_retiree_ne_se_rapproche_pas(): void
    {
        $d = $this->declarer(500, '2026-12-10');
        $this->carte->retirer($this->harpags, $d);

        $this->carte->importerReleve($this->tresorier, $this->releve('10/12/2026;CB CAFE;-5,00'), 'r.csv');

        $this->assertNull(LigneReleve::firstOrFail()->depense_cb_id);
    }

    public function test_rapprochement_a_la_main_avec_ecart_puis_retour_en_arriere(): void
    {
        $d = $this->declarer(5000, '2026-12-10');
        $this->carte->importerReleve($this->tresorier, $this->releve('10/12/2026;CB METRO;-54,20'), 'r.csv');
        $ligne = LigneReleve::firstOrFail();
        $this->assertNull($ligne->depense_cb_id);

        $this->carte->rapprocherAMain($this->tresorier, $ligne, $d);

        $this->assertSame($d->id, $ligne->fresh()->depense_cb_id);
        $this->assertCount(1, $this->carte->anomalies()['ecarts']);
        $this->assertCount(0, $this->carte->anomalies()['sans_depense']);

        $this->carte->defaireLeRapprochement($this->tresorier, $ligne->fresh());
        $this->assertNull($ligne->fresh()->depense_cb_id);
        $this->assertCount(1, $this->carte->anomalies()['sans_depense']);
    }

    public function test_une_ligne_ou_une_depense_ne_se_rapproche_pas_deux_fois(): void
    {
        $d = $this->declarer(500, '2026-12-10');
        $this->carte->importerReleve($this->tresorier, $this->releve('10/12/2026;A;-5,00', '10/12/2026;B;-7,00'), 'r.csv');
        [$a, $b] = [LigneReleve::where('libelle', 'A')->firstOrFail(), LigneReleve::where('libelle', 'B')->firstOrFail()];
        $this->assertSame($d->id, $a->depense_cb_id);

        $this->expectException(CarteBleueRefusee::class);
        $this->carte->rapprocherAMain($this->tresorier, $b, $d);
    }

    public function test_les_anomalies_des_trois_sortes(): void
    {
        $this->declarer(500, now()->subDays(20)->toDateString()); // déclarée, jamais au relevé
        $this->carte->importerReleve($this->tresorier, $this->releve(now()->format('d/m/Y').';CB INCONNU;-9,00'), 'r.csv');

        $anomalies = $this->carte->anomalies();

        $this->assertCount(1, $anomalies['sans_depense']);
        $this->assertCount(1, $anomalies['absentes_du_releve']);
        $this->assertCount(0, $anomalies['ecarts']);
    }

    public function test_une_depense_recente_n_est_pas_encore_absente_du_releve(): void
    {
        $this->declarer(500, now()->toDateString());

        $this->assertCount(0, $this->carte->anomalies()['absentes_du_releve']);
    }

    // --- Budgets ----------------------------------------------------------------------------------------------------

    public function test_le_budget_consomme_les_depenses_non_retirees(): void
    {
        $budget = $this->carte->creerBudget($this->tresorier, 'Gala', 10000);
        $this->carte->declarer($this->harpags, 6000, now()->toDateString(), 'Metro', 'Courses', $budget->id, $this->photo(), false, null);
        $retiree = $this->carte->declarer($this->harpags, 3000, now()->toDateString(), 'Leclerc', 'Courses', $budget->id, $this->photo(), false, null);
        $this->carte->declarer($this->harpags, 9999, now()->toDateString(), 'Autre', 'Hors budget', null, $this->photo(), false, null);
        $this->carte->retirer($this->harpags, $retiree);

        $bilan = $this->carte->bilanDesBudgets()->first();

        $this->assertSame(6000, $bilan['consomme']);
        $this->assertSame(4000, $bilan['reste']);
        $this->assertFalse($bilan['depasse']);

        $this->carte->declarer($this->harpags, 5000, now()->toDateString(), 'Metro', 'Encore', $budget->id, $this->photo(), false, null);
        $this->assertTrue($this->carte->bilanDesBudgets()->first()['depasse']);
    }

    public function test_les_budgets_se_controlent_et_se_modifient(): void
    {
        $budget = $this->carte->creerBudget($this->tresorier, 'Gala', 10000, '2027-01-01', '2027-03-01');
        $this->carte->modifierBudget($this->tresorier, $budget, 'Gala 2027', 20000);
        $this->assertSame(20000, $budget->fresh()->montant_centimes);

        foreach ([['', 100, null, null], ['Gala', 0, null, null], ['Gala', 100, '2027-03-01', '2027-01-01']] as [$nom, $montant, $debut, $fin]) {
            try {
                $this->carte->creerBudget($this->tresorier, $nom, $montant, $debut, $fin);
                $this->fail('Refusé.');
            } catch (CarteBleueRefusee) {
            }
        }
        $this->assertSame(1, BudgetCb::count());
    }

    // --- Exports -------------------------------------------------------------------------------------------------------

    public function test_les_exports_csv_donnent_depenses_et_releve(): void
    {
        $this->declarer(5420, now()->toDateString(), 'Metro');
        $this->carte->importerReleve($this->tresorier, $this->releve(now()->format('d/m/Y').';CB METRO CLUNY;-54,20', now()->format('d/m/Y').';CB SANS DEPENSE;-3,00'), 'r.csv');

        $depenses = $this->carte->csvDepenses();
        $this->assertStringContainsString('Metro', $depenses);
        $this->assertStringContainsString('54,20', $depenses);
        $this->assertStringContainsString('Rapprochée', $depenses);

        $releve = $this->carte->csvReleve();
        $this->assertStringContainsString('CB METRO CLUNY', $releve);
        $this->assertStringContainsString('Justifiée', $releve);
        $this->assertStringContainsString('Sans justification', $releve);
    }

    public function test_l_archive_contient_les_pieces_et_les_deux_csv(): void
    {
        $this->declarer();

        $chemin = $this->carte->archive(now()->startOfMonth(), now()->endOfMonth());
        $this->assertNotNull($chemin);
        $zip = new ZipArchive;
        $zip->open($chemin);
        $noms = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $noms[] = $zip->getNameIndex($i);
        }
        $zip->close();
        @unlink($chemin);

        $this->assertContains('depenses.csv', $noms);
        $this->assertContains('releve.csv', $noms);
        $this->assertCount(3, $noms);
    }

    public function test_pas_d_archive_sans_piece(): void
    {
        $this->assertNull($this->carte->archive(now()->startOfMonth(), now()->endOfMonth()));
    }

    // --- RGPD ---------------------------------------------------------------------------------------------------------------

    public function test_l_export_des_donnees_du_pg_contient_ses_depenses_et_prets(): void
    {
        $this->declarer(5420, now()->toDateString(), 'Metro');
        $this->carte->preter($this->tresorier, $this->harpags);

        $donnees = app(ExportDonnees::class)->pour($this->harpags);

        $this->assertSame('Metro', $donnees['carte_bleue']['depenses_declarees'][0]['commercant']);
        $this->assertCount(1, $donnees['carte_bleue']['prets_de_la_carte']);
        $this->assertSame([], app(ExportDonnees::class)->pour($this->tresorier)['carte_bleue']['depenses_declarees']);
    }

    // --- Écrans -------------------------------------------------------------------------------------------------------------------

    public function test_l_ecran_depenses_declare_et_refuse_sans_piece(): void
    {
        $this->enModeService($this->harpags);

        Livewire::test(Depenses::class)
            ->set('montant', '54,20')->set('commercant', 'Metro')->set('motif', 'Courses du gala')
            ->call('declarer')
            ->assertSet('erreur', fn ($e) => $e !== null);
        $this->assertSame(0, DepenseCb::count());

        Livewire::test(Depenses::class)
            ->set('montant', '54,20')->set('commercant', 'Metro')->set('motif', 'Courses du gala')
            ->set('fichier', $this->photo())
            ->call('declarer')
            ->assertSet('erreur', null)
            ->assertSee('Metro');

        $this->assertSame(5420, DepenseCb::firstOrFail()->montant_centimes);
    }

    public function test_une_depense_du_mois_dernier_se_voit_apres_sa_declaration(): void
    {
        $this->travelTo(Carbon::parse('2026-08-02 12:00:00', 'UTC'));
        $this->enModeService($this->harpags);

        Livewire::test(Depenses::class)
            ->set('montant', '54,20')->set('date', '2026-07-30')->set('commercant', 'Quincaillerie du Pont')->set('motif', 'Vis pour la scène')->set('fichier', $this->photo())
            ->call('declarer')->assertSet('erreur', null)
            ->assertSet('debut', '2026-07-30')->assertSee('Vis pour la scène');
    }

    public function test_l_ecran_depenses_refuse_un_montant_illisible(): void
    {
        $this->enModeService($this->harpags);

        Livewire::test(Depenses::class)
            ->set('montant', 'beaucoup')->set('commercant', 'Metro')->set('motif', 'Courses')->set('fichier', $this->photo())
            ->call('declarer')
            ->assertSet('erreur', 'Montant illisible. Exemple : 54,20');
    }

    public function test_l_ecran_depenses_montre_le_pret_et_les_commandes_du_tresorier(): void
    {
        $this->carte->preter($this->tresorier, $this->harpags);
        $d = $this->declarer();

        $this->enModeService($this->harpags);
        Livewire::test(Depenses::class)->assertSee('Chez ')->assertDontSeeHtml('data-test="verifier"')->assertDontSeeHtml('data-test="exporter-csv"');

        $this->enModeService($this->tresorier);
        Livewire::test(Depenses::class)->assertSeeHtml('data-test="verifier"')->assertSeeHtml('data-test="exporter-csv"')
            ->call('verifier', $d->id);
        $this->assertSame(StatutJustificatif::Verifie, $d->justificatif->fresh()->statut);
    }

    public function test_l_ecran_depenses_est_ferme_sans_role_de_l_asso(): void
    {
        $zident = Pg::factory()->create();
        $this->donnerRole($zident, [Permission::DeclarerDepenseCb]); // pas d'entité : pas une série de l'asso
        $this->enModeService($zident);

        Livewire::test(Depenses::class)->assertForbidden();
    }

    public function test_l_ecran_depenses_telecharge_csv_et_archive(): void
    {
        $this->declarer();
        $this->enModeService($this->tresorier);

        Livewire::test(Depenses::class)->call('exporterCsv')->assertFileDownloaded();
        Livewire::test(Depenses::class)->set('fin', now()->addDays(2)->toDateString())->call('telechargerArchive')->assertRedirectContains('pieces.zip');
        $this->get(route('service.carte-bleue.archive', ['debut' => '2000-01-01', 'fin' => '2100-01-01']))->assertOk()->assertDownload();
        $this->assertDatabaseHas('historique', ['action' => 'carte_bleue.export_archive']);
    }

    public function test_l_ecran_depenses_pret_depuis_l_interface(): void
    {
        $this->enModeService($this->tresorier);

        Livewire::test(Depenses::class)->call('preter', $this->harpags->id)->assertSet('erreur', null);

        $this->assertSame($this->harpags->id, PretCarte::firstOrFail()->pg_id);
    }

    public function test_l_ecran_releve_importe_avec_apercu_puis_rapproche(): void
    {
        $this->declarer(5420, '2026-12-10');
        $this->enModeService($this->tresorier);

        $fichier = UploadedFile::fake()->createWithContent('releve.csv', $this->releve('11/12/2026;CB METRO;-54,20', '12/12/2026;CB SANS;-3,00'));
        Livewire::test(Releve::class)
            ->set('fichier', $fichier)
            ->call('lireLeFichier')
            ->assertSee('2 débits lus')
            ->call('importer')
            // Le message s'accorde : un seul débit rapproché, pas de « s ».
            ->assertSee('2 débits, dont 1 rapproché automatiquement.')
            ->assertSet('erreur', null)
            ->assertSet('contenuImport', '');

        $this->assertSame(2, LigneReleve::count());
        $this->assertSame(1, LigneReleve::whereNotNull('depense_cb_id')->count());
    }

    public function test_l_ecran_releve_rapproche_a_la_main_et_defait(): void
    {
        $d = $this->declarer(5000, '2026-12-10');
        $this->carte->importerReleve($this->tresorier, $this->releve('10/12/2026;CB METRO;-54,20'), 'r.csv');
        $ligne = LigneReleve::firstOrFail();
        $this->enModeService($this->tresorier);

        Livewire::test(Releve::class)
            ->call('rapprocherAMain', $ligne->id)->assertSet('erreur', 'Choisis la dépense qui correspond à cette ligne.')
            ->set("choix.{$ligne->id}", (string) $d->id)
            ->call('rapprocherAMain', $ligne->id)->assertSet('erreur', null);
        $this->assertSame($d->id, $ligne->fresh()->depense_cb_id);

        Livewire::test(Releve::class)->call('defaire', $ligne->id);
        $this->assertNull($ligne->fresh()->depense_cb_id);
    }

    public function test_l_ecran_releve_reste_leger_avec_des_annees_de_lignes_et_de_depenses(): void
    {
        $this->carte->importerReleve($this->tresorier, $this->releve(...array_map(
            fn (int $i) => now()->subDays(100 + $i)->format('d/m/Y').";CB MAGASIN $i;-54,20", range(1, 60),
        )), 'r.csv');
        $modele = $this->declarer(700)->getAttributes();
        unset($modele['id']);
        DepenseCb::insert(array_map(fn (int $i) => ['depense_le' => now()->subDays($i)->toDateString(), 'commercant' => "Depense-$i."] + $modele, range(1, 200)));
        $autre = CarteBancaire::create(['nom' => 'Autre carte', 'actif' => true]);
        DepenseCb::insert(['commercant' => 'Autre-carte.', 'carte_id' => $autre->id, 'depense_le' => now()->subDays(101)->toDateString()] + $modele);
        $this->enModeService($this->tresorier);

        $page = Livewire::test(Releve::class);
        $this->assertSame(50, substr_count($page->html(), 'data-test="ligne"'));
        // Chaque ligne propose les dépenses de sa carte les plus proches en date, pas toutes.
        $this->assertStringContainsString('Depense-110.', $page->html());
        $this->assertStringNotContainsString('Depense-1.', $page->html());
        // Une seule fois : dans « Déclarées mais absentes du relevé », jamais dans les choix d'une ligne.
        $this->assertSame(1, substr_count($page->html(), 'Autre-carte.'));

        $page->call('voirPlus');
        $this->assertSame(60, substr_count($page->html(), 'data-test="ligne"'));
    }

    public function test_l_ecran_releve_est_ferme_a_un_simple_declarant(): void
    {
        $this->enModeService($this->harpags);

        Livewire::test(Releve::class)->assertForbidden();
        Livewire::test(Budgets::class)->assertForbidden();
    }

    public function test_l_ecran_releve_exporte(): void
    {
        $this->carte->importerReleve($this->tresorier, $this->releve('10/12/2026;CB METRO;-54,20'), 'r.csv');
        $this->enModeService($this->tresorier);

        Livewire::test(Releve::class)->call('exporter')->assertFileDownloaded();
    }

    public function test_l_ecran_budgets_cree_modifie_et_ferme(): void
    {
        $this->enModeService($this->tresorier);

        $ecran = Livewire::test(Budgets::class)
            ->set('intitule', 'Gala')->set('montant', '500,00')->call('enregistrer')->assertSet('erreur', null);
        $budget = BudgetCb::firstOrFail();
        $this->assertSame(50000, $budget->montant_centimes);

        $ecran->call('modifier', $budget->id)->assertSet('montant', '500,00')
            ->set('montant', '600,00')->call('enregistrer');
        $this->assertSame(60000, $budget->fresh()->montant_centimes);

        $ecran->call('basculer', $budget->id);
        $this->assertFalse($budget->fresh()->actif);

        $ecran->set('intitule', 'X')->set('montant', 'zéro')->call('enregistrer')->assertSet('erreur', 'Montant illisible. Exemple : 500,00');
    }

    public function test_les_pages_sont_reservees_au_mode_service_de_l_asso(): void
    {
        $this->actingAs(Pg::factory()->create())->get('/service/carte-bleue')->assertForbidden();

        $this->enModeService($this->tresorier);
        $this->get('/service/carte-bleue')->assertOk()->assertSee('Carte bleue de l’asso');
        $this->get('/service/carte-bleue/budgets')->assertOk();
        $this->get('/service')->assertOk()->assertSee('Carte bleue de l’asso');
    }

    // --- Emprunt par n'importe quel PG ---------------------------------------------------------------

    public function test_un_pg_sans_role_declare_et_rend_la_carte_qu_on_lui_a_pretee(): void
    {
        $emprunteur = Pg::factory()->create();
        $this->assertFalse($this->carte->peutDeclarer($emprunteur));

        $pret = $this->carte->preter($this->tresorier, $emprunteur, 'Courses');
        $this->assertTrue($this->carte->peutDeclarer($emprunteur));

        $d = $this->declarer(par: $emprunteur);
        $this->assertSame($emprunteur->id, $d->declarant_pg_id);

        $this->actingAs($emprunteur)->get('/accueil')->assertOk()->assertSee('Tu as la carte bleue de l’asso');
        Livewire::actingAs($emprunteur)->test(Depenses::class)->assertSee('Elle est rendue')->call('rendre', $pret->id)->assertSet('erreur', null);
        $this->assertNull($this->carte->detenteur());

        // Carte rendue, en attente de validation : il peut encore compléter sa saisie.
        $this->assertTrue($this->carte->peutDeclarer($emprunteur));
        $this->carte->retirer($emprunteur, $d);
        $this->assertNotNull($d->fresh()->annulee_le);

        // Une fois le retour validé par le trésorier, plus de nouvelle dépense.
        $this->carte->validerLeRetour($this->tresorier, $pret);
        $this->assertFalse($this->carte->peutDeclarer($emprunteur));
    }

    public function test_le_retour_attend_la_validation_du_tresorier_qui_cloture(): void
    {
        $emprunteur = Pg::factory()->create();
        $pret = $this->carte->preter($this->tresorier, $emprunteur);
        $this->declarer(par: $emprunteur);
        $this->carte->rendre($emprunteur, $pret);

        $this->assertTrue($pret->fresh()->retourEnAttente());
        $this->assertCount(1, $this->carte->retoursAValider());
        $this->assertCount(1, $this->carte->depensesDuPret($pret->fresh()));
        $this->actingAs($emprunteur)->get('/accueil')->assertSee('en attente de validation');

        // Le titulaire ne valide pas lui-même.
        try {
            $this->carte->validerLeRetour($emprunteur, $pret);
            $this->fail('Le titulaire ne valide pas sa propre saisie.');
        } catch (CarteBleueRefusee) {
        }

        $this->enModeService($this->tresorier);
        Livewire::actingAs($this->tresorier)->test(Depenses::class)->assertSee('Retours à valider')->call('validerLeRetour', $pret->id)->assertSet('erreur', null);
        $pret = $pret->fresh();
        $this->assertNotNull($pret->retour_valide_le);
        $this->assertSame($this->tresorier->id, $pret->retour_valide_par_pg_id);
        $this->assertCount(0, $this->carte->retoursAValider());

        // Déjà validé : pas deux fois ; retour en arrière possible.
        try {
            $this->carte->validerLeRetour($this->tresorier, $pret);
            $this->fail('Déjà validé.');
        } catch (CarteBleueRefusee) {
        }
        $this->carte->annulerLaValidation($this->tresorier, $pret);
        $this->assertTrue($pret->fresh()->retourEnAttente());
    }

    public function test_on_ne_valide_pas_une_carte_non_rendue_et_le_titulaire_peut_la_reprendre(): void
    {
        $emprunteur = Pg::factory()->create();
        $pret = $this->carte->preter($this->tresorier, $emprunteur);

        try {
            $this->carte->validerLeRetour($this->tresorier, $pret);
            $this->fail('La carte n’est pas rendue.');
        } catch (CarteBleueRefusee) {
        }

        $this->carte->rendre($emprunteur, $pret);
        $this->carte->annulerLeRetour($emprunteur, $pret->fresh());
        $this->assertNull($pret->fresh()->rendue_le);

        // Une fois validé, seul le trésorier peut revenir en arrière.
        $this->carte->rendre($emprunteur, $pret->fresh());
        $this->carte->validerLeRetour($this->tresorier, $pret->fresh());
        $this->expectException(CarteBleueRefusee::class);
        $this->carte->annulerLeRetour($emprunteur, $pret->fresh());
    }

    public function test_un_emprunteur_ne_gere_rien_d_autre(): void
    {
        $emprunteur = Pg::factory()->create();
        $this->carte->preter($this->tresorier, $emprunteur);

        $this->assertFalse($this->carte->peutGerer($emprunteur));
        $this->expectException(CarteBleueRefusee::class);
        $this->carte->preter($emprunteur, $this->harpags);
    }

    public function test_on_ne_rend_pas_la_carte_d_un_autre(): void
    {
        $emprunteur = Pg::factory()->create();
        $pret = $this->carte->preter($this->tresorier, $emprunteur);

        $this->expectException(CarteBleueRefusee::class);
        $this->carte->rendre(Pg::factory()->create(), $pret);
    }

    // --- Plusieurs cartes ---------------------------------------------------------------------------------

    public function test_on_ajoute_une_carte_et_on_en_controle_le_nom_et_les_chiffres(): void
    {
        $carte = $this->carte->ajouterUneCarte($this->tresorier, 'Carte du bar', '4521');
        $this->assertSame('Carte du bar (…4521)', $carte->libelle());
        $this->assertCount(2, $this->carte->cartes());

        foreach ([['Carte du bar', null], ['X', null], ['Autre', '45'], ['Autre', '4521 4521 4521 4521']] as [$nom, $chiffres]) {
            try {
                $this->carte->ajouterUneCarte($this->tresorier, $nom, $chiffres);
                $this->fail('Refusé.');
            } catch (CarteBleueRefusee) {
            }
        }

        $this->expectException(CarteBleueRefusee::class);
        $this->carte->ajouterUneCarte($this->harpags, 'Pirate');
    }

    public function test_avec_plusieurs_cartes_il_faut_choisir(): void
    {
        $bar = $this->carte->ajouterUneCarte($this->tresorier, 'Carte du bar');
        $defaut = CarteBancaire::where('nom', '<>', 'Carte du bar')->firstOrFail();

        try {
            $this->carte->preter($this->tresorier, $this->harpags);
            $this->fail('Il faut choisir la carte.');
        } catch (CarteBleueRefusee) {
        }
        try {
            $this->declarer();
            $this->fail('Il faut choisir la carte.');
        } catch (CarteBleueRefusee) {
        }

        $this->carte->preter($this->tresorier, $this->harpags, null, $bar->id);
        $this->carte->preter($this->tresorier, Pg::factory()->create(), null, $defaut->id);
        $this->assertCount(2, $this->carte->pretsEnCours());

        try {
            $this->carte->preter($this->tresorier, Pg::factory()->create(), null, $bar->id);
            $this->fail('Déjà prêtée.');
        } catch (CarteBleueRefusee) {
        }
    }

    public function test_celui_qui_a_une_seule_carte_declare_dessus_sans_choisir(): void
    {
        $bar = $this->carte->ajouterUneCarte($this->tresorier, 'Carte du bar');
        $emprunteur = Pg::factory()->create();
        $this->carte->preter($this->tresorier, $emprunteur, null, $bar->id);

        $d = $this->declarer(par: $emprunteur);
        $this->assertSame($bar->id, $d->carte_id);

        $defaut = CarteBancaire::where('nom', '<>', 'Carte du bar')->firstOrFail();
        $autre = $this->carte->declarer($emprunteur, 100, now()->toDateString(), 'Metro', 'Courses', null, $this->photo(), false, null, $defaut->id);
        $this->assertSame($defaut->id, $autre->carte_id);
    }

    public function test_le_rapprochement_ne_melange_pas_les_cartes(): void
    {
        $bar = $this->carte->ajouterUneCarte($this->tresorier, 'Carte du bar');
        $defaut = CarteBancaire::where('nom', '<>', 'Carte du bar')->firstOrFail();
        $d = $this->carte->declarer($this->harpags, 500, '2026-12-10', 'Metro', 'Courses', null, $this->photo(), false, null, $defaut->id);

        $this->carte->importerReleve($this->tresorier, $this->releve('10/12/2026;CB CAFE;-5,00'), 'bar.csv', $bar->id);
        $ligne = LigneReleve::firstOrFail();
        $this->assertSame($bar->id, $ligne->carte_id);
        $this->assertNull($ligne->depense_cb_id);

        try {
            $this->carte->rapprocherAMain($this->tresorier, $ligne, $d);
            $this->fail('Cartes différentes.');
        } catch (CarteBleueRefusee) {
        }

        $this->carte->importerReleve($this->tresorier, $this->releve('10/12/2026;CB CAFE;-5,00'), 'defaut.csv', $defaut->id);
        $this->assertSame($d->id, LigneReleve::where('carte_id', $defaut->id)->firstOrFail()->depense_cb_id);
        $this->assertSame(2, LigneReleve::count());
    }

    public function test_une_carte_pretee_ne_se_desactive_pas_puis_une_carte_desactivee_n_est_plus_proposee(): void
    {
        $bar = $this->carte->ajouterUneCarte($this->tresorier, 'Carte du bar');
        $pret = $this->carte->preter($this->tresorier, $this->harpags, null, $bar->id);

        try {
            $this->carte->basculerLaCarte($this->tresorier, $bar);
            $this->fail('Elle est prêtée.');
        } catch (CarteBleueRefusee) {
        }

        $this->carte->rendre($this->tresorier, $pret);
        $this->carte->basculerLaCarte($this->tresorier, $bar);
        $this->assertFalse($bar->fresh()->actif);
        $this->assertCount(1, $this->carte->cartes());

        $this->expectException(CarteBleueRefusee::class);
        $this->carte->preter($this->tresorier, $this->harpags, null, $bar->id);
    }

    public function test_les_exports_donnent_la_carte(): void
    {
        $this->declarer();

        $this->assertStringContainsString('Carte de l’asso', $this->carte->csvDepenses());
    }

    public function test_l_ecran_ajoute_une_carte_et_en_pret_une_precise(): void
    {
        $this->enModeService($this->tresorier);

        Livewire::test(Depenses::class)
            ->set('nomCarte', 'Carte du bar')->set('chiffresCarte', '4521')->call('ajouterUneCarte')->assertSet('erreur', null)
            ->assertSee('Carte du bar (…4521)')
            ->call('preter', $this->harpags->id)->assertSet('erreur', 'Choisis la carte.')
            ->set('carteDuPret', (string) CarteBancaire::where('nom', 'Carte du bar')->value('id'))
            ->call('preter', $this->harpags->id)->assertSet('erreur', null);

        $this->assertSame('Carte du bar', $this->carte->pretsEnCours()->first()->carte->nom);
    }

    public function test_hors_mode_service_pas_d_onglets_et_la_page_refusee_a_une_sortie(): void
    {
        $this->actingAs($this->tresorier)->get(route('service.carte-bleue'))
            ->assertOk()
            ->assertDontSee('data-test="onglets-carte-bleue"', false);

        $this->actingAs($this->tresorier)->get(route('service.carte-bleue.releve'))
            ->assertForbidden()
            ->assertSee('data-test="retour-accueil"', false)
            ->assertSee('Passe en mode service');
    }

    /** Excel sous Windows enregistre en Windows-1252 : la page répondait par une erreur 500. */
    public function test_un_releve_enregistre_par_excel_sous_windows_se_lit(): void
    {
        $this->enModeService($this->tresorier);
        $csv = mb_convert_encoding($this->releve('11/12/2026;CB PÂTISSERIE;-54,20'), 'Windows-1252', 'UTF-8');

        Livewire::test(Releve::class)
            ->set('fichier', UploadedFile::fake()->createWithContent('releve.csv', $csv))
            ->call('lireLeFichier')
            ->assertOk()
            ->assertSee('1 débit lu');
    }

    public function test_celui_a_qui_on_prete_la_carte_ne_voit_que_ses_depenses(): void
    {
        $this->declarer(5420, null, 'Metro des autres');
        $emprunteur = Pg::factory()->create();
        $this->carte->preter($this->tresorier, $emprunteur);
        $this->declarer(1200, null, 'Ma boulangerie', $emprunteur);

        Livewire::actingAs($emprunteur)->test(Depenses::class)->set('fin', now()->addDay()->toDateString())->assertSee('Ma boulangerie')->assertDontSee('Metro des autres');

        $this->enModeService($this->harpags);
        Livewire::test(Depenses::class)->set('fin', now()->addDay()->toDateString())->assertSee('Ma boulangerie')->assertSee('Metro des autres');
    }
}
