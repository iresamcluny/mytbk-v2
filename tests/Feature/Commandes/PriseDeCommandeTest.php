<?php

namespace Tests\Feature\Commandes;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\Produit;
use App\Domaines\Commandes\Commande;
use App\Domaines\Commandes\Commandes;
use App\Domaines\Commandes\OptionCommande;
use App\Domaines\Commandes\ServiceCommandes;
use App\Domaines\Commandes\StatutCommande;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Livewire\Commandes\OptionsDeLaCarte;
use App\Livewire\Commandes\PriseDeCommande;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * L'écran du comptoir (§ 5, point 1) et l'écran des options de la carte.
 */
class PriseDeCommandeTest extends TestCase
{
    use RefreshDatabase;

    private Pians $burgers;

    private Produit $classique;

    private OptionCommande $bacon;

    private Pg $comptoir;

    private Pg $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->burgers = Pians::factory()->create(['nom' => 'burgers', 'a_une_caisse' => false]);
        ServiceCommandes::factory()->create(['pians_id' => $this->burgers->id]);
        $this->classique = Produit::factory()->create(['pians_id' => $this->burgers->id, 'nom' => 'Burger classique', 'prix_centimes' => 600]);
        OptionCommande::factory()->create(['pians_id' => $this->burgers->id, 'nom' => 'Sans oignon']);
        $this->bacon = OptionCommande::factory()->create(['pians_id' => $this->burgers->id, 'nom' => 'Bacon', 'supplement_centimes' => 50]);

        $this->comptoir = Pg::factory()->create();
        $this->donnerRole($this->comptoir, [Permission::PrendreCommande, Permission::GererProduits], $this->burgers);

