<?php

namespace Tests\Feature\Harpags;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Harpags\LotBuquage;
use App\Domaines\Pians\Pians;
use App\Livewire\Harpags\BuquerPourUnService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * L'écran « Buquer pour un service » : un PG, un fichier, annuler.
 */
class EcranBuquerPourUnServiceTest extends TestCase
{
    use RefreshDatabase;

    private Pg $harpags;

    private Pians $cvis;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cvis = Pians::factory()->create(['nom' => 'C-vis', 'a_une_caisse' => false]);
        $this->harpags = Pg::factory()->create();
        $role = $this->donnerRole($this->harpags, [Permission::BuquerPourUnService]);
        $role->update(['entite' => Entite::Asso]);
        $this->actingAs($this->harpags)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $this->harpags->id)->value('id')]);
    }

    private function pgAvecSolde(int $centimes, array $attributs = []): Pg
    {
        $pg = Pg::factory()->create($attributs);
        app(Journal::class)->ouvrirCompte(Entite::Asso, $pg->id);
        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::ApproEspeces, $centimes, Canal::Tresorerie));

        return $pg;
    }

    public function test_sans_le_mode_service_l_ecran_est_interdit(): void
    {
        $this->post('/mode/pg');

        Livewire::test(BuquerPourUnService::class)->assertForbidden();
    }

    public function test_buquer_un_pg_puis_annuler(): void
    {
        $pg = $this->pgAvecSolde(5000, ['buque' => 'Machin']);

        $ecran = Livewire::test(BuquerPourUnService::class)
            ->assertSet('serviceId', $this->cvis->id)
            ->set('recherche', 'Machin')->assertSee('Machin')
            ->call('choisirCible', $pg->id)
            ->set('montant', '12,50')->set('description', 'Pull taille M')
            ->call('buquer')
            ->assertSet('erreur', null)
            ->assertSee('Pull taille M');

        $this->assertSame(3750, app(Journal::class)->solde(Entite::Asso, $pg->id));

        $mouvement = Mouvement::de(Entite::Asso)->where('type', 'buquage_service')->first();
        $ecran->call('annulerBuquage', $mouvement->id);
        $this->assertSame(5000, app(Journal::class)->solde(Entite::Asso, $pg->id));
    }

    public function test_un_double_clic_ne_buque_qu_une_fois(): void
    {
        $pg = $this->pgAvecSolde(5000);

        $ecran = Livewire::test(BuquerPourUnService::class);
        $uuid = $ecran->get('uuid');
        $ecran->call('choisirCible', $pg->id)->set('montant', '10')->set('description', 'Pull')->call('buquer');
        // Même identifiant d'opération renvoyé : le journal n'enregistre qu'une fois.
        $ecran->set('uuid', $uuid)->call('choisirCible', $pg->id)->set('montant', '10')->set('description', 'Pull')->call('buquer');

        $this->assertSame(4000, app(Journal::class)->solde(Entite::Asso, $pg->id));
    }

    public function test_l_erreur_s_affiche_sans_rien_debiter(): void
    {
        $pg = $this->pgAvecSolde(5000);

        Livewire::test(BuquerPourUnService::class)
            ->call('choisirCible', $pg->id)->set('montant', 'abc')->set('description', 'Pull')->call('buquer')
            ->assertSet('erreur', 'Montant illisible (exemple : 12,50).');

        $this->assertSame(5000, app(Journal::class)->solde(Entite::Asso, $pg->id));
    }

    public function test_importer_un_fichier_puis_annuler_le_lot(): void
    {
        $pg = $this->pgAvecSolde(5000, ['buque' => 'Machin', 'fams' => '92-123']);
        $csv = "Identifiant;Montant;Description;Motif\r\nMachin 92-123;10,00;Pull;\r\n";

        $ecran = Livewire::test(BuquerPourUnService::class)
            ->set('fichier', UploadedFile::fake()->createWithContent('liste.csv', $csv))
            ->assertSet('nomImport', 'liste.csv')
            ->assertSee('1 OK')
            ->call('importer')
            ->assertSet('erreur', null)
            ->assertSet('contenuImport', '');

        $this->assertSame(4000, app(Journal::class)->solde(Entite::Asso, $pg->id));

        $lot = LotBuquage::first();
        $ecran->call('annulerLot', $lot->id);
        $this->assertSame(5000, app(Journal::class)->solde(Entite::Asso, $pg->id));
    }

    public function test_un_fichier_en_erreur_n_importe_rien(): void
    {
        $pg = $this->pgAvecSolde(5000, ['buque' => 'Machin', 'fams' => '92-123']);
        $csv = "Identifiant;Montant;Description;Motif\r\nMachin 92-123;10,00;Pull;\r\nInconnu 1-1;5;Pull;\r\n";

        Livewire::test(BuquerPourUnService::class)
            ->set('fichier', UploadedFile::fake()->createWithContent('liste.csv', $csv))
            ->assertSee('1 erreur')
            ->call('importer')
            ->assertNotSet('erreur', null);

        $this->assertSame(5000, app(Journal::class)->solde(Entite::Asso, $pg->id));
    }

    public function test_tous_les_services_de_l_entite_sont_proposes(): void
    {
        Pians::factory()->create(['nom' => 'Gala']);
        Pians::factory()->mp()->create(['nom' => 'Bar du MP']);

        Livewire::test(BuquerPourUnService::class)->assertSee('C-vis')->assertSee('Gala')->assertDontSee('Bar du MP');
    }

    public function test_le_modele_csv_se_telecharge(): void
    {
        $this->get('/service/harpags/modele.csv')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    public function test_le_tableau_du_mode_service_propose_le_panneau(): void
    {
        $this->get('/service')->assertOk()->assertSee('Buquer pour un service');
    }

    /** Excel sous Windows enregistre en Windows-1252 : la page répondait par une erreur 500. */
    public function test_un_fichier_enregistre_par_excel_sous_windows_se_lit(): void
    {
        $this->pgAvecSolde(5000, ['buque' => 'Zébu', 'fams' => '92-123']);
        $csv = mb_convert_encoding("Identifiant;Montant;Description;Motif\r\nZébu 92-123;10,00;Été;\r\n", 'Windows-1252', 'UTF-8');

        Livewire::test(BuquerPourUnService::class)
            ->set('fichier', UploadedFile::fake()->createWithContent('liste.csv', $csv))
            ->assertOk()
            ->assertSee('1 OK');
    }
}
