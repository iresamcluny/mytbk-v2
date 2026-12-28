<?php

namespace Tests\Feature\Annonces;

use App\Domaines\Annonces\Annonce;
use App\Domaines\Annonces\AnnonceImage;
use App\Domaines\Annonces\Annonces;
use App\Domaines\Annonces\StatutAnnonce;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Livewire\Annonces\ALire;
use App\Livewire\Annonces\Editer;
use App\Livewire\Annonces\Gestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Les écrans des annonces : accueil, page « à lire » à la connexion, gestion, éditeur, images. */
class EcransAnnoncesTest extends TestCase
{
    use RefreshDatabase;

    private Pg $bureau;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->bureau = Pg::factory()->create();
        $this->donnerRole($this->bureau, [Permission::PublierAnnonce]);
    }

    // --- Accueil et page « Annonces » ----------------------------------------------------------

    public function test_l_accueil_montre_les_annonces_en_ligne_et_rien_sans_annonce(): void
    {
        $pg = Pg::factory()->create();

        $this->actingAs($pg)->get('/accueil')->assertOk()->assertDontSee('data-test="annonces-accueil"', false);

        Annonce::factory()->publiee()->create(['titre' => 'Bar fermé jeudi', 'texte' => 'Désolé, c’est **jeudi**.']);
        Annonce::factory()->create(['titre' => 'Brouillon secret']);
        Annonce::factory()->retiree()->create(['titre' => 'Retirée']);
        Annonce::factory()->planifiee()->create(['titre' => 'Plus tard']);

        $this->actingAs($pg)->get('/accueil')->assertOk()
            ->assertSee('data-test="annonces-accueil"', false)
            ->assertSee('Bar fermé jeudi')
            ->assertSee('<strong>jeudi</strong>', false)
            ->assertDontSee('Brouillon secret')
            ->assertDontSee('Retirée')
            ->assertDontSee('Plus tard');
    }

    public function test_un_composant_vide_de_l_accueil_n_ajoute_pas_d_espace(): void
    {
        // Chaque composant imbriqué est enveloppé dans un <div wire:id> : vide, il ne doit pas compter dans le « gap » de la pile.
        $this->actingAs(Pg::factory()->create())->get('/accueil')->assertOk()->assertSee('pile-composants', false);
        $this->assertStringContainsString('.pile-composants > [wire\\:id]', file_get_contents(resource_path('css/app.css')));
        $this->assertStringContainsString('display: contents', file_get_contents(resource_path('css/app.css')));
    }

    public function test_l_accueil_en_montre_trois_et_renvoie_vers_la_page_annonces(): void
    {
        Annonce::factory()->publiee()->count(5)->create();
        $pg = Pg::factory()->create();

        $reponse = $this->actingAs($pg)->get('/accueil')->assertOk();

        $this->assertSame(3, substr_count($reponse->getContent(), 'data-test="annonce"'));
        $reponse->assertSee('Voir toutes les annonces (2 de plus)');
        $this->actingAs($pg)->get('/annonces')->assertOk();
        $this->assertSame(5, substr_count($this->actingAs($pg)->get('/annonces')->getContent(), 'data-test="annonce"'));
    }

    public function test_la_page_annonces_est_dans_le_menu_et_propose_la_gestion_a_ceux_qui_publient(): void
    {
        $this->actingAs(Pg::factory()->create())->get('/annonces')->assertOk()
            ->assertSee('data-test="menu-annonces"', false)
            ->assertSee('Aucune annonce pour l’instant')
            ->assertDontSee('data-test="gerer-les-annonces"', false);

        $this->actingAs($this->bureau)->get('/annonces')->assertOk()->assertSee('data-test="gerer-les-annonces"', false);
    }

    public function test_les_annonces_avec_images_ont_un_carrousel_seulement_s_il_y_en_a_plusieurs(): void
    {
        $seule = Annonce::factory()->publiee()->create(['titre' => 'Une image']);
        $this->creerImage($seule);
        $plusieurs = Annonce::factory()->publiee()->create(['titre' => 'Trois images']);
        foreach ([1, 2, 3] as $i) {
            $this->creerImage($plusieurs, "Image $i");
        }

        $html = $this->actingAs(Pg::factory()->create())->get('/annonces')->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'data-test="carrousel"'));
        $this->assertSame(1, substr_count($html, 'data-test="image-suivante"'), 'Les flèches n’existent que pour le carrousel de plusieurs images.');
        $this->assertStringContainsString('alt="Image 2"', $html);
        $this->assertStringContainsString('aria-label="Image suivante"', $html);
    }

    // --- Annonce importante à la connexion -----------------------------------------------------------

    public function test_une_annonce_importante_est_montree_avant_tout_le_reste(): void
    {
        Annonce::factory()->publiee()->importante()->create(['titre' => 'Fermeture exceptionnelle']);
        $pg = Pg::factory()->create();

        $this->actingAs($pg)->get('/accueil')->assertRedirect(route('annonces.a-lire'));
        $this->actingAs($pg)->get('/annuaire')->assertRedirect(route('annonces.a-lire'));
        $this->actingAs($pg)->get('/annonces/a-lire')->assertOk()
            ->assertSee('Fermeture exceptionnelle')
            ->assertSee('data-test="jai-lu"', false)
            ->assertSee('Se déconnecter');
    }

    public function test_j_ai_lu_ouvre_la_page_voulue_et_ne_la_montre_plus(): void
    {
        $annonce = Annonce::factory()->publiee()->importante()->create();
        $pg = Pg::factory()->create();

        $this->actingAs($pg)->get('/annuaire')->assertRedirect(route('annonces.a-lire'));
        Livewire::actingAs($pg)->test(ALire::class)->call('jaiLu', $annonce->id)->assertRedirect();

        $this->actingAs($pg)->get('/accueil')->assertOk();
        // Elle reste visible sur l'accueil, avec son badge.
        $this->actingAs($pg)->get('/accueil')->assertSee($annonce->titre)->assertSee('data-test="badge-importante"', false);
        $this->assertSame(1, DB::table('lectures_annonce')->where('annonce_id', $annonce->id)->where('pg_id', $pg->id)->count());
    }

    public function test_plusieurs_importantes_se_lisent_l_une_apres_l_autre(): void
    {
        $premiere = Annonce::factory()->publiee()->importante()->create(['titre' => 'Première', 'publiee_le' => now()->subDays(2)]);
        $seconde = Annonce::factory()->publiee()->importante()->create(['titre' => 'Seconde', 'publiee_le' => now()->subDay()]);
        $pg = Pg::factory()->create();

        Livewire::actingAs($pg)->test(ALire::class)
            ->assertSee('Première')->assertSee('encore 2 à lire')
            ->call('jaiLu', $premiere->id)
            ->assertNoRedirect()
            ->assertSee('Seconde')
            ->call('jaiLu', $seconde->id)
            ->assertRedirect(route('accueil'));
    }

    public function test_la_page_a_lire_renvoie_a_l_accueil_s_il_n_y_a_rien_a_lire(): void
    {
        Livewire::actingAs(Pg::factory()->create())->test(ALire::class)->assertRedirect(route('accueil'));
    }

    public function test_on_ne_marque_pas_lue_une_annonce_normale(): void
    {
        $normale = Annonce::factory()->publiee()->create();
        $importante = Annonce::factory()->publiee()->importante()->create();
        $pg = Pg::factory()->create();

        Livewire::actingAs($pg)->test(ALire::class)->call('jaiLu', $normale->id);

        $this->assertSame(0, DB::table('lectures_annonce')->count());
        $this->assertTrue(app(Annonces::class)->aDesAnnoncesALire($pg));
    }

    public function test_la_caisse_et_les_envois_de_formulaire_ne_sont_jamais_interrompus(): void
    {
        Annonce::factory()->publiee()->importante()->create();
        $pians = Pians::factory()->create();
        $serveur = Pg::factory()->create();
        $this->donnerRole($serveur, [Permission::Buquer], $pians);

        // Changer de mode est un envoi de formulaire (POST) : il passe.
        $this->actingAs($serveur)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $serveur->id)->value('id')])
            ->assertRedirect()->assertRedirectToRoute('service.tableau');

        // La caisse n'est pas interrompue, le reste du site oui.
        $this->actingAs($serveur)->get('/service/caisse')->assertOk();
        $this->actingAs($serveur)->get(route('service.tableau'))->assertRedirect(route('annonces.a-lire'));
    }

    public function test_la_charte_passe_avant_l_annonce(): void
    {
        Annonce::factory()->publiee()->importante()->create();
        $nouveau = Pg::factory()->sansCharte()->create();

        $this->actingAs($nouveau)->get('/accueil')->assertRedirect(route('charte.accepter'));
        $this->actingAs($nouveau)->get('/annonces/a-lire')->assertRedirect(route('charte.accepter'));
    }

    public function test_une_annonce_importante_publiee_ensuite_arrive_a_la_page_suivante(): void
    {
        $pg = Pg::factory()->create();
        $this->actingAs($pg)->get('/accueil')->assertOk();

        Annonce::factory()->publiee()->importante()->create();

        $this->actingAs($pg)->get('/annuaire')->assertRedirect(route('annonces.a-lire'));
    }

    // --- Images : droit de les voir --------------------------------------------------------------------

    private function creerImage(Annonce $annonce, ?string $alt = null): AnnonceImage
    {
        $annonce = app(Annonces::class)->enregistrer($this->bureau, $annonce, [
            'titre' => $annonce->titre, 'texte' => $annonce->texte, 'importante' => $annonce->importante, 'debut_le' => $annonce->debut_le, 'fin_le' => $annonce->fin_le,
        ], [['fichier' => UploadedFile::fake()->image('a.jpg', 640, 480), 'alt' => $alt]]);

        return $annonce->images()->get()->last();
    }

    public function test_l_image_d_une_annonce_en_ligne_est_servie_a_tout_pg_connecte_avec_des_en_tetes_sobres(): void
    {
        $annonce = Annonce::factory()->publiee()->create();
        $image = $this->creerImage($annonce);

        $this->get(route('annonces.image', $image))->assertRedirect('/login');

        $reponse = $this->actingAs(Pg::factory()->create())->get(route('annonces.image', $image));
        $reponse->assertOk()
            ->assertHeader('Content-Type', 'image/webp')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('sandbox', $reponse->headers->get('Content-Security-Policy'));
    }

    public function test_l_image_d_un_brouillon_n_est_vue_que_de_ceux_qui_gerent(): void
    {
        $annonce = Annonce::factory()->create();
        $image = $this->creerImage($annonce);

        $this->actingAs(Pg::factory()->create())->get(route('annonces.image', $image))->assertNotFound();
        $this->actingAs($this->bureau)->get(route('annonces.image', $image))->assertOk();
    }

    public function test_l_image_d_une_annonce_retiree_disparait_pour_les_pg(): void
    {
        $annonce = Annonce::factory()->publiee()->create();
        $image = $this->creerImage($annonce);
        $pg = Pg::factory()->create();
        $this->actingAs($pg)->get(route('annonces.image', $image))->assertOk();

        app(Annonces::class)->retirer($annonce->fresh(), $this->bureau);

        $this->actingAs($pg)->get(route('annonces.image', $image))->assertNotFound();
    }

    public function test_l_image_dont_le_fichier_a_disparu_est_introuvable(): void
    {
        $annonce = Annonce::factory()->publiee()->create();
        $image = $this->creerImage($annonce);
        Storage::disk('local')->delete($image->fichier);

        $this->actingAs(Pg::factory()->create())->get(route('annonces.image', $image))->assertNotFound();
    }

    // --- Gestion ---------------------------------------------------------------------------------------------

    public function test_la_gestion_est_refusee_a_un_pg_sans_droit(): void
    {
        $pg = Pg::factory()->create();

        $this->actingAs($pg)->get('/annonces/gestion')->assertForbidden();
        $this->actingAs($pg)->get('/annonces/nouvelle')->assertForbidden();
        $this->actingAs($pg)->get('/annonces/'.Annonce::factory()->create()->id.'/modifier')->assertForbidden();
        Livewire::actingAs($pg)->test(Gestion::class)->assertForbidden();
        Livewire::actingAs($pg)->test(Editer::class)->assertForbidden();
    }

    public function test_la_gestion_range_les_annonces_et_chaque_geste_se_defait(): void
    {
        $enLigne = Annonce::factory()->publiee()->create(['titre' => 'En ligne']);
        $brouillon = Annonce::factory()->create(['titre' => 'Brouillon']);
        $retiree = Annonce::factory()->retiree()->create(['titre' => 'Retirée']);

        $this->actingAs($this->bureau)->get('/annonces/gestion')->assertOk()
            ->assertSeeInOrder(['En ligne et planifiées', 'En ligne', 'Brouillons', 'Brouillon', 'Finies et retirées', 'Retirée']);

        Livewire::actingAs($this->bureau)->test(Gestion::class)
            ->call('retirer', $enLigne->id)->assertSee('L’annonce est retirée')
            ->call('publier', $enLigne->id)
            ->call('publier', $brouillon->id)
            ->call('publier', $retiree->id);

        $this->assertSame(StatutAnnonce::Publiee, $enLigne->fresh()->statut);
        $this->assertSame(StatutAnnonce::Publiee, $brouillon->fresh()->statut);
        $this->assertSame(StatutAnnonce::Publiee, $retiree->fresh()->statut);
    }

    public function test_la_gestion_refuse_de_supprimer_une_annonce_en_ligne_et_le_dit(): void
    {
        $annonce = Annonce::factory()->publiee()->create();

        Livewire::actingAs($this->bureau)->test(Gestion::class)
            ->call('supprimer', $annonce->id)
            ->assertSee('Retire l’annonce avant de la supprimer.');

        $this->assertNotNull($annonce->fresh());
    }

    public function test_la_gestion_montre_combien_ont_lu_une_importante(): void
    {
        $annonce = Annonce::factory()->publiee()->importante()->create();
        app(Annonces::class)->marquerLue($annonce, Pg::factory()->create());

        Livewire::actingAs($this->bureau)->test(Gestion::class)->assertSeeText('lue par 1 sur');
    }

    public function test_reafficher_depuis_la_gestion(): void
    {
        $annonce = Annonce::factory()->publiee()->importante()->create();
        $pg = Pg::factory()->create();
        app(Annonces::class)->marquerLue($annonce, $pg);

        Livewire::actingAs($this->bureau)->test(Gestion::class)->call('reafficher', $annonce->id);

        $this->assertTrue(app(Annonces::class)->aDesAnnoncesALire($pg));
    }

    public function test_l_admin_a_l_outil_dans_ses_tuiles(): void
    {
        $admin = $this->adminIresam();
        $this->actingAs($admin)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $admin->id)->value('id')]);

        $this->actingAs($admin)->get(route('service.tableau'))->assertOk()->assertSee('data-test="ouvrir-admin-annonces"', false);
    }

    // --- Éditeur --------------------------------------------------------------------------------------------------

    public function test_ecrire_un_brouillon_puis_le_publier(): void
    {
        $edition = Livewire::actingAs($this->bureau)->test(Editer::class)
            ->set('titre', 'Soirée de rentrée')
            ->set('texte', 'Samedi **20 h**.')
            ->call('sauver')
            ->assertHasNoErrors();

        $annonce = Annonce::firstOrFail();
        $edition->assertRedirect(route('annonces.modifier', $annonce));
        $this->assertSame(StatutAnnonce::Brouillon, $annonce->statut);

        Livewire::actingAs($this->bureau)->test(Editer::class, ['annonce' => $annonce])
            ->assertSet('titre', 'Soirée de rentrée')
            ->call('publier')
            ->assertRedirect(route('annonces.gestion'));

        $this->assertTrue($annonce->fresh()->enLigne());
    }

    public function test_les_erreurs_de_saisie_s_affichent_sans_rien_enregistrer(): void
    {
        Livewire::actingAs($this->bureau)->test(Editer::class)
            ->set('titre', 'ab')
            ->call('sauver')
            ->assertSee('Le titre doit faire entre 3 et 120 caractères.');

        $this->assertSame(0, Annonce::count());
    }

    public function test_les_dates_se_saisissent_a_l_heure_de_l_ecole(): void
    {
        // Décembre : l'école est à UTC+1.
        Livewire::actingAs($this->bureau)->test(Editer::class)
            ->set('titre', 'Avec dates')
            ->set('debut', '2027-01-10T08:00')
            ->set('fin', '2027-01-12T23:30')
            ->call('sauver');

        $annonce = Annonce::firstOrFail();
        $this->assertSame('2027-01-10 07:00', $annonce->debut_le->utc()->format('Y-m-d H:i'));
        $this->assertSame('2027-01-12 22:30', $annonce->fin_le->utc()->format('Y-m-d H:i'));
        $this->assertSame('2027-01-10T08:00', Annonce::versChamp($annonce->debut_le));
    }

    public function test_une_annonce_avec_une_date_de_debut_future_est_planifiee(): void
    {
        $edition = Livewire::actingAs($this->bureau)->test(Editer::class)
            ->set('titre', 'Plus tard')
            ->set('debut', now()->addDays(3)->format('Y-m-d\TH:i'))
            ->call('publier')
            ->assertRedirect(route('annonces.gestion'));

        $annonce = Annonce::firstOrFail();
        $this->assertTrue($annonce->planifiee());
        $this->assertCount(0, app(Annonces::class)->enLigne(Pg::factory()->create()));
    }

    public function test_une_image_choisie_attend_l_enregistrement_et_peut_etre_oubliee(): void
    {
        $edition = Livewire::actingAs($this->bureau)->test(Editer::class)
            ->set('titre', 'Avec une image')
            ->set('nouvelleImage', UploadedFile::fake()->image('a.jpg', 400, 300))
            ->assertCount('enAttente', 1)
            ->set('altEnAttente.0', 'Une affiche')
            ->set('nouvelleImage', UploadedFile::fake()->image('b.png', 400, 300))
            ->assertCount('enAttente', 2)
            ->call('oublierEnAttente', 1)
            ->assertCount('enAttente', 1)
            ->call('sauver');

        $annonce = Annonce::firstOrFail();
        $this->assertSame(1, $annonce->images()->count());
        $this->assertSame('Une affiche', $annonce->images()->first()->alt);
    }

    public function test_l_editeur_refuse_un_fichier_qui_n_est_pas_une_photo(): void
    {
        Livewire::actingAs($this->bureau)->test(Editer::class)
            ->set('nouvelleImage', UploadedFile::fake()->createWithContent('piege.svg', '<svg><script>1</script></svg>'))
            ->assertCount('enAttente', 0)
            ->assertSee('Choisis une photo JPEG, PNG ou WebP');
    }

    public function test_l_editeur_limite_le_nombre_d_images(): void
    {
        Reglages::definir('annonces.images_max', 1, $this->bureau->id);

        Livewire::actingAs($this->bureau)->test(Editer::class)
            ->set('nouvelleImage', UploadedFile::fake()->image('a.jpg', 100, 100))
            ->set('nouvelleImage', UploadedFile::fake()->image('b.jpg', 100, 100))
            ->assertCount('enAttente', 1)
            ->assertSee('Une annonce a 1 images au plus.');
    }

    public function test_retirer_une_image_se_defait_avant_d_enregistrer(): void
    {
        $annonce = Annonce::factory()->create(['auteur_pg_id' => $this->bureau->id]);
        $image = $this->creerImage($annonce);

        $edition = Livewire::actingAs($this->bureau)->test(Editer::class, ['annonce' => $annonce->fresh()])
            ->call('basculerRetrait', $image->id)
            ->assertSet('aRetirer', [$image->id])
            ->call('basculerRetrait', $image->id)
            ->assertSet('aRetirer', [])
            ->call('basculerRetrait', $image->id)
            ->call('sauver');

        $this->assertSame(0, $annonce->images()->count());
        Storage::disk('local')->assertMissing($image->fichier);
    }

    public function test_l_apercu_montre_l_annonce_comme_les_pg_la_verront(): void
    {
        $edition = Livewire::actingAs($this->bureau)->test(Editer::class)
            ->set('titre', 'Mon annonce')
            ->set('texte', 'Un **texte**')
            ->assertDontSee('data-test="apercu-annonce"', false)
            ->call('basculerApercu')
            ->assertSee('data-test="apercu-accueil"', false)
            ->assertDontSee('data-test="apercu-connexion"', false)
            ->assertSee('<strong>texte</strong>', false)
            ->set('importante', true)
            ->assertSee('data-test="apercu-connexion"', false)
            ->assertSee('J’ai lu');
    }

    public function test_corriger_une_importante_en_ligne_peut_la_reafficher_a_tous(): void
    {
        $annonce = Annonce::factory()->publiee()->importante()->create(['auteur_pg_id' => $this->bureau->id]);
        $pg = Pg::factory()->create();
        app(Annonces::class)->marquerLue($annonce, $pg);

        Livewire::actingAs($this->bureau)->test(Editer::class, ['annonce' => $annonce])
            ->call('sauver')
            ->assertSet('reafficher', false);
        $this->assertFalse(app(Annonces::class)->aDesAnnoncesALire($pg), 'Corriger une faute ne remontre pas l’annonce.');

        Livewire::actingAs($this->bureau)->test(Editer::class, ['annonce' => $annonce])
            ->set('reafficher', true)
            ->call('sauver');
        $this->assertTrue(app(Annonces::class)->aDesAnnoncesALire($pg));
    }

    public function test_seul_l_auteur_peut_reprendre_l_annonce_d_un_autre_membre_du_bureau_s_il_a_le_droit(): void
    {
        // Le droit est celui de la permission, pas de l'auteur : tout le bureau corrige les annonces de tout le bureau.
        $autre = Pg::factory()->create();
        $this->donnerRole($autre, [Permission::PublierAnnonce]);
        $annonce = Annonce::factory()->create(['auteur_pg_id' => $this->bureau->id]);

        $this->actingAs($autre)->get('/annonces/'.$annonce->id.'/modifier')->assertOk();
    }

    public function test_une_date_de_debut_illisible_ne_publie_pas_tout_de_suite(): void
    {
        // 2 h 30 n'existe pas la nuit du passage à l'heure d'été ; 2099 dépasse ce que garde la base.
        foreach (['2027-03-28T02:30', '20261-12-30T20:00', '2099-01-01T10:00'] as $debut) {
            Livewire::actingAs($this->adminIresam())->test(Editer::class)
                ->set('titre', 'Gala')->set('debut', $debut)->call('publier')
                ->assertSee('La date de début n’est pas valide');
        }

        $this->assertSame(0, Annonce::count());
    }
}
