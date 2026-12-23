<?php

namespace Tests\Feature\Biaude;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Biaude\ApparenceBiaude;
use App\Domaines\Biaude\Apparences;
use App\Domaines\Droits\Permission;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Rgpd\DonneesPersonnelles;
use App\Domaines\Rgpd\ExportDonnees;
use App\Livewire\Biaude\Configurateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * « Ma biaude en 3D » : les apparences enregistrées suivent le compte du PG.
 * Images nettoyées, propriétaire seul, effacement et export RGPD.
 */
class ApparencesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function pg(): Pg
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::VoirQveur]);

        return $pg;
    }

    private function envoi(string $nom = 'Ma biaude', array $en_plus = []): array
    {
        return $en_plus + [
            'nom' => $nom,
            'moutarde' => ['buque' => 'Zouk', 'fams' => '92-1', 'policeBuque' => 'Smokum', 'policeFams' => 'Fugaz One', 'tailleBuque' => 100, 'tailleFams' => 90],
            'cadrage' => 'remplir',
            'pieces' => ['zados' => 'image', 'col' => 'exemple'],
            'images' => ['zados' => UploadedFile::fake()->image('dos.png', 200, 400)],
        ];
    }

    public function test_une_apparence_s_enregistre_avec_son_image_nettoyee_et_se_relit(): void
    {
        $pg = $this->pg();

        $id = $this->actingAs($pg)->post(route('qveur.biaude.apparences.enregistrer'), $this->envoi())
            ->assertCreated()->json('id');

        $apparence = ApparenceBiaude::findOrFail($id);
        $this->assertSame($pg->id, $apparence->pg_id);
        $image = $apparence->images()->where('piece', 'zados')->firstOrFail();
        $this->assertSame('image/webp', $image->mime); // ré-encodée par NettoyageImage
        Storage::disk('local')->assertExists($image->fichier);

        $lu = $this->actingAs($pg)->getJson(route('qveur.biaude.apparences.voir', $apparence))->assertOk()->json();
        $this->assertSame('Zouk', $lu['moutarde']['buque']);
        $this->assertSame('exemple', $lu['pieces']['col']);
        $this->assertNull($lu['pieces']['rallonge']);
        $this->assertStringContainsString('/images/zados', $lu['pieces']['zados']);

        $this->actingAs($pg)->get($lu['pieces']['zados'])->assertOk()
            ->assertHeader('Content-Type', 'image/webp')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($pg)->getJson(route('qveur.biaude.apparences'))->assertOk()->assertJsonFragment(['nom' => 'Ma biaude']);
    }

    public function test_le_meme_nom_remplace_l_ancienne_et_efface_son_fichier(): void
    {
        $pg = $this->pg();
        $this->actingAs($pg)->post(route('qveur.biaude.apparences.enregistrer'), $this->envoi())->assertCreated();
        $ancien = ApparenceBiaude::firstOrFail()->images()->firstOrFail()->fichier;

        $this->actingAs($pg)->post(route('qveur.biaude.apparences.enregistrer'), $this->envoi('Ma biaude', ['pieces' => ['col' => 'exemple']]))->assertCreated();

        $this->assertSame(1, ApparenceBiaude::count());
        $this->assertSame(0, ApparenceBiaude::firstOrFail()->images()->count());
        Storage::disk('local')->assertMissing($ancien);
    }

    public function test_les_autres_pg_ne_voient_ni_ne_touchent_une_apparence(): void
    {
        $proprietaire = $this->pg();
        $autre = $this->pg();
        $id = $this->actingAs($proprietaire)->post(route('qveur.biaude.apparences.enregistrer'), $this->envoi())->json('id');
        $apparence = ApparenceBiaude::findOrFail($id);

        $this->actingAs($autre)->getJson(route('qveur.biaude.apparences.voir', $apparence))->assertNotFound();
        $this->actingAs($autre)->get(route('qveur.biaude.apparences.image', [$apparence, 'zados']))->assertNotFound();
        $this->actingAs($autre)->deleteJson(route('qveur.biaude.apparences.supprimer', $apparence))->assertNotFound();
        $this->actingAs($autre)->getJson(route('qveur.biaude.apparences'))->assertOk()->assertJsonMissing(['nom' => 'Ma biaude']);
        $this->assertDatabaseHas('biaude_apparences', ['id' => $id]);
    }

    public function test_sans_le_droit_ressources_c_est_refuse(): void
    {
        $pg = Pg::factory()->create();

        $this->actingAs($pg)->getJson(route('qveur.biaude.apparences'))->assertForbidden();
        $this->actingAs($pg)->post(route('qveur.biaude.apparences.enregistrer'), $this->envoi())->assertForbidden();
        $this->assertSame(0, ApparenceBiaude::count());
    }

    public function test_supprimer_efface_la_ligne_et_les_fichiers(): void
    {
        $pg = Pg::factory()->create(['etat' => EtatCompte::Desactive]);
        $apparence = app(Apparences::class)->enregistrer($pg, 'Ma biaude', [
            'moutarde' => ['buque' => 'Zouk', 'fams' => '92-1', 'policeBuque' => 'Smokum', 'policeFams' => 'Fugaz One', 'tailleBuque' => 100, 'tailleFams' => 90],
            'cadrage' => 'remplir',
            'pieces' => ['zados' => 'image', 'col' => null, 'rallonge' => null],
        ], ['zados' => UploadedFile::fake()->image('dos.png', 200, 400)]);
        $fichier = $apparence->images()->firstOrFail()->fichier;

        $this->actingAs($pg)->deleteJson(route('qveur.biaude.apparences.supprimer', $id))->assertOk();

        $this->assertDatabaseMissing('biaude_apparences', ['id' => $id]);
        $this->assertDatabaseMissing('biaude_images', ['apparence_id' => $id]);
        Storage::disk('local')->assertMissing($fichier);
    }

    public function test_un_fichier_qui_n_est_pas_une_image_est_refuse_et_rien_n_est_garde(): void
    {
        $pg = $this->pg();
        $faux = UploadedFile::fake()->createWithContent('dos.png', '<svg onload="alert(1)"></svg>');

        $this->actingAs($pg)->postJson(route('qveur.biaude.apparences.enregistrer'), $this->envoi('Piege', ['images' => ['zados' => $faux]]))
            ->assertStatus(422);

        $this->assertSame(0, ApparenceBiaude::count());
        $this->assertSame([], Storage::disk('local')->allFiles('biaude/apparences'));
    }

    public function test_le_nombre_d_apparences_est_limite_par_un_reglage(): void
    {
        $pg = $this->pg();
        Reglages::definir('biaude.apparences_max', 2, null);

        foreach (['a', 'b'] as $nom) {
            $this->actingAs($pg)->post(route('qveur.biaude.apparences.enregistrer'), $this->envoi($nom, ['pieces' => [], 'images' => []]))->assertCreated();
        }
        $this->actingAs($pg)->postJson(route('qveur.biaude.apparences.enregistrer'), $this->envoi('c', ['pieces' => [], 'images' => []]))->assertStatus(422);
        // Remplacer une existante reste possible.
        $this->actingAs($pg)->post(route('qveur.biaude.apparences.enregistrer'), $this->envoi('a', ['pieces' => [], 'images' => []]))->assertCreated();
        $this->assertSame(2, ApparenceBiaude::count());
    }

    public function test_les_apparences_sont_dans_l_export_et_effacees_a_l_anonymisation(): void
    {
        $pg = Pg::factory()->create(['etat' => EtatCompte::Desactive]);
        $apparence = app(Apparences::class)->enregistrer($pg, 'Ma biaude', [
            'moutarde' => ['buque' => 'Zouk', 'fams' => '92-1', 'policeBuque' => 'Smokum', 'policeFams' => 'Fugaz One', 'tailleBuque' => 100, 'tailleFams' => 90],
            'cadrage' => 'remplir',
            'pieces' => ['zados' => 'image', 'col' => null, 'rallonge' => null],
        ], ['zados' => UploadedFile::fake()->image('dos.png', 200, 400)]);
        $fichier = $apparence->images()->firstOrFail()->fichier;

        $export = app(ExportDonnees::class)->pour($pg);
        $this->assertSame('Ma biaude', $export['biaude']['apparences'][0]['nom']);
        $this->assertSame(['zados'], $export['biaude']['apparences'][0]['images']);

        app(DonneesPersonnelles::class)->anonymiser($pg, $this->adminIresam()->id);

        $this->assertSame(0, ApparenceBiaude::where('pg_id', $pg->id)->count());
        Storage::disk('local')->assertMissing($fichier);
    }

    public function test_la_page_donne_les_adresses_et_propose_de_reprendre_les_anciennes(): void
    {
        Storage::disk('local')->put('biaude/biaude.glb', 'modele');
        $pg = $this->pg();

        $this->actingAs($pg)->get(route('qveur.biaude'))->assertOk()
            ->assertSee('data-test="reprendre"', false)
            ->assertSee('__ID__', false);
        Livewire::actingAs($pg)->test(Configurateur::class)
            ->assertViewHas('options', fn (array $o) => $o['apparences']['liste'] === route('qveur.biaude.apparences')
                && str_contains($o['apparences']['une'], '__ID__'));
        $this->assertSame(['zados', 'col', 'rallonge'], Apparences::PIECES);
    }
}
