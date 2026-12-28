<?php

namespace Tests\Feature\Caisse;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\Caisse;
use App\Domaines\Caisse\EnrolementCaisse;
use App\Domaines\Caisse\PinServeur;
use App\Domaines\Caisse\Produit;
use App\Domaines\Commandes\Commandes;
use App\Domaines\Commandes\ServiceCommandes;
use App\Domaines\Commandes\StatutCommande;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Stock\MouvementStock;
use App\Domaines\Stock\Stock;
use App\Domaines\Stock\TypeMouvementStock;
use App\Livewire\Caisse\Ecran;
use App\Livewire\Service\Caisse as CaisseModeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * L'écran de buquage (§ 7.1) : sur le PC du bar (PIN) et en mode service.
 */
class EcranCaisseTest extends TestCase
{
    use RefreshDatabase;

    private Pians $bar;

    private Caisse $caisse;

    private Pg $serveur;

    private Pg $client;

    private Produit $kro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bar = Pians::factory()->create(['nom' => 'bb']);
        $this->caisse = $this->bar->caisses()->create(['nom' => 'Caisse bb 1']);
        $this->kro = Produit::factory()->alcoolisee()->create(['pians_id' => $this->bar->id, 'nom' => 'Kro', 'prix_centimes' => 250, 'touche' => 'F1']);

        $this->serveur = Pg::factory()->create(['buque' => 'Zizou']);
        $this->donnerRole($this->serveur, [Permission::Buquer], $this->bar);