        $this->client = Pg::factory()->create(['buque' => 'Machin', 'prenom' => 'Marc', 'nom' => 'Dupont']);
        app(Journal::class)->ouvrirCompte(Entite::Asso, $this->client->id);
        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $this->client->id, TypeMouvement::RechargeCb, 3000, Canal::Prestataire));
    }

    private function enModeService(Pg $pg): void
    {
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);
    }

    public function test_le_comptoir_prend_une_commande_avec_options_et_le_ticket_part_en_cuisine(): void
    {
        $this->enModeService($this->comptoir);

        $ecran = Livewire::test(PriseDeCommande::class)
            ->set('recherche', 'Machin')
            ->assertSee('Machin')
            ->call('choisirClient', $this->client->id)
            ->call('ajouter', $this->classique->id)
            ->call('ajouter', $this->classique->id)
            ->assertSee('12,00 €');

        $cle = $ecran->get('lignes')[0]['cle'];
        $ecran->call('basculerOption', $cle, $this->bacon->id)
            ->assertSee('13,00 €')
            ->call('commander')
            ->assertSee('Ticket B-001')
            ->assertSet('lignes', [])
            ->assertSet('client', null);

        $commande = Commande::firstOrFail();
        $this->assertSame(1300, $commande->montant_centimes);
        $this->assertSame(StatutCommande::AFaire, $commande->statut);
        $this->assertSame(['Bacon'], array_column($commande->lignes->first()->options, 'nom'));
        $this->assertSame(1700, app(Journal::class)->solde(Entite::Asso, $this->client->id));
    }

    public function test_la_liste_des_derniers_clients_ne_cache_pas_le_ticket_qu_on_vient_de_prendre(): void
    {
        $this->enModeService($this->comptoir);

        // Après la commande, les derniers clients sont proposés : seulement quand on touche la recherche.
        Livewire::test(PriseDeCommande::class)
            ->call('choisirClient', $this->client->id)
            ->call('ajouter', $this->classique->id)
            ->call('commander')
            ->assertSee('Ticket B-001')
            ->assertSeeHtml('data-test="resultats"')
            ->assertSeeHtml('x-show="rechercheOuverte ||');
    }

    public function test_les_lignes_sans_option_se_cumulent_et_une_ligne_avec_option_est_a_part(): void
    {
        $this->enModeService($this->comptoir);

        $ecran = Livewire::test(PriseDeCommande::class)
            ->call('ajouter', $this->classique->id);
        $cle = $ecran->get('lignes')[0]['cle'];
        $ecran->call('basculerOption', $cle, $this->bacon->id)
            ->call('ajouter', $this->classique->id)
            ->call('ajouter', $this->classique->id);

        $lignes = $ecran->get('lignes');
        $this->assertCount(2, $lignes);
        $this->assertSame([1, 2], array_column($lignes, 'qte'));

        $ecran->call('changerQuantite', $lignes[1]['cle'], -2)->assertCount('lignes', 1);
        $ecran->call('viderLaCommande')->assertSet('lignes', []);
    }

    public function test_sans_client_on_ne_valide_pas(): void
    {
        $this->enModeService($this->comptoir);

        Livewire::test(PriseDeCommande::class)
            ->call('ajouter', $this->classique->id)
            ->call('commander')
            ->assertSee('Choisis d’abord le client');

        $this->assertSame(0, Commande::count());
    }

    public function test_un_refus_du_domaine_s_affiche_et_garde_la_commande(): void
    {
        $this->enModeService($this->comptoir);
        $pauvre = Pg::factory()->create();
        app(Journal::class)->ouvrirCompte(Entite::Asso, $pauvre->id);
        Reglages::definir('argent.decouvert_asso_centimes', 0, $this->adminIresam()->id);

        Livewire::test(PriseDeCommande::class)
            ->call('choisirClient', $pauvre->id)
            ->call('ajouter', $this->classique->id)
            ->call('commander')
            ->assertSee('Solde insuffisant')
            ->assertCount('lignes', 1);

        $this->assertSame(0, Commande::count());
    }

    public function test_annuler_juste_apres_rembourse_et_annule_le_ticket(): void
    {
        $this->enModeService($this->comptoir);

        Livewire::test(PriseDeCommande::class)
            ->call('choisirClient', $this->client->id)
            ->call('ajouter', $this->classique->id)
            ->call('commander')
            ->assertSee('data-test="annuler-derniere"', false)
            ->call('annulerLaDerniere')
            ->assertSee('annulé, le client est remboursé');

        $this->assertSame(StatutCommande::Annulee, Commande::firstOrFail()->statut);
        $this->assertSame(3000, app(Journal::class)->solde(Entite::Asso, $this->client->id));
    }

    public function test_une_conso_en_rupture_n_est_plus_sur_l_ecran_et_ne_s_ajoute_pas(): void
    {
        $cuisinier = Pg::factory()->create();
        $this->donnerRole($cuisinier, [Permission::Cuisine], $this->burgers);
        app(Commandes::class)->declarerRuptureProduit($this->burgers, $this->classique, true, $cuisinier);
        $this->enModeService($this->comptoir);

        Livewire::test(PriseDeCommande::class)
            ->assertDontSee('Burger classique')
            ->call('ajouter', $this->classique->id)
            ->assertSee('n’est plus disponible')
            ->assertSet('lignes', []);
    }

    public function test_un_service_ferme_bloque_les_boutons_et_la_validation(): void
    {
        ServiceCommandes::where('pians_id', $this->burgers->id)->update(['ouvert' => false]);
        $this->enModeService($this->comptoir);

        Livewire::test(PriseDeCommande::class)
            ->assertSee('Le service est fermé')
            ->call('choisirClient', $this->client->id)
            ->call('ajouter', $this->classique->id)
            ->call('commander')
            ->assertSee('ne prend plus de commandes');

        $this->assertSame(0, Commande::count());
    }

    public function test_la_recherche_client_montre_le_solde_de_chaque_pg(): void
    {
        $this->enModeService($this->comptoir);
        $endette = Pg::factory()->create(['buque' => 'Machine']);
        app(Journal::class)->ouvrirCompte(Entite::Asso, $endette->id);

        Livewire::test(PriseDeCommande::class)
            ->set('recherche', 'Mach')
            ->assertSeeHtml('data-test="resultat-solde"')
            ->assertSee('30,00 €')
            ->assertSee('0,00 €');
    }

    public function test_l_ecran_est_reserve_a_ceux_qui_prennent_les_commandes(): void
    {
        $cuisinier = Pg::factory()->create();
        $this->donnerRole($cuisinier, [Permission::Cuisine], $this->burgers);
        $this->enModeService($cuisinier);
        $this->get('/service/commandes')->assertForbidden();

        $this->enModeService($this->comptoir);
        $this->get('/service/commandes')->assertOk()->assertSee('Commande burgers');

        $this->post('/mode/pg');
        $this->get('/service/commandes')->assertForbidden();
    }

    public function test_un_pian_s_sans_service_de_commandes_est_refuse(): void
    {
        $bar = Pians::factory()->create();
        $serveur = Pg::factory()->create();
        $this->donnerRole($serveur, [Permission::PrendreCommande], $bar);
        $this->enModeService($serveur);

        $this->get('/service/commandes')->assertForbidden();
    }

    public function test_le_tableau_du_mode_service_propose_la_prise_de_commande_et_les_options(): void
    {
        $this->enModeService($this->comptoir);

        $this->get('/service')->assertOk()
            ->assertSee('Prendre une commande')
            ->assertSee('Options de la carte')
            ->assertSee('Consos et tuiles');
    }

    // --- Options de la carte -----------------------------------------------------------------

    public function test_on_cree_modifie_masque_et_reaffiche_une_option(): void
    {
        $this->enModeService($this->comptoir);

        $ecran = Livewire::test(OptionsDeLaCarte::class)
            ->call('nouvelle')
            ->set('nom', 'Cheddar')
            ->set('groupe', 'Suppléments')
            ->set('supplement', '0,70')
            ->call('enregistrer')
            ->assertSee('Option ajoutée')
            ->assertSee('Cheddar');

        $option = OptionCommande::where('nom', 'Cheddar')->firstOrFail();
        $this->assertSame(70, $option->supplement_centimes);
        $this->assertSame('Suppléments', $option->groupe);

        $ecran->call('editer', $option->id)->assertDispatched('montrer', cible: 'formulaire-option')
            ->assertSeeHtml('id="formulaire-option"')->set('supplement', '1')->call('enregistrer');
        $this->assertSame(100, $option->fresh()->supplement_centimes);

        $ecran->call('masquer', $option->id)->assertSee('masquée');
        $this->assertFalse($option->fresh()->actif);
        $this->assertNotContains('Cheddar', OptionCommande::proposees($this->burgers)->pluck('nom')->all());

        $ecran->call('reafficher', $option->id);
        $this->assertTrue($option->fresh()->actif);
    }

    public function test_une_option_sans_nom_ou_au_supplement_illisible_est_refusee(): void
    {
        $this->enModeService($this->comptoir);

        Livewire::test(OptionsDeLaCarte::class)
            ->call('nouvelle')
            ->call('enregistrer')
            ->assertSee('Donne un nom')
            ->set('nom', 'Truc')
            ->set('supplement', 'beaucoup')
            ->call('enregistrer')
            ->assertSee('Le supplément est un prix');

        $this->assertSame(2, OptionCommande::count());
    }

    public function test_l_ordre_des_options_se_change_dans_un_paquet(): void
    {
        $a = OptionCommande::factory()->create(['pians_id' => $this->burgers->id, 'nom' => 'A', 'groupe' => 'Cuisson', 'ordre' => 1]);
        $b = OptionCommande::factory()->create(['pians_id' => $this->burgers->id, 'nom' => 'B', 'groupe' => 'Cuisson', 'ordre' => 1]);
        $this->enModeService($this->comptoir);

        Livewire::test(OptionsDeLaCarte::class)->call('deplacer', $b->id, -1);

        $this->assertSame(['B', 'A'], OptionCommande::where('groupe', 'Cuisson')->orderBy('ordre')->pluck('nom')->all());
    }

    public function test_les_options_sont_reservees_a_celui_qui_gere_la_carte(): void
    {
        $serveur = Pg::factory()->create();
        $this->donnerRole($serveur, [Permission::PrendreCommande], $this->burgers);
        $this->enModeService($serveur);

        $this->get('/service/commandes/options')->assertForbidden();
    }

    public function test_on_ne_touche_pas_aux_options_d_un_autre_service(): void
    {
        $etrangere = OptionCommande::factory()->create(['nom' => 'Autre']);
        $this->enModeService($this->comptoir);

        Livewire::test(OptionsDeLaCarte::class)->call('editer', $etrangere->id)->assertStatus(404);
        Livewire::test(OptionsDeLaCarte::class)->call('masquer', $etrangere->id)->assertStatus(404);

        $this->assertTrue($etrangere->fresh()->actif);
    }
}
