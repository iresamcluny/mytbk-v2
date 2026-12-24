<?php

namespace Tests\Feature\Commandes;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\PinServeur;
use App\Domaines\Caisse\Produit;
use App\Domaines\Commandes\Commande;
use App\Domaines\Commandes\Commandes;
use App\Domaines\Commandes\OptionCommande;
use App\Domaines\Commandes\ServiceCommandes;
use App\Domaines\Commandes\StatutCommande;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Livewire\Commandes\Cuisine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** L'écran cuisine (§ 5, point 2) : colonnes, chrono, récap, ruptures, annulation. */
class CuisineTest extends TestCase
{
    use RefreshDatabase;

    private Pians $burgers;

    private Produit $classique;

    private Produit $vege;

    private OptionCommande $oignon;

    private Pg $cuisinier;

    private Pg $comptoir;

    private Pg $responsable;

    private Pg $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->burgers = Pians::factory()->create(['nom' => 'burgers', 'a_une_caisse' => false]);
        ServiceCommandes::factory()->create(['pians_id' => $this->burgers->id]);
        $this->classique = Produit::factory()->create(['pians_id' => $this->burgers->id, 'nom' => 'Classique', 'prix_centimes' => 600]);
        $this->vege = Produit::factory()->create(['pians_id' => $this->burgers->id, 'nom' => 'Végé', 'prix_centimes' => 650]);
        $this->oignon = OptionCommande::factory()->create(['pians_id' => $this->burgers->id, 'nom' => 'Sans oignon']);

        $this->cuisinier = Pg::factory()->create();
        $this->donnerRole($this->cuisinier, [Permission::Cuisine], $this->burgers);
        $this->comptoir = Pg::factory()->create();
        $this->donnerRole($this->comptoir, [Permission::PrendreCommande], $this->burgers);
        $this->responsable = Pg::factory()->create();
        $this->donnerRole($this->responsable, [Permission::Cuisine, Permission::AnnulerHorsDelai], $this->burgers);

