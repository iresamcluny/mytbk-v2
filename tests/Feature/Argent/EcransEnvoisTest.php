<?php

namespace Tests\Feature\Argent;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\EnvoiEntrePg;
use App\Domaines\Argent\EnvoisEntrePg;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Reglages\Reglages;
use App\Livewire\Argent\EnvoisDuCompte;
use App\Livewire\Argent\EnvoyerAUnPg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Les écrans des envois entre PG : « Envoyer à un PG » (préparer, relire,
 * confirmer avec le mot de passe) et le suivi du trésorier.
 */
class EcransEnvoisTest extends TestCase
{
    use RefreshDatabase;

    private Pg $expediteur;

    private Pg $destinataire;

    protected function setUp(): void
    {
        parent::setUp();
        $this->expediteur = Pg::factory()->create(['buque' => 'Pichet']);
        $this->destinataire = Pg::factory()->create(['buque' => 'Gourde']);
        foreach ([$this->expediteur, $this->destinataire] as $pg) {
            app(Journal::class)->ouvrirCompte(Entite::Asso, $pg->id);
        }
        app(Journal::class)->enregistrer(new NouvelleEcriture(entite: Entite::Asso, pgId: $this->expediteur->id, type: TypeMouvement::Ajustement, montantCentimes: 2000, canal: Canal::Tresorerie));
    }

    private function solde(Pg $pg): int
    {
        return app(Journal::class)->solde(Entite::Asso, $pg->id);
    }

    public function test_preparer_relire_puis_confirmer_avec_le_mot_de_passe(): void
    {
        $this->actingAs($this->expediteur);

        $ecran = Livewire::test(EnvoyerAUnPg::class)
            ->assertSet('entite', '1')
            ->set('recherche', 'Gour')->assertSeeHtml('choisir('.$this->destinataire->id.')')
            ->call('choisir', $this->destinataire->id)
            ->set('montant', '7,50')
            ->set('motif', 'La pizza')
            ->call('preparer')
            ->assertSet('erreur', null)
            ->assertSet('aConfirmer', true)
            ->assertSee('Vérifie avant d’envoyer')
            ->assertSee('7,50 €')
            ->assertSee('12,50 €');
        // Rien n'est parti avant la confirmation.
        $this->assertSame(2000, $this->solde($this->expediteur));

        $ecran->set('motDePasse', 'faux')->call('envoyer')
            ->assertSet('erreur', 'Mot de passe incorrect.')
            ->assertSet('motDePasse', '');
        $this->assertSame(2000, $this->solde($this->expediteur));

        $ecran->set('motDePasse', 'password')->call('envoyer')
            ->assertSet('erreur', null)
            ->assertSet('aConfirmer', false)
            ->assertDispatched('enregistre', cle: 'envoi')
            ->assertSee('Envoi à '.$this->destinataire->nomAffiche());
        $this->assertSame(1250, $this->solde($this->expediteur));
        $this->assertSame(750, $this->solde($this->destinataire));
    }

    public function test_un_montant_au_dela_du_solde_est_refuse_des_la_preparation(): void
    {
        $this->actingAs($this->expediteur);

        Livewire::test(EnvoyerAUnPg::class)
            ->call('choisir', $this->destinataire->id)
            ->set('montant', '20,01')
            ->call('preparer')
            ->assertSet('aConfirmer', false)
            ->assertSee('jamais te mettre en négatif');
    }

    public function test_un_double_clic_n_envoie_qu_une_fois(): void
    {
        $this->actingAs($this->expediteur);

        $ecran = Livewire::test(EnvoyerAUnPg::class);
        $uuid = $ecran->get('uuid');
        foreach ([1, 2] as $fois) {
            $ecran->set('uuid', $uuid)->call('choisir', $this->destinataire->id)->set('montant', '5')
                ->call('preparer')->set('motDePasse', 'password')->call('envoyer');
        }

        $this->assertSame(1500, $this->solde($this->expediteur));
        $this->assertSame(1, EnvoiEntrePg::de(Entite::Asso)->count());
    }

    public function test_la_recherche_ne_propose_ni_soi_meme_ni_les_comptes_fermes_ni_ceux_sans_compte(): void
    {
        $ferme = Pg::factory()->etat(EtatCompte::Desactive)->create(['buque' => 'Gourdin']);
        app(Journal::class)->ouvrirCompte(Entite::Asso, $ferme->id);
        $sansCompte = Pg::factory()->create(['buque' => 'Gourmet']);
        $this->actingAs($this->expediteur);

        Livewire::test(EnvoyerAUnPg::class)
            // Les noms trouvés sont surlignés : on reconnaît chaque PG à son bouton.
            ->set('recherche', 'Gour')
            ->assertSeeHtml('choisir('.$this->destinataire->id.')')
            ->assertDontSeeHtml('choisir('.$ferme->id.')')
            ->assertDontSeeHtml('choisir('.$sansCompte->id.')')
            ->set('recherche', 'Pichet')
            ->assertSee('Personne de trouvé');
    }