        $this->client = Pg::factory()->create(['buque' => 'Machin', 'fams' => '92']);
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $this->client->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $this->client->id, TypeMouvement::RechargeCb, 2000, Canal::Prestataire));
    }

    /** Le PC du bar : son cookie de caisse, comme un vrai navigateur enregistré. */
    private function surLePcDuBar()
    {
        $enrolement = app(EnrolementCaisse::class);
        $jeton = $enrolement->enregistrerLePc($enrolement->genererCode($this->adminIresam(), $this->caisse));

        return Livewire::withCookies([EnrolementCaisse::COOKIE => $jeton]);
    }

    private function panier(): array
    {
        return [['id' => $this->kro->id, 'qte' => 2]];
    }

    public function test_la_page_caisse_affiche_les_consos_du_bar(): void
    {
        $this->surLePcDuBar()->test(Ecran::class)
            ->assertSee('Caisse bb 1')
            ->assertSee('Kro')
            ->assertSee('2,50 €');
    }

    /** Sur téléphone, la caisse ne doit pas passer devant le menu latéral. */
    public function test_la_quantite_du_panier_se_tape_a_la_main(): void
    {
        $this->surLePcDuBar()->test(Ecran::class)
            ->assertSeeHtml('data-test="panier-quantite"')
            ->assertSee('fixerQuantite', false);

        $this->assertStringContainsString('fixerQuantite(index', file_get_contents(resource_path('js/caisse.js')));
    }

    public function test_l_ecran_de_caisse_a_son_propre_empilement_pour_ne_pas_passer_devant_le_menu(): void
    {
        $this->surLePcDuBar()->test(Ecran::class)
            ->assertSeeHtml('ecran-caisse relative isolate z-0');
    }

    /** Android : le clavier réduit la page au lieu de la décaler, la caisse reste défilable après. */
    public function test_sur_telephone_le_clavier_redimensionne_la_page_de_caisse(): void
    {
        $this->enModeService($this->serveur);

        $this->get('/service/caisse')->assertOk()
            ->assertSee('interactive-widget=resizes-content', false);
    }

    /** Sur téléphone, la page de caisse défile en entier ; elle ne tient dans l'écran qu'en grand écran. */
    public function test_sur_telephone_la_page_de_caisse_defile_en_entier(): void
    {
        $this->enModeService($this->serveur);

        $this->get('/service/caisse')->assertOk()
            ->assertSee('min-h-dvh lg:h-dvh lg:overflow-hidden', false)
            ->assertDontSee('h-dvh overflow-hidden', false);
    }

    /** Téléphone : la liste des noms défile seule, on peut choisir sans que le clavier se ferme avant, et « Entrée » valide. */
    public function test_sur_telephone_la_liste_des_noms_defile_et_se_choisit_au_doigt(): void
    {
        $this->surLePcDuBar()->test(Ecran::class)
            ->assertSeeHtml('enterkeyhint="go"')
            ->set('recherche', 'mach')
            ->assertSeeHtml('data-test="resultats-client"')
            // Un appui à côté ferme la liste des noms.
            ->assertSeeHtml('x-on:click.outside="listeOuverte = false"')
            ->assertSeeHtml('overflow-y-auto overscroll-contain')
            ->assertSeeHtml('x-on:mousedown.prevent')
            ->assertSeeHtml('x-show="!panierOuvert && !rechercheOuverte" data-test="barre-panier"');
    }

    public function test_la_barre_du_panier_se_reaffiche_quand_un_client_est_choisi(): void
    {
        // Le champ de recherche disparaît avec son focus : on remet l'état à zéro au choix du client.
        $js = file_get_contents(resource_path('js/caisse.js'));
        $this->assertStringContainsString('this.rechercheOuverte = false;', $js);
    }

    public function test_sur_le_pc_du_bar_on_buque_avec_le_pin_du_serveur(): void
    {
        $pin = app(PinServeur::class)->generer($this->serveur);

        $ecran = $this->surLePcDuBar()->test(Ecran::class)
            ->set('recherche', 'mach')
            ->assertSee('Machin')
            ->call('choisirParRecherche', 'mach', 0)
            ->assertSet('client.id', $this->client->id);

        $ecran->call('buquer', $this->panier(), (string) Str::uuid(), $pin)
            ->assertReturned('ok')
            ->assertSet('client', null)
            ->assertSee('2 Kro → Machin');

        $buquage = Mouvement::de(Entite::Asso)->where('type', TypeMouvement::Conso)->sole();
        $this->assertSame(-500, $buquage->montant_centimes);
        $this->assertSame($this->serveur->id, $buquage->operateur_pg_id);
        $this->assertSame($this->caisse->id, $buquage->caisse_id);
    }

    public function test_un_pin_faux_ne_buque_rien(): void
    {
        $pin = app(PinServeur::class)->generer($this->serveur);
        $faux = $pin === '000000' ? '111111' : '000000';

        $this->surLePcDuBar()->test(Ecran::class)
            ->call('choisirClient', $this->client->id)
            ->call('buquer', $this->panier(), (string) Str::uuid(), $faux)
            ->assertReturned('pin')
            ->assertSee('PIN faux');

        $this->assertSame(0, Mouvement::de(Entite::Asso)->where('type', TypeMouvement::Conso)->count());
    }

    public function test_le_pin_d_un_pg_qui_n_est_pas_serveur_du_bar_est_refuse(): void
    {
        $pasServeur = Pg::factory()->create();
        $pin = app(PinServeur::class)->generer($pasServeur);

        $this->surLePcDuBar()->test(Ecran::class)
            ->call('choisirClient', $this->client->id)
            ->call('buquer', $this->panier(), (string) Str::uuid(), $pin)
            ->assertReturned('refus')
            ->assertSee('pas serveur');
    }

    public function test_le_bouton_annuler_des_premieres_secondes(): void
    {
        $pin = app(PinServeur::class)->generer($this->serveur);

        $this->surLePcDuBar()->test(Ecran::class)
            ->call('choisirClient', $this->client->id)
            ->call('buquer', $this->panier(), (string) Str::uuid(), $pin)
            ->call('annulerDernier')
            ->assertSee('Buquage annulé');

        $this->assertSame(2000, app(Journal::class)->solde(Entite::Asso, $this->client->id));
    }

    public function test_annulation_encadree_depuis_les_recents_avec_motif_et_pin(): void
    {
        $pin = app(PinServeur::class)->generer($this->serveur);

        $ecran = $this->surLePcDuBar()->test(Ecran::class)
            ->call('choisirClient', $this->client->id)
            ->call('buquer', $this->panier(), (string) Str::uuid(), $pin);
        $buquage = Mouvement::de(Entite::Asso)->where('type', TypeMouvement::Conso)->sole();

        $this->travel(3)->minutes();

        $ecran->set('voirRecents', true)
            ->assertSee('Buquages récents')
            ->call('annulerBuquage', $buquage->id, '', $pin)
            ->assertReturned('refus')
            ->call('annulerBuquage', $buquage->id, 'Mauvais client', $pin)
            ->assertReturned('ok');

        $this->assertSame(2000, app(Journal::class)->solde(Entite::Asso, $this->client->id));
    }

    public function test_un_compte_zk_est_signale_des_qu_on_le_choisit(): void
    {
        $this->client->update(['zk_asso' => true]);

        $this->surLePcDuBar()->test(Ecran::class)
            ->call('choisirClient', $this->client->id)
            ->assertSee('Compte ZK');
    }

    public function test_un_negatss_est_signale_en_rouge_des_la_recherche(): void
    {
        $tonton = Pg::factory()->create(['buque' => 'Tonton', 'prenom' => 'Antoine', 'nom' => 'Durand', 'fams' => '156']);
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $tonton->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $tonton->id, TypeMouvement::Ajustement, -80, Canal::Tresorerie, autoriserSousLeDecouvert: true));

        $this->surLePcDuBar()->test(Ecran::class)
            // Un client au solde positif n'est pas signalé.
            ->set('recherche', 'mach')
            ->assertSee('Machin')
            ->assertDontSeeHtml('data-negatss')
            // Avant même de le choisir : le résultat negat'ss est en rouge.
            ->set('recherche', '156')
            ->assertSee('Tonton')
            ->assertSeeHtml('data-negatss')
            // Une fois choisi : son nom et son solde en rouge.
            ->call('choisirClient', $tonton->id)
            ->assertSeeHtml('text-danger" data-test="client-choisi"')
            ->assertSee(Montant::formater(-80));
    }

    public function test_chaque_resultat_tient_sur_une_ligne_avec_buque_fams_et_solde(): void
    {
        $zouzou = Pg::factory()->create(['buque' => 'Zouzou', 'fams' => '109', 'tbk' => 'Cl', 'promo' => 225]);
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $zouzou->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $zouzou->id, TypeMouvement::Ajustement, 15209, Canal::Tresorerie));

        $this->surLePcDuBar()->test(Ecran::class)
            ->set('recherche', '109')
            ->assertSee('Zouzou')
            ->assertSee('109 Cl225')
            ->assertDontSee('109 Cl 225')
            ->assertSee(Montant::formater(15209))
            ->assertSeeHtml('data-test="resultat-solde"');
    }

    public function test_un_pc_retire_ne_peut_plus_buquer_meme_page_ouverte(): void
    {
        $pin = app(PinServeur::class)->generer($this->serveur);
        $ecran = $this->surLePcDuBar()->test(Ecran::class)->call('choisirClient', $this->client->id);

        app(EnrolementCaisse::class)->retirerLePc($this->adminIresam(), $this->caisse);

        $ecran->call('buquer', $this->panier(), (string) Str::uuid(), $pin)->assertForbidden();
        $this->assertSame(0, Mouvement::de(Entite::Asso)->where('type', TypeMouvement::Conso)->count());
    }

    // --- Mode service (§ 2.2) -------------------------------------------------

    private function enModeService(Pg $pg): void
    {
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);
    }

    public function test_en_mode_service_on_buque_sans_pin(): void
    {
        $this->enModeService($this->serveur);

        $this->get('/service')->assertSee('Ouvrir la caisse');
        $this->get('/service/caisse')->assertOk()->assertSee('Kro');

        Livewire::test(CaisseModeService::class)
            ->call('choisirClient', $this->client->id)
            ->call('buquer', $this->panier(), (string) Str::uuid())
            ->assertReturned('ok');

        $buquage = Mouvement::de(Entite::Asso)->where('type', TypeMouvement::Conso)->sole();
        $this->assertSame($this->serveur->id, $buquage->operateur_pg_id);
        $this->assertNull($buquage->caisse_id);
    }

    public function test_sans_mode_service_pas_de_caisse(): void
    {
        $this->actingAs($this->serveur)->get('/service/caisse')->assertRedirect(route('service.tableau'));
    }

    public function test_un_role_sans_la_permission_de_buquer_n_ouvre_pas_la_caisse(): void
    {
        $stock = Pg::factory()->create();
        $this->donnerRole($stock, [Permission::GererStock], $this->bar);
        $this->enModeService($stock);

        $this->get('/service')->assertDontSee('Ouvrir la caisse');
        $this->get('/service/caisse')->assertRedirect(route('service.tableau'));
    }

    public function test_le_meme_identifiant_envoye_deux_fois_ne_buque_qu_une_fois(): void
    {
        $this->enModeService($this->serveur);
        $uuid = (string) Str::uuid();

        $ecran = Livewire::test(CaisseModeService::class);
        $ecran->call('choisirClient', $this->client->id)->call('buquer', $this->panier(), $uuid);
        $ecran->call('choisirClient', $this->client->id)->call('buquer', $this->panier(), $uuid);

        $this->assertSame(1, Mouvement::de(Entite::Asso)->where('type', TypeMouvement::Conso)->count());
        $this->assertSame(1500, app(Journal::class)->solde(Entite::Asso, $this->client->id));
    }

    /** Réponse perdue, puis le serveur ajoute une conso : avant, la caisse refusait tout jusqu'au rechargement. */
    public function test_un_panier_modifie_apres_une_reponse_perdue_dit_que_la_vente_d_avant_est_passee(): void
    {
        $this->enModeService($this->serveur);
        $uuid = (string) Str::uuid();
        $ecran = Livewire::test(CaisseModeService::class)->call('choisirClient', $this->client->id)->call('buquer', $this->panier(), $uuid);
        $solde = app(Journal::class)->solde(Entite::Asso, $this->client->id);

        $panier = $this->panier();
        $panier[0]['qte']++;
        $ecran->call('choisirClient', $this->client->id)->call('buquer', $panier, $uuid)
            ->assertReturned('deja')
            ->assertSee('Le buquage d’avant était bien passé');

        $this->assertSame($solde, app(Journal::class)->solde(Entite::Asso, $this->client->id));
        $this->assertStringContainsString("resultat === 'deja'", file_get_contents(resource_path('js/caisse.js')));
    }

    // --- Préférences d'affichage du serveur (Mon compte) ---------------------

    /** Un premier buquage, pour qu'il y ait un « comme d'habitude » et un « en ce moment ». */
    private function buquerUnPremierCafe(): void
    {
        Livewire::test(CaisseModeService::class)
            ->call('choisirClient', $this->client->id)
            ->call('buquer', $this->panier(), (string) Str::uuid())
            ->assertReturned('ok');
    }

    public function test_par_defaut_comme_d_habitude_se_montre_et_en_ce_moment_est_cache(): void
    {
        $this->enModeService($this->serveur);
        $this->buquerUnPremierCafe();

        Livewire::test(CaisseModeService::class)
            ->call('choisirClient', $this->client->id)
            ->assertSeeHtml('data-test="comme-d-habitude"')
            ->assertDontSee('En ce moment');
    }

    public function test_le_serveur_peut_montrer_en_ce_moment(): void
    {
        $this->serveur->forceFill(['caisse_en_ce_moment' => true])->save();
        $this->enModeService($this->serveur);
        $this->buquerUnPremierCafe();

        Livewire::test(CaisseModeService::class)->assertSee('En ce moment');
    }

    public function test_le_serveur_peut_cacher_comme_d_habitude(): void
    {
        $this->serveur->forceFill(['caisse_comme_d_habitude' => false])->save();
        $this->enModeService($this->serveur);
        $this->buquerUnPremierCafe();

        Livewire::test(CaisseModeService::class)
            ->call('choisirClient', $this->client->id)
            ->assertDontSeeHtml('data-test="comme-d-habitude"');
    }

    /** Le PIN d'un PG qui n'est pas serveur du bar ne touche pas aux fûts. */
    public function test_seul_un_serveur_du_bar_declare_un_fut_vide(): void
    {
        $passant = Pg::factory()->create();
        $pin = app(PinServeur::class)->generer($passant);
        $stock = app(Stock::class);
        $fut = $stock->enregistrerArticle($this->bar, $this->serveur, ['nom' => 'Blonde', 'unite' => 'fût', 'fut_volume_cl' => 3000]);
        $stock->recevoir($this->bar, $this->serveur, [['conditionnement_id' => $fut->conditionnements()->first()->id, 'nombre' => 2]]);
        $stock->percuter($fut, $this->serveur);

        $this->surLePcDuBar()->test(Ecran::class)->call('declarerFutVide', $fut->id, false, $pin);

        $this->assertSame(0, MouvementStock::where('type', TypeMouvementStock::FutVide)->count());
    }

    /**
     * Un bar qui prend aussi des commandes : le buquage d'une commande ne se
     * rembourse pas depuis « Récents » (la commande resterait en cuisine).
     */
    public function test_le_buquage_d_une_commande_ne_s_annule_pas_depuis_les_recents_de_la_caisse(): void
    {
        ServiceCommandes::factory()->create(['pians_id' => $this->bar->id]);
        $role = $this->donnerRole($this->serveur, [Permission::Buquer, Permission::PrendreCommande], $this->bar);
        $membre = MembreRole::where('pg_id', $this->serveur->id)->where('role_id', $role->id)->firstOrFail();
        $this->actingAs($this->serveur)->post(route('mode.service'), ['membre_role_id' => $membre->id]);

        $commande = app(Commandes::class)->prendre($this->bar, $this->client, [['produit_id' => $this->kro->id, 'qte' => 1]], $this->serveur, (string) Str::uuid());

        Livewire::test(CaisseModeService::class)
            ->set('voirRecents', true)
            ->assertDontSeeHtml('wire:key="buquage-'.$commande->mouvement_id.'"')
            ->call('annulerBuquage', $commande->mouvement_id, 'erreur')
            ->assertReturned('refus');

        $this->assertSame(1750, app(Journal::class)->solde(Entite::Asso, $this->client->id));
        $this->assertSame(StatutCommande::AFaire, $commande->fresh()->statut);
    }

    /**
     * Un prix change pendant le service : la page reçoit la nouvelle carte et le
     * panier du navigateur est repris (caisse.js, vérifié dans tests/navigateur/hors-ligne.mjs).
     * Ici : la page donne le bar à la caisse, et l'avertissement existe.
     */
    public function test_la_caisse_peut_reprendre_son_panier_quand_la_carte_change(): void
    {
        $this->surLePcDuBar()->test(Ecran::class)
            ->assertSeeHtml('caisse({ bar: '.$this->bar->id.',')
            ->assertSeeHtml('data-test="carte-changee"');
    }
}