        $this->client = Pg::factory()->create(['buque' => 'Machin']);
        app(Journal::class)->ouvrirCompte(Entite::Asso, $this->client->id);
        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $this->client->id, TypeMouvement::RechargeCb, 5000, Canal::Prestataire));
    }

    private function enModeService(Pg $pg): void
    {
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);
    }

    /** @param  list<array{produit_id: int, qte: int, options?: list<int>}>|null  $lignes */
    private function commander(?array $lignes = null): Commande
    {
        return app(Commandes::class)->prendre($this->burgers, $this->client, $lignes ?? [['produit_id' => $this->classique->id, 'qte' => 1]], $this->comptoir, (string) Str::uuid());
    }

    public function test_les_tickets_s_affichent_dans_leur_colonne_et_avancent_d_un_appui(): void
    {
        $a = $this->commander();
        $b = $this->commander();
        app(Commandes::class)->avancer($b, $this->cuisinier);
        $this->enModeService($this->cuisinier);

        $ecran = Livewire::test(Cuisine::class)
            ->assertSeeInOrder(['À faire', 'B-001', 'En préparation', 'B-002', 'Prête', 'Retirée'])
            ->assertSee('wire:poll.5s', false)
            ->call('avancer', $a->id, 'a_faire');

        $this->assertSame(StatutCommande::EnPreparation, $a->fresh()->statut);

        $ecran->call('avancer', $a->id, 'en_preparation')->call('avancer', $a->id, 'prete');
        $this->assertSame(StatutCommande::Retiree, $a->fresh()->statut);
        $ecran->assertSee('retirée à');
    }

    public function test_un_double_appui_d_un_second_ecran_ne_fait_pas_avancer_deux_fois(): void
    {
        $a = $this->commander();
        $this->enModeService($this->cuisinier);

        Livewire::test(Cuisine::class)->call('avancer', $a->id, 'a_faire')->call('avancer', $a->id, 'a_faire');

        $this->assertSame(StatutCommande::EnPreparation, $a->fresh()->statut);
    }

    public function test_on_revient_d_une_etape(): void
    {
        $a = $this->commander();
        app(Commandes::class)->avancer($a, $this->cuisinier);
        $this->enModeService($this->cuisinier);

        Livewire::test(Cuisine::class)->call('reculer', $a->id, 'en_preparation');

        $this->assertSame(StatutCommande::AFaire, $a->fresh()->statut);
        $this->assertNull($a->fresh()->en_preparation_le);
    }

    public function test_le_chrono_passe_a_l_orange_puis_au_rouge_avec_les_minutes_ecrites(): void
    {
        Carbon::setTestNow('2026-12-12 20:00:00');
        $vieux = $this->commander();
        Carbon::setTestNow('2026-12-12 20:07:00');
        $moyen = $this->commander();
        Carbon::setTestNow('2026-12-12 20:12:00');
        $recent = $this->commander();
        Carbon::setTestNow('2026-12-12 20:16:00');
        $this->enModeService($this->cuisinier);

        // 16 min (rouge, seuil 15), 9 min (orange, seuil 8), 4 min.
        $ecran = Livewire::test(Cuisine::class);
        $ecran->assertSeeHtml('data-ticket="'.$vieux->ticket.'" data-attente="rouge"')
            ->assertSeeHtml('data-ticket="'.$moyen->ticket.'" data-attente="orange"')
            ->assertSeeHtml('data-ticket="'.$recent->ticket.'" data-attente="normale"')
            ->assertSee('16 min (en retard)')
            ->assertSee('9 min (à surveiller)')
            ->assertSee('4 min');
        Carbon::setTestNow();
    }

    public function test_le_recap_de_production_s_affiche(): void
    {
        $this->commander([['produit_id' => $this->classique->id, 'qte' => 2, 'options' => [$this->oignon->id]], ['produit_id' => $this->vege->id, 'qte' => 1]]);
        $this->enModeService($this->cuisinier);

        Livewire::test(Cuisine::class)
            ->assertSeeInOrder(['À lancer', '(3)', '2', 'Classique', 'dont Sans oignon 2', '1', 'Végé']);
    }

    public function test_le_recap_ne_compte_ni_les_pretes_ni_les_retirees(): void
    {
        $commandes = app(Commandes::class);
        $this->commander([['produit_id' => $this->classique->id, 'qte' => 2]]);
        $commandes->avancer($this->commander([['produit_id' => $this->vege->id, 'qte' => 1]]), $this->cuisinier);
        foreach ([2, 3] as $etapes) {
            $ticket = $this->commander();
            for ($i = 0; $i < $etapes; $i++) {
                $commandes->avancer($ticket->fresh(), $this->cuisinier);
            }
        }

        $tickets = $commandes->pourLaCuisine($this->burgers);
        $recap = $commandes->recap($this->burgers, $tickets);

        $this->assertCount(4, $tickets);
        $this->assertSame([2, 1], [$recap['total_a_lancer'], $recap['total_en_cours']]);
        $this->assertSame([['libelle' => 'Classique', 'quantite' => 2, 'options' => []]], $recap['a_lancer']);
        $this->assertSame([['libelle' => 'Végé', 'quantite' => 1, 'options' => []]], $recap['en_cours']);
        // Le même récap sans tickets déjà lus.
        $this->assertSame($recap, $commandes->recap($this->burgers));
    }

    public function test_les_ruptures_se_declarent_depuis_l_ecran_cuisine_et_se_levent(): void
    {
        $this->enModeService($this->cuisinier);

        $ecran = Livewire::test(Cuisine::class)
            ->call('basculerRuptureProduit', $this->vege->id)
            ->call('basculerRuptureOption', $this->oignon->id)
            ->assertSee('2 en rupture');

        $this->assertSame([$this->vege->id], app(Commandes::class)->produitsEnRupture($this->burgers));
        $this->assertTrue($this->oignon->fresh()->en_rupture);

        $ecran->call('basculerRuptureProduit', $this->vege->id)->call('basculerRuptureOption', $this->oignon->id);
        $this->assertSame([], app(Commandes::class)->produitsEnRupture($this->burgers));
        $this->assertFalse($this->oignon->fresh()->en_rupture);
    }

    public function test_la_cuisine_ferme_et_rouvre_le_service(): void
    {
        $this->enModeService($this->cuisinier);

        Livewire::test(Cuisine::class)->call('ouvrirLeService', false)->assertSee('Le service est fermé');
        $this->assertFalse(ServiceCommandes::de($this->burgers)->ouvert);

        Livewire::test(Cuisine::class)->call('ouvrirLeService', true)->assertDontSee('Le service est fermé');
        $this->assertTrue(ServiceCommandes::de($this->burgers)->ouvert);
    }

    public function test_annuler_un_ticket_a_faire_rembourse_sans_pin(): void
    {
        $a = $this->commander();
        $this->enModeService($this->cuisinier);

        Livewire::test(Cuisine::class)
            ->call('demanderAnnulation', $a->id)
            ->assertSee('rembourse 6,00 €')
            ->call('annuler')
            ->assertSee('annulé, le client est remboursé');

        $this->assertSame(StatutCommande::Annulee, $a->fresh()->statut);
        $this->assertSame(5000, app(Journal::class)->solde(Entite::Asso, $this->client->id));
    }

    public function test_annuler_une_commande_en_preparation_demande_le_pin_d_un_responsable_et_un_motif(): void
    {
        $a = $this->commander();
        app(Commandes::class)->avancer($a, $this->cuisinier);
        $pin = app(PinServeur::class)->generer($this->responsable);
        $this->enModeService($this->cuisinier);

        $ecran = Livewire::test(Cuisine::class)
            ->call('demanderAnnulation', $a->id)
            ->assertSee('PIN d’un responsable')
            ->set('motif', 'Burger tombé')
            ->call('annuler')
            ->assertSee('PIN d’un responsable du service');
        $this->assertSame(StatutCommande::EnPreparation, $a->fresh()->statut);

        $ecran->set('pin', '000000')->call('annuler')->assertSee('PIN inconnu');
        $this->assertSame(StatutCommande::EnPreparation, $a->fresh()->statut);

        $ecran->set('motif', ' ')->set('pin', $pin)->call('annuler')->assertSee('motif');
        $this->assertSame(StatutCommande::EnPreparation, $a->fresh()->statut);

        $ecran->set('motif', 'Burger tombé')->set('pin', $pin)->call('annuler')->assertSee('annulé');
        $annulee = $a->fresh();
        $this->assertSame(StatutCommande::Annulee, $annulee->statut);
        $this->assertSame($this->responsable->id, $annulee->annulee_par_pg_id);
        $this->assertSame(5000, app(Journal::class)->solde(Entite::Asso, $this->client->id));
    }

    public function test_un_responsable_connecte_annule_sans_retaper_son_pin(): void
    {
        $a = $this->commander();
        app(Commandes::class)->avancer($a, $this->responsable);
        $this->enModeService($this->responsable);

        Livewire::test(Cuisine::class)->call('demanderAnnulation', $a->id)->set('motif', 'Plus de pain')->call('annuler');

        $this->assertSame(StatutCommande::Annulee, $a->fresh()->statut);
    }

    public function test_l_ecran_est_reserve_a_la_cuisine_de_ce_service(): void
    {
        $this->enModeService($this->comptoir);
        $this->get('/service/commandes/cuisine')->assertForbidden();

        $this->enModeService($this->cuisinier);
        $this->get('/service/commandes/cuisine')->assertOk()->assertSee('Cuisine burgers');
    }

    public function test_on_ne_touche_pas_a_une_commande_d_un_autre_service(): void
    {
        $autre = Pians::factory()->create(['a_une_caisse' => false]);
        ServiceCommandes::factory()->create(['pians_id' => $autre->id]);
        $etrangere = Produit::factory()->create(['pians_id' => $autre->id, 'prix_centimes' => 100]);
        $serveur = Pg::factory()->create();
        $this->donnerRole($serveur, [Permission::PrendreCommande], $autre);
        $commande = app(Commandes::class)->prendre($autre, $this->client, [['produit_id' => $etrangere->id, 'qte' => 1]], $serveur, (string) Str::uuid());
        $this->enModeService($this->cuisinier);

        Livewire::test(Cuisine::class)->call('avancer', $commande->id, 'a_faire')->assertStatus(404);
        $this->assertSame(StatutCommande::AFaire, $commande->fresh()->statut);
    }

    public function test_le_tableau_du_mode_service_propose_l_ecran_cuisine(): void
    {
        $this->enModeService($this->cuisinier);

        $this->get('/service')->assertOk()->assertSee('Écran cuisine')->assertDontSee('Prendre une commande');
    }
}