    public function test_l_accueil_et_le_menu_menent_a_l_envoi_et_le_module_eteint_les_cache(): void
    {
        $this->actingAs($this->expediteur);
        $this->get(route('accueil'))->assertOk()->assertSee('Envoyer à un PG');
        $this->get(route('envoyer'))->assertOk()->assertSee('À qui ?');

        Reglages::definir('modules.envois', 0, null);
        $this->get(route('accueil'))->assertOk()->assertDontSee('Envoyer à un PG');
        $this->get(route('envoyer'))->assertNotFound();
    }

    public function test_l_accueil_montre_l_envoi_chez_les_deux_pg(): void
    {
        $this->actingAs($this->expediteur);
        Livewire::test(EnvoyerAUnPg::class)
            ->call('choisir', $this->destinataire->id)->set('montant', '3')->set('motif', 'Le café')
            ->call('preparer')->set('motDePasse', 'password')->call('envoyer');

        $this->get(route('accueil'))->assertSee('Envoi à '.$this->destinataire->nomAffiche().' : Le café');
        $this->actingAs($this->destinataire);
        $this->get(route('accueil'))->assertSee('Reçu de '.$this->expediteur->nomAffiche().' : Le café');
    }

    /** Un PG en mode service avec un rôle de série qui a ces permissions. */
    private function enModeService(array $permissions, ?Entite $entite = Entite::Asso): Pg
    {
        $pg = Pg::factory()->create();
        $role = $this->donnerRole($pg, $permissions);
        $role->update(['entite' => $entite]);
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);

        return $pg;
    }

    public function test_le_tresorier_voit_les_envois_a_verifier_et_annule(): void
    {
        app(Journal::class)->enregistrer(new NouvelleEcriture(entite: Entite::Asso, pgId: $this->expediteur->id, type: TypeMouvement::RechargeCb, montantCentimes: 1000, canal: Canal::Prestataire));
        $envoi = app(EnvoisEntrePg::class)->envoyer($this->expediteur, $this->destinataire, Entite::Asso, 1000, 'password', null, (string) Str::uuid());

        $this->enModeService([Permission::Tresorerie]);
        $this->get(route('service.envois'))->assertOk()->assertSee('À vérifier');

        Livewire::test(EnvoisDuCompte::class)
            ->call('annuler', $envoi->id)
            ->assertSet('erreur', 'Indique pourquoi tu annules cet envoi.')
            ->set('motifs.'.$envoi->id, 'Carte volée')
            ->call('annuler', $envoi->id)
            ->assertSet('erreur', null)
            ->assertSee('Annulé le');

        $this->assertSame(3000, $this->solde($this->expediteur));
        $this->assertSame(0, $this->solde($this->destinataire));
    }

    public function test_sans_la_tresorerie_l_ecran_du_tresorier_est_interdit(): void
    {
        $this->enModeService([Permission::RechargerALAncienne]);
        Livewire::test(EnvoisDuCompte::class)->assertForbidden();

        $this->post('/mode/pg');
        Livewire::test(EnvoisDuCompte::class)->assertForbidden();
    }

    /** Mauvais réseau : l'envoi est parti, la réponse s'est perdue, la page garde son identifiant. Un autre envoi ne reste pas refusé. */
    public function test_apres_une_reponse_perdue_un_autre_envoi_passe(): void
    {
        $this->actingAs($this->expediteur);

        $ecran = Livewire::test(EnvoyerAUnPg::class);
        app(EnvoisEntrePg::class)->envoyer($this->expediteur, $this->destinataire, Entite::Asso, 500, 'password', null, $ecran->get('uuid'));

        $ecran->call('choisir', $this->destinataire->id)->set('montant', '3')->call('preparer')
            ->set('motDePasse', 'password')->call('envoyer')
            ->assertSet('erreur', 'Ton envoi d’avant était bien parti : il est sur ton accueil. Si celui-ci en est un autre, confirme à nouveau.');
        $this->assertSame(1500, $this->solde($this->expediteur));

        $ecran->set('motDePasse', 'password')->call('envoyer')->assertSet('erreur', null);
        $this->assertSame(1200, $this->solde($this->expediteur));
        $this->assertSame(800, $this->solde($this->destinataire));
    }
}
