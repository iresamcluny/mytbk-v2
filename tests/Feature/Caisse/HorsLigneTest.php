<?php

namespace Tests\Feature\Caisse;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\BuquageRefuse;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Caisse\Caisse;
use App\Domaines\Caisse\EnrolementCaisse;
use App\Domaines\Caisse\FeuilleDeSecours;
use App\Domaines\Caisse\HorsLigne;
use App\Domaines\Caisse\Produit;
use App\Domaines\Caisse\VenteHorsLigne;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Livewire\Caisse\Secours;
use App\Livewire\Service\Caisse as CaisseModeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Mode hors ligne de la caisse : envoi des ventes gardées, secours papier.
 */
class HorsLigneTest extends TestCase
{
    use RefreshDatabase;

    private Pians $bar;

    private Caisse $caisse;

    private Pg $serveur;

    private Pg $zident;

    private Pg $client;

    private Produit $kro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bar = Pians::factory()->create(['nom' => 'bb']);
        $this->caisse = $this->bar->caisses()->create(['nom' => 'Caisse bb 1']);
        $this->kro = Produit::factory()->alcoolisee()->create(['pians_id' => $this->bar->id, 'nom' => 'Kro', 'prix_centimes' => 250]);

        $this->serveur = Pg::factory()->create(['buque' => 'Zizou']);
        $this->donnerRole($this->serveur, [Permission::Buquer], $this->bar);
        $this->zident = Pg::factory()->create(['buque' => 'Chef']);
        $this->donnerRole($this->zident, [Permission::Buquer, Permission::AnnulerHorsDelai], $this->bar);

