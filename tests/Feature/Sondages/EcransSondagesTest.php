<?php

namespace Tests\Feature\Sondages;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Permission;
use App\Domaines\Sondages\BulletinSondage;
use App\Domaines\Sondages\ParticipationSondage;
use App\Domaines\Sondages\Sondage;
use App\Domaines\Sondages\StatutSondage;
use App\Livewire\Sondages\Editer;
use App\Livewire\Sondages\Examiner;
use App\Livewire\Sondages\Gestion;
use App\Livewire\Sondages\Liste;
use App\Livewire\Sondages\Voir;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Les écrans des sondages : voter, écrire, valider, suivre, exporter. */
class EcransSondagesTest extends TestCase
{
    use RefreshDatabase;

    private Pg $createur;

    private Pg $publieur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createur = Pg::factory()->create();
        $this->donnerRole($this->createur, [Permission::CreerSondage]);
        $this->publieur = Pg::factory()->create();
        $this->donnerRole($this->publieur, [Permission::PublierSondage]);
    }

    private function pg(): Pg
    {
        return Pg::factory()->create(['created_at' => now()->subMonths(3)]);
    }

    private function publie(array $champs = [], bool $clos = false): Sondage
    {
        $fabrique = Sondage::factory()->state(['createur_pg_id' => $this->createur->id] + $champs);

        return ($clos ? $fabrique->clos() : $fabrique->publie())->create();
    }

    // --- Côté PG -----------------------------------------------------------------

    public function test_le_menu_et_la_liste_montrent_les_sondages_a_voter(): void
    {
        $pg = $this->pg();
        $s = $this->publie(['titre' => 'Quel gala ?']);
        $this->publie(['titre' => 'Pas pour toi', 'tous_les_pg' => false]);

        $this->actingAs($pg)->get('/accueil')->assertOk()->assertSee('data-test="menu-sondages"', false);
        $this->actingAs($pg)->get('/sondages')->assertOk()
            ->assertSee('Quel gala ?')
            ->assertSee('lien-action', false)
            ->assertSee('Voter')
            ->assertDontSee('Pas pour toi')
            ->assertDontSee('Gérer les sondages');

        Livewire::actingAs($pg)->test(Liste::class)->assertSee('Quel gala ?');
        $this->assertTrue($s->estOuvert());
    }

    public function test_la_liste_propose_la_gestion_a_ceux_qui_ont_un_droit(): void
    {
        $this->actingAs($this->createur)->get('/sondages')->assertOk()->assertSee('Gérer les sondages');
    }

    public function test_la_liste_annonce_le_blocage_d_un_sondage_obligatoire_clos(): void
    {
        $this->publie(['titre' => 'Règlement', 'obligatoire' => true], true);

        $this->actingAs($this->pg())->get('/sondages')->assertOk()
            ->assertSee('tant que tu n’as pas voté')
            ->assertSee('Règlement')
            // « Vote ci-dessous » : il est bien dans « À voter », pas perdu dans « Terminés ».
            ->assertSee('data-test="sondage-a-voter"', false)
            ->assertDontSee('Rien à voter pour l’instant.')
            ->assertDontSee('data-test="sondage-termine"', false);
    }

    public function test_voter_depuis_l_ecran(): void
    {
        $pg = $this->pg();
        $s = $this->publie();
        $choix = $s->choix()->first();

        Livewire::actingAs($pg)->test(Voir::class, ['sondage' => $s])
            ->assertSee('Vote public')
            ->assertSee('ton choix sera visible')
            ->set('unique', (string) $choix->id)
            ->call('voter')
            ->assertSet('erreur', null)
            ->assertSee('Tu as voté');

        $this->assertSame($pg->id, BulletinSondage::where('choix_id', $choix->id)->value('pg_id'));
    }

    public function test_voter_sans_choisir_affiche_une_erreur(): void
    {
        Livewire::actingAs($this->pg())->test(Voir::class, ['sondage' => $this->publie()])
            ->call('voter')
            ->assertSee('Choisis une réponse');
    }

    public function test_le_vote_anonyme_previent_le_pg(): void
    {
        Livewire::actingAs($this->pg())->test(Voir::class, ['sondage' => $this->publie(['anonyme' => true])])
            ->assertSee('Vote anonyme')
            ->assertSee('personne ne pourra savoir ce que tu as voté');
    }

    public function test_voter_a_choix_multiples(): void
    {
        $pg = $this->pg();
        $s = $this->publie(['choix_multiple' => true]);

        Livewire::actingAs($pg)->test(Voir::class, ['sondage' => $s])
            ->set('multiple', array_map('strval', $s->choix()->pluck('id')->all()))
            ->call('voter')
            ->assertSet('erreur', null);

        $this->assertSame(2, BulletinSondage::where('sondage_id', $s->id)->count());
    }

    public function test_un_pg_non_vise_n_ouvre_pas_le_sondage(): void
    {
        $s = $this->publie(['tous_les_pg' => false]);

        $this->actingAs($this->pg())->get(route('sondages.voir', $s))->assertForbidden();
    }

    public function test_un_brouillon_n_est_visible_que_de_son_createur_et_de_ceux_qui_publient(): void
    {
        $brouillon = Sondage::factory()->create(['createur_pg_id' => $this->createur->id]);

        $this->actingAs($this->pg())->get(route('sondages.voir', $brouillon))->assertForbidden();
        $this->actingAs($this->createur)->get(route('sondages.voir', $brouillon))->assertOk()->assertSee('pas publié');
    }

    public function test_les_resultats_apparaissent_a_la_cloture_avec_les_noms_si_le_vote_est_public(): void
    {
        $s = $this->publie(['titre' => 'Soirée ?'], true);
        $votant = Pg::factory()->create(['buque' => 'Pinpin', 'fams' => '12', 'promo' => '225', 'tbk' => 'Cl', 'created_at' => now()->subMonths(3)]);
        BulletinSondage::create(['id' => bin2hex(random_bytes(16)), 'sondage_id' => $s->id, 'choix_id' => $s->choix()->first()->id, 'pg_id' => $votant->id, 'hors_delai' => false]);
        ParticipationSondage::create(['sondage_id' => $s->id, 'pg_id' => $votant->id, 'hors_delai' => false]);

        $this->actingAs($this->pg())->get(route('sondages.voir', $s))->assertOk()
            ->assertSee('Résultats')
            ->assertSee('1 votant')
            ->assertSee('Pinpin');
    }

    public function test_les_resultats_d_un_vote_anonyme_n_affichent_aucun_nom(): void
    {
        $s = $this->publie(['anonyme' => true], true);
        $votant = Pg::factory()->create(['buque' => 'Zorglub', 'created_at' => now()->subMonths(3)]);
        ParticipationSondage::create(['sondage_id' => $s->id, 'pg_id' => $votant->id, 'hors_delai' => false]);
        BulletinSondage::create(['id' => bin2hex(random_bytes(16)), 'sondage_id' => $s->id, 'choix_id' => $s->choix()->first()->id, 'pg_id' => null, 'hors_delai' => false]);

        $this->actingAs($this->pg())->get(route('sondages.voir', $s))->assertOk()
            ->assertSee('Résultats')
            ->assertSee('barre-degrade', false)
            ->assertDontSee('Zorglub');
    }

    public function test_les_resultats_restent_caches_avant_la_cloture(): void
    {
        $s = $this->publie();

        $this->actingAs($this->pg())->get(route('sondages.voir', $s))->assertOk()
            ->assertSee('Les résultats seront publiés à la clôture')
            ->assertDontSee('data-test="resultats"', false);
    }

    public function test_un_vote_tardif_est_propose_pour_un_sondage_obligatoire_clos(): void
    {
        $s = $this->publie(['obligatoire' => true], true);

        $this->actingAs($this->pg())->get(route('sondages.voir', $s))->assertOk()
            ->assertSee('Le sondage est clos')
            ->assertSee('il ne comptera pas dans les résultats');
    }

    // --- Écrire ----------------------------------------------------------------------

    public function test_ecrire_et_proposer_un_sondage(): void
    {
        Pg::factory()->create(['promo' => '225']);

        Livewire::actingAs($this->createur)->test(Editer::class)
            ->set('titre', 'Quel jour pour le gala ?')
            ->set('choix', ['Vendredi', 'Samedi', ''])
            ->set('anonyme', true)
            ->set('public', 'cibles')
            ->set('promos', ['225'])
            ->set('cloture', now()->addDays(4)->format('Y-m-d\TH:i'))
            ->call('proposer')
            ->assertSet('erreur', null)
            ->assertRedirect(route('sondages.gestion'));

        $s = Sondage::firstOrFail();
        $this->assertSame(StatutSondage::Propose, $s->statut);
        $this->assertTrue($s->anonyme);
        $this->assertFalse($s->tous_les_pg);
        $this->assertSame(['promo:225'], $s->cibles->map(fn ($c) => $c->type->value.':'.$c->valeur)->all());
        $this->assertSame(['Vendredi', 'Samedi'], $s->choix()->pluck('libelle')->all());
    }

    public function test_la_date_de_cloture_est_lue_a_l_heure_de_l_asso(): void
    {
        Livewire::actingAs($this->createur)->test(Editer::class)
            ->set('titre', 'Heure ?')
            ->set('choix', ['A', 'B'])
            ->set('cloture', '2027-01-15T23:00')
            ->call('sauver');

        // 23 h à Paris en janvier = 22 h UTC.
        $this->assertSame('2027-01-15 22:00:00', Sondage::firstOrFail()->cloture_le->format('Y-m-d H:i:s'));
        $this->assertSame('15/01/2027 à 23:00', Sondage::firstOrFail()->afficherDate(Sondage::firstOrFail()->cloture_le));
    }

    public function test_enregistrer_un_brouillon_incomplet_puis_voir_l_erreur_a_la_proposition(): void
    {
        Livewire::actingAs($this->createur)->test(Editer::class)
            ->set('titre', 'À moitié')
            ->set('choix', ['Un seul', ''])
            ->call('proposer')
            ->assertSee('au moins deux choix');

        $this->assertSame(StatutSondage::Brouillon, Sondage::firstOrFail()->statut);
    }

    public function test_sans_le_droit_de_creer_l_ecran_d_ecriture_est_ferme(): void
    {
        $this->actingAs($this->publieur)->get(route('sondages.nouveau'))->assertForbidden();
        $this->actingAs($this->pg())->get(route('sondages.nouveau'))->assertForbidden();
        $this->actingAs($this->pg())->get(route('sondages.gestion'))->assertForbidden();
        $this->actingAs($this->createur)->get(route('sondages.nouveau'))->assertOk()->assertSee('Nouveau sondage');
    }

    public function test_un_refus_se_voit_sur_le_brouillon(): void
    {
        $s = Sondage::factory()->create(['createur_pg_id' => $this->createur->id, 'statut' => StatutSondage::Refuse, 'motif_decision' => 'Reformule la question.']);

        $this->actingAs($this->createur)->get(route('sondages.modifier', $s))->assertOk()
            ->assertSee('Refusé par ceux qui publient')
            ->assertSee('Reformule la question.');
    }

    public function test_un_sondage_publie_ne_se_modifie_plus(): void
    {
        $s = $this->publie();

        $this->actingAs($this->createur)->get(route('sondages.modifier', $s))->assertForbidden();
    }

    // --- Gérer -------------------------------------------------------------------------

    public function test_la_gestion_separe_les_brouillons_les_sondages_a_valider_et_les_publies(): void
    {
        Sondage::factory()->create(['createur_pg_id' => $this->createur->id, 'titre' => 'Mon brouillon']);
        Sondage::factory()->propose()->create(['createur_pg_id' => $this->createur->id, 'titre' => 'À relire']);
        $this->publie(['titre' => 'En cours']);

        Livewire::actingAs($this->publieur)->test(Gestion::class)
            ->assertSee('À relire')
            ->assertSee('En cours')
            ->assertDontSee('Mon brouillon');

        Livewire::actingAs($this->createur)->test(Gestion::class)
            ->assertSee('Mon brouillon')
            ->assertSee('À relire');
    }

    public function test_le_createur_reprend_et_supprime_depuis_la_gestion(): void
    {
        $propose = Sondage::factory()->propose()->create(['createur_pg_id' => $this->createur->id]);
        $brouillon = Sondage::factory()->create(['createur_pg_id' => $this->createur->id]);

        Livewire::actingAs($this->createur)->test(Gestion::class)
            ->call('reprendre', $propose->id)
            ->call('supprimer', $brouillon->id)
            ->assertSet('erreur', null);

        $this->assertSame(StatutSondage::Brouillon, $propose->fresh()->statut);
        $this->assertNull(Sondage::find($brouillon->id));
    }

    public function test_publier_un_sondage_obligatoire_demande_l_accord(): void
    {
        $s = Sondage::factory()->propose()->obligatoire()->create(['createur_pg_id' => $this->createur->id]);

        Livewire::actingAs($this->publieur)->test(Examiner::class, ['sondage' => $s])
            ->assertSee('Sondage obligatoire')
            ->call('publier')
            ->assertSee('Coche que tu l’acceptes')
            ->set('obligationAcceptee', true)
            ->call('publier')
            ->assertSet('erreur', null);

        $this->assertSame(StatutSondage::Publie, $s->fresh()->statut);
    }

    public function test_chercher_un_nom_inconnu_ne_dit_pas_que_tout_le_monde_a_vote(): void
    {
        $s = Sondage::factory()->propose()->obligatoire()->create(['createur_pg_id' => $this->createur->id]);

        Livewire::actingAs($this->publieur)->test(Examiner::class, ['sondage' => $s])
            ->set('obligationAcceptee', true)
            ->call('publier')
            ->set('recherche', 'zzzz')
            ->assertDontSee('Tout le monde a voté')
            ->assertSee('Personne ne correspond');
    }

    public function test_refuser_avec_une_raison(): void
    {
        $s = Sondage::factory()->propose()->create(['createur_pg_id' => $this->createur->id]);

        Livewire::actingAs($this->publieur)->test(Examiner::class, ['sondage' => $s])
            ->call('refuser')
            ->assertSee('Donne la raison')
            ->set('raisonRefus', 'Pas pour cette année.')
            ->call('refuser');

        $this->assertSame(StatutSondage::Refuse, $s->fresh()->statut);
        $this->assertSame('Pas pour cette année.', $s->fresh()->motif_decision);
    }

    public function test_cloturer_et_annuler_depuis_la_page_du_sondage(): void
    {
        $s = $this->publie();
        $autre = $this->publie();

        Livewire::actingAs($this->publieur)->test(Examiner::class, ['sondage' => $s])
            ->set('raisonCloture', 'Assez de réponses')
            ->call('cloturer');
        Livewire::actingAs($this->publieur)->test(Examiner::class, ['sondage' => $autre])
            ->set('raisonAnnulation', 'Doublon')
            ->call('annuler');

        $this->assertTrue($s->fresh()->estClos());
        $this->assertSame(StatutSondage::Annule, $autre->fresh()->statut);
    }

    public function test_dispenser_depuis_la_page_du_sondage(): void
    {
        $s = $this->publie(['obligatoire' => true], true);
        $pg = $this->pg();

        Livewire::actingAs($this->publieur)->test(Examiner::class, ['sondage' => $s])
            ->assertSee($pg->nomAffiche())
            ->set("motifs.{$pg->id}", 'En stage')
            ->call('dispenser', $pg->id)
            ->assertSee('En stage')
            ->call('retirerLaDispense', $pg->id)
            ->assertDontSee('En stage');

        $this->assertSame(0, $s->dispenses()->count());
    }

    public function test_la_page_de_gestion_d_un_sondage_est_reservee_au_createur_et_a_ceux_qui_publient(): void
    {
        $s = $this->publie();

        $this->actingAs($this->pg())->get(route('sondages.gerer', $s))->assertForbidden();
        $this->actingAs($this->createur)->get(route('sondages.gerer', $s))->assertOk()->assertSee('Participation');
        $this->actingAs($this->publieur)->get(route('sondages.gerer', $s))->assertOk();
    }

    // --- Export ------------------------------------------------------------------------

    public function test_l_export_csv_est_reserve_a_ceux_qui_gerent_et_apres_la_cloture(): void
    {
        $ouvert = $this->publie();
        $clos = $this->publie(['titre' => 'Soirée'], true);

        $this->actingAs($this->createur)->get(route('sondages.export', $ouvert))->assertForbidden();
        $this->actingAs($this->pg())->get(route('sondages.export', $clos))->assertForbidden();

        $reponse = $this->actingAs($this->publieur)->get(route('sondages.export', $clos))->assertOk();
        $this->assertStringContainsString('text/csv', $reponse->headers->get('Content-Type'));
        $this->assertStringContainsString('"Choix";"Votes"', $reponse->getContent());
    }

    public function test_l_export_nominatif_n_existe_pas_pour_un_vote_anonyme(): void
    {
        $anonyme = $this->publie(['anonyme' => true], true);
        $public = $this->publie([], true);

        $this->actingAs($this->publieur)->get(route('sondages.export', [$anonyme, 'detail' => 1]))->assertNotFound();
        $this->actingAs($this->publieur)->get(route('sondages.export', [$public, 'detail' => 1]))->assertOk()
            ->assertSee('Buque');
        $this->assertDatabaseHas('historique', ['action' => 'sondage.export_nominatif']);
    }

    public function test_la_description_garde_ses_retours_a_la_ligne(): void
    {
        $sondage = Sondage::factory()->publie()->create(['description' => "Samedi\nou dimanche"]);

        $html = $this->actingAs(Pg::factory()->create())->get(route('sondages.voir', $sondage))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/whitespace-pre-line[^>]*>\s*Samedi\nou dimanche/', $html);
    }
}
