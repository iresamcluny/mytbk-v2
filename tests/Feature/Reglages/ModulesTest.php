<?php

namespace Tests\Feature\Reglages;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Caisse\Produit;
use App\Domaines\Droits\Permission;
use App\Domaines\Micromarche\Micromarche;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Modules;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Sondages\Sondage;
use App\Domaines\Sondages\Sondages;
use App\Http\Middleware\ModuleActif;
use App\Http\Middleware\PosteDeCaisse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Les modules du site se rallument et s'éteignent dans les réglages (modules.*).
 */
class ModulesTest extends TestCase
{
    use RefreshDatabase;

    private function eteindre(string $module): void
    {
        Reglages::definir('modules.'.$module, 0, null);
    }

    public function test_tous_les_modules_sont_allumes_par_defaut(): void
    {
        foreach ([Modules::SONDAGES, Modules::AMPHIS, Modules::COMMANDES, Modules::MICROMARCHE] as $module) {
            $this->assertTrue(Modules::actif($module));
        }
    }

    public function test_un_module_eteint_repond_introuvable_et_disparait_du_menu(): void
    {
        $pg = Pg::factory()->create();
        $this->actingAs($pg);

        $this->get('/sondages')->assertOk();
        $this->get('/amphis')->assertOk();
        $this->get('/accueil')->assertSee('menu-sondages', false)->assertSee('menu-amphis', false);

        $this->eteindre(Modules::SONDAGES);
        $this->eteindre(Modules::AMPHIS);

        $this->get('/sondages')->assertNotFound();
        $this->get('/amphis')->assertNotFound();
        $this->get('/amphis/mes-reservations')->assertNotFound();
        $this->get('/accueil')->assertOk()->assertDontSee('menu-sondages', false)->assertDontSee('menu-amphis', false);
    }

    public function test_le_burger_eteint_ferme_la_prise_de_commande_et_le_suivi(): void
    {
        $admin = $this->adminIresam();
        $this->actingAs($admin);
        $this->eteindre(Modules::COMMANDES);

        $this->get('/service/commandes')->assertNotFound();
        $this->get('/service/commandes/cuisine')->assertNotFound();
        $this->get('/mes-commandes')->assertNotFound();
        $this->get('/commandes/ecran/nimporte-quel-jeton')->assertNotFound();
        $this->get('/accueil')->assertOk()->assertDontSee('lien-mes-commandes', false);
    }

    public function test_le_micromarche_eteint_n_a_plus_de_bar_ni_de_page(): void
    {
        Pians::factory()->create(['nom' => 'micromarché', 'libre_service' => true, 'a_une_caisse' => false]);
        $this->actingAs(Pg::factory()->create());

        $this->assertNotNull(app(Micromarche::class)->bar());
        $this->get('/micromarche')->assertOk();

        $this->eteindre(Modules::MICROMARCHE);

        $this->assertNull(app(Micromarche::class)->bar());
        $this->get('/micromarche')->assertNotFound();
        $this->get('/service/micromarche')->assertNotFound();
    }

    public function test_un_module_eteint_se_rallume_sans_rien_perdre(): void
    {
        $sondage = Sondage::factory()->create();
        $this->actingAs(Pg::factory()->create());

        $this->eteindre(Modules::SONDAGES);
        $this->get('/sondages')->assertNotFound();

        Reglages::definir('modules.sondages', 1, null);
        $this->get('/sondages')->assertOk();
        $this->assertTrue(Sondage::whereKey($sondage->id)->exists());
    }

    public function test_sondages_eteints_le_vote_obligatoire_ne_bloque_plus_la_conso(): void
    {
        $bar = Pians::factory()->create(['nom' => 'bb']);
        $coca = Produit::factory()->create(['pians_id' => $bar->id, 'nom' => 'Coca', 'prix_centimes' => 150]);
        $serveur = Pg::factory()->create();
        $this->donnerRole($serveur, [Permission::Buquer], $bar);
        $client = Pg::factory()->create(['created_at' => now()->subMonths(3)]);
        app(Journal::class)->ouvrirCompte(Entite::Asso, $client->id);
        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $client->id, TypeMouvement::RechargeCb, 2000, Canal::Prestataire));
        Sondage::factory()->clos()->obligatoire()->create();

        $this->assertNotNull(app(Sondages::class)->bloquantPour($client));

        $this->eteindre(Modules::SONDAGES);

        $this->assertNull(app(Sondages::class)->bloquantPour($client));
        $this->assertCount(0, app(Sondages::class)->aVoter($client));
        app(Buqueur::class)->buquer($bar, $client, [['id' => $coca->id, 'qte' => 1]], $serveur, null, (string) Str::uuid());
        $this->assertSame(1850, app(Journal::class)->solde(Entite::Asso, $client->id));
    }

    public function test_un_module_eteint_coupe_aussi_les_pages_deja_ouvertes(): void
    {
        // Les actions Livewire d'une page repassent par le middleware « module » de sa route.
        $this->assertContains(ModuleActif::class, Livewire::getPersistentMiddleware());
        $this->assertContains(PosteDeCaisse::class, Livewire::getPersistentMiddleware());
    }

    public function test_les_outils_du_mode_service_masquent_les_modules_eteints(): void
    {
        $admin = $this->adminIresam();
        $this->actingAs($admin)->post('/mode/service', ['membre_role_id' => $admin->appartenances()->value('id')]);

        $this->get('/service')->assertSee('ouvrir-admin-sondages', false)->assertSee('ouvrir-amphis', false);

        $this->eteindre(Modules::SONDAGES);
        $this->eteindre(Modules::AMPHIS);

        $this->get('/service')->assertOk()->assertDontSee('ouvrir-admin-sondages', false)->assertDontSee('ouvrir-amphis', false);
    }

    public function test_les_reglages_des_modules_sont_regroupes_dans_leur_famille(): void
    {
        $this->assertArrayHasKey('Modules du site', Reglages::parFamilles());
        $this->assertSame('Modules du site', Reglages::titreDuGroupe('modules.amphis'));
    }
}