        $this->client = Pg::factory()->create(['buque' => 'Machin', 'fams' => '92']);
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $this->client->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $this->client->id, TypeMouvement::RechargeCb, 1000, Canal::Prestataire));
    }

    private function surLePcDuBar()
    {
        $enrolement = app(EnrolementCaisse::class);
        $jeton = $enrolement->enregistrerLePc($enrolement->genererCode($this->adminIresam(), $this->caisse));

        return $this->withCredentials()->withCookie(EnrolementCaisse::COOKIE, $jeton);
    }

    private function adresse(string $nom, bool $poste = true): string
    {
        return route("caisse.hors-ligne.$nom", ['bar' => $this->bar->id, 'poste' => $poste ? 1 : 0]);
    }

    /** @return array<string, mixed> */
    private function vente(array $autres = []): array
    {
        return $autres + [
            'uuid' => (string) Str::uuid(),
            'client' => $this->client->id,
            'panier' => [['id' => $this->kro->id, 'qte' => 2, 'prix' => 250]],
            'le' => now()->subHour()->toIso8601String(),
        ];
    }

    private function sansDecouvert(): void
    {
        Reglages::definir('argent.decouvert_asso_centimes', 0, $this->adminIresam()->id);
    }

    private function solde(): int
    {
        return app(Journal::class)->solde(Entite::Asso, $this->client->id);
    }

    public function test_la_copie_des_comptes_n_est_donnee_qu_a_une_caisse_ou_a_un_serveur_du_bar(): void
    {
        $this->getJson($this->adresse('donnees'))->assertForbidden();
        $this->getJson($this->adresse('donnees', poste: false))->assertUnauthorized();
        $this->actingAs($this->client)->getJson($this->adresse('donnees', poste: false))->assertForbidden();

        $reponse = $this->actingAs($this->serveur)->getJson($this->adresse('donnees', poste: false))->assertOk();
        $this->assertSame($this->client->id, $reponse->json('comptes.0.i'));
        $this->assertSame(1000, $reponse->json('comptes.0.s'));
        $this->assertSame(1000, $reponse->json('plafond'));
        $this->assertStringNotContainsString($this->client->email, $reponse->getContent());
    }

    public function test_le_pc_de_caisse_envoie_ses_ventes_avec_l_heure_reelle_et_une_seule_fois(): void
    {
        $vente = $this->vente(['serveur' => app(HorsLigne::class)->jetonServeur($this->serveur, $this->bar)]);
        $poste = $this->surLePcDuBar();

        $poste->postJson($this->adresse('envoyer'), ['ventes' => [$vente]])->assertOk()->assertJsonPath('resultats.0.statut', 'enregistree');
        $poste->postJson($this->adresse('envoyer'), ['ventes' => [$vente]])->assertOk()->assertJsonPath('resultats.0.statut', 'enregistree');

        $this->assertSame(500, $this->solde());
        $mouvement = Mouvement::de(Entite::Asso)->where('uuid', $vente['uuid'])->sole();
        $this->assertSame($this->serveur->id, $mouvement->operateur_pg_id);
        $this->assertSame($this->caisse->id, $mouvement->caisse_id);
        $this->assertTrue($mouvement->effectue_le->lt(now()->subMinutes(50)));
        $this->assertSame(1, VenteHorsLigne::count());
    }

    public function test_une_vente_deja_recue_en_direct_n_est_pas_buquee_deux_fois(): void
    {
        $uuid = (string) Str::uuid();
        app(Buqueur::class)->buquer($this->bar, $this->client, [['id' => $this->kro->id, 'qte' => 2]], $this->serveur, $this->caisse, $uuid);

        $this->surLePcDuBar()->postJson($this->adresse('envoyer'), ['ventes' => [$this->vente(['uuid' => $uuid])]])
            ->assertJsonPath('resultats.0.statut', 'enregistree');

        $this->assertSame(500, $this->solde());
    }

    public function test_un_compte_bloque_depuis_la_coupure_est_quand_meme_buque(): void
    {
        $this->client->update(['zk_asso' => true]);

        $this->surLePcDuBar()->postJson($this->adresse('envoyer'), ['ventes' => [$this->vente()]])
            ->assertJsonPath('resultats.0.statut', 'enregistree');
    }

    public function test_une_vente_refusee_reste_a_traiter_puis_se_buque_apres_recharge(): void
    {
        $this->sansDecouvert();
        $vente = $this->vente(['panier' => [['id' => $this->kro->id, 'qte' => 12, 'prix' => 250]]]);

        $this->surLePcDuBar()->postJson($this->adresse('envoyer'), ['ventes' => [$vente]])
            ->assertJsonPath('resultats.0.statut', 'refusee');

        $refusee = VenteHorsLigne::sole();
        $this->assertSame(3000, $refusee->total_centimes);
        $this->assertStringContainsString('Solde insuffisant', $refusee->motif_refus);
        $this->assertSame(1000, $this->solde());

        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $this->client->id, TypeMouvement::RechargeCb, 5000, Canal::Prestataire));
        app(HorsLigne::class)->reessayer($refusee, $this->zident);

        $this->assertSame(3000, $this->solde());
        $this->assertSame(VenteHorsLigne::ENREGISTREE, $refusee->fresh()->statut);
    }

    public function test_un_prix_change_demande_un_humain(): void
    {
        $this->kro->update(['prix_centimes' => 300]);

        $this->surLePcDuBar()->postJson($this->adresse('envoyer'), ['ventes' => [$this->vente()]])
            ->assertJsonPath('resultats.0.statut', 'refusee');

        app(HorsLigne::class)->reessayer(VenteHorsLigne::sole(), $this->zident);
        $this->assertSame(400, $this->solde());
    }

    public function test_classer_demande_une_note_et_le_bon_role(): void
    {
        $this->sansDecouvert();
        app(HorsLigne::class)->enregistrer((string) Str::uuid(), $this->bar, $this->caisse, $this->client->id, [['id' => $this->kro->id, 'qte' => 12]], now(), null);
        $vente = VenteHorsLigne::sole();

        foreach ([[$this->serveur, 'Payé en liquide'], [$this->zident, ' ']] as [$pg, $note]) {
            try {
                app(HorsLigne::class)->classer($vente, $pg, $note);
                $this->fail('Refus attendu.');
            } catch (BuquageRefuse) {
                $this->assertSame(VenteHorsLigne::REFUSEE, $vente->fresh()->statut);
            }
        }

        app(HorsLigne::class)->classer($vente, $this->zident, 'Payé en liquide');
        $this->assertSame(VenteHorsLigne::CLASSEE, $vente->fresh()->statut);
        $this->assertSame(1000, $this->solde());
    }

    public function test_le_modele_de_la_feuille_est_compris_par_l_apercu(): void
    {
        $this->travelTo(Horloge::depuisLocal('2026-12-27', '10:00'));
        $apercu = app(FeuilleDeSecours::class)->apercu($this->bar, FeuilleDeSecours::modeleCsv());

        $this->assertNull($apercu['erreur']);
        $this->assertSame(0, $apercu['erreurs'], json_encode(array_column($apercu['lignes'], 'erreurs'), JSON_UNESCAPED_UNICODE));
        $this->assertSame(1, $apercu['nouvelles']);
        $this->assertSame(500, $apercu['total_centimes']);
    }

    public function test_importer_deux_fois_la_meme_feuille_ne_buque_qu_une_fois(): void
    {
        $this->travelTo(Horloge::depuisLocal('2026-12-27', '10:00'));
        $csv = "Date;Heure;Client;Conso;Quantité\r\n26/12/2026;22h15;machin 92;kro;1\r\n26/12/2026;22h15;machin 92;kro;1\r\n";
        $feuille = app(FeuilleDeSecours::class);

        $this->assertSame(['enregistrees' => 2, 'refusees' => 0, 'ignorees' => 0], $feuille->importer($this->bar, $this->zident, $csv));
        $this->assertSame(['enregistrees' => 0, 'refusees' => 0, 'ignorees' => 2], $feuille->importer($this->bar, $this->zident, $csv));
        $this->assertSame(500, $this->solde());
        $this->assertSame('2026-12-26 22:15', Horloge::afficher(Mouvement::de(Entite::Asso)->latest('id')->first()->effectue_le, 'Y-m-d H:i'));
    }

    public function test_le_fichier_d_une_caisse_ignore_les_ventes_annulees(): void
    {
        $this->travelTo(Horloge::depuisLocal('2026-12-27', '10:00'));
        [$gardee, $annulee] = [(string) Str::uuid(), (string) Str::uuid()];
        $client = "#{$this->client->id} Machin";
        $kro = "#{$this->kro->id} Kro";
        $csv = implode("\r\n", [
            implode(';', FeuilleDeSecours::TITRES),
            "26/12/2026;22:15;$client;$kro;1;2,50;$gardee",
            "26/12/2026;22:16;$client;$kro;2;2,50;$annulee",
            "26/12/2026;22:16;$client;$kro;annulé;2,50;$annulee",
        ]);

        $bilan = app(FeuilleDeSecours::class)->importer($this->bar, $this->zident, $csv);

        $this->assertSame(1, $bilan['enregistrees']);
        $this->assertSame(750, $this->solde());
    }

    public function test_un_simple_serveur_n_importe_pas_et_une_ligne_fausse_bloque_tout(): void
    {
        $this->travelTo(Horloge::depuisLocal('2026-12-27', '10:00'));
        $feuille = app(FeuilleDeSecours::class);
        $bon = "Date;Heure;Client;Conso;Quantité\r\n26/12/2026;22:15;Machin 92;Kro;1\r\n";

        foreach ([[$this->serveur, $bon], [$this->zident, $bon."26/12/2026;22:20;Inconnu;Kro;1\r\n"]] as [$pg, $csv]) {
            try {
                $feuille->importer($this->bar, $pg, $csv);
                $this->fail('Refus attendu.');
            } catch (BuquageRefuse) {
                $this->assertSame(1000, $this->solde());
            }
        }
    }

    public function test_les_pages_de_secours(): void
    {
        $role = $this->serveur->rolesPourModeService()->first();

        $this->actingAs($this->serveur)->post(route('mode.service'), ['membre_role_id' => $role->id]);
        $this->get(route('service.secours'))->assertOk()->assertSee('Secours de la caisse')->assertDontSee('Ventes à traiter');
        $this->get(route('service.secours.fiche'))->assertOk()->assertSee('Feuille de la soirée')->assertSee('10,00 €');
        $this->get(route('service.secours.modele'))->assertOk()->assertDownload();
    }

    public function test_le_mode_eteint_ne_donne_plus_de_copie(): void
    {
        Reglages::definir('caisse.hors_ligne_actif', 0, $this->adminIresam()->id);

        $this->actingAs($this->serveur)->getJson($this->adresse('donnees', poste: false))
            ->assertOk()->assertJsonPath('actif', false)->assertJsonPath('comptes', []);
    }

    /** Alpine repart de zéro (panier vidé) dès que le texte de x-data change entre deux affichages. */
    public function test_la_configuration_de_la_caisse_ne_change_pas_d_un_affichage_a_l_autre(): void
    {
        $this->actingAs($this->serveur)->post('/mode/service', ['membre_role_id' => $this->serveur->rolesPourModeService()->first()->id]);
        $configuration = function (string $html): string {
            preg_match('/x-data="(caisse\(.*?)"\s/s', $html, $trouve);

            return $trouve[1];
        };

        $ecran = Livewire::test(CaisseModeService::class);
        $avant = $configuration($ecran->html());
        $this->travel(5)->seconds();
        $ecran->call('choisirClient', $this->client->id);

        $this->assertSame($avant, $configuration($ecran->html()));
        $this->assertMatchesRegularExpression('/data-serveur="[^"]+"/', $ecran->html());
    }

    public function test_sur_telephone_la_bouee_ne_prend_pas_de_place_dans_l_en_tete(): void
    {
        $this->actingAs($this->serveur)->post('/mode/service', ['membre_role_id' => $this->serveur->rolesPourModeService()->first()->id]);

        // Cachée sous 768 px, sauf s'il reste une vente à envoyer.
        Livewire::test(CaisseModeService::class)
            ->assertSeeHtml('class="relative hidden h-11 md:flex')
            ->assertSeeHtml("ventes.length > 0 && 'max-md:flex'");
    }

    public function test_la_fiche_et_le_modele_suivent_les_consos_du_bar(): void
    {
        $conso = Produit::enVente($this->bar)->firstOrFail();
        $this->actingAs(Pg::factory()->create());

        $this->get(route('service.secours.fiche', ['bar' => $this->bar->id]))->assertOk()
            ->assertSee('data-test="consos-du-bar"', false)->assertSee($conso->nom);
        $this->assertStringContainsString($conso->nom, FeuilleDeSecours::modeleCsv($this->bar));
    }

    public function test_un_prix_negatif_sur_la_feuille_est_une_erreur_des_l_apercu(): void
    {
        $this->travelTo(Horloge::depuisLocal('2026-12-27', '10:00'));
        $apercu = app(FeuilleDeSecours::class)->apercu($this->bar, "Date;Heure;Client;Conso;Quantité;Prix unitaire\r\n26/12/2026;22:15;Machin 92;Kro;1;-2\r\n");

        $this->assertSame(1, $apercu['erreurs']);
        $this->assertSame(['Prix illisible.'], $apercu['lignes'][0]['erreurs']);
    }

    /** Excel sous Windows enregistre en Windows-1252 : la page ne doit ni planter ni perdre « Quantité ». */
    public function test_une_feuille_enregistree_par_excel_sous_windows_est_comprise(): void
    {
        $this->travelTo(Horloge::depuisLocal('2026-12-27', '10:00'));
        $this->actingAs($this->zident)->post('/mode/service', ['membre_role_id' => $this->zident->rolesPourModeService()->first()->id]);
        $csv = mb_convert_encoding("Date;Heure;Client;Conso;Quantité\r\n26/12/2026;22:15;Machin 92;Kro;1\r\n", 'Windows-1252', 'UTF-8');

        Livewire::test(Secours::class)
            ->set('fichier', UploadedFile::fake()->createWithContent('feuille.csv', $csv))
            ->assertDontSee('Colonnes manquantes')
            ->call('importer')
            ->assertHasNoErrors();

        $this->assertSame(750, $this->solde());
    }
}
