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
 * « Ma Biaude » : les apparences enregistrées suivent le compte du PG.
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
        $pg = $this->pg();
        $id = $this->actingAs($pg)->post(route('qveur.biaude.apparences.enregistrer'), $this->envoi())->json('id');
        $fichier = ApparenceBiaude::findOrFail($id)->images()->firstOrFail()->fichier;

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
    }

    /** Une apparence avec tout : fanals, bande, poches, manches en tranches, patchs. */
    private function toutesLesOptions(array $en_plus = []): array
    {
        return array_replace_recursive([
            'fanaux' => ['portes' => true, 'bouts' => true, 'gauche' => ['taille' => 80, 'position' => -30, 'rotation' => 45], 'droit' => ['taille' => 60, 'position' => 0]],
            'bande' => 'matous',
            'poches' => ['droite' => true, 'blason' => 'bande', 'cadrages' => ['haut_droite' => 'etirer']],
            'manches' => ['liees' => true, 'gauche' => ['coupes' => [0.25, 0.6], 'tranches' => ['#c62a2f', null, 'image']], 'droite' => ['coupes' => [], 'tranches' => []]],
            'patchs' => [['genre' => 'pin', 'taille' => 35, 'rotation' => 12, 'point' => [0.1, 0.2, 0.15], 'normale' => [0, 0, 1]]],
        ], $en_plus);
    }

    private function envoiAvecOptions(array $options, array $images = ['manche_gauche_2', 'patch_0', 'poche_haut_gauche']): array
    {
        return $this->envoi('Complete', [
            'pieces' => array_fill_keys($images, 'image'),
            'images' => collect($images)->mapWithKeys(fn (string $piece) => [$piece => UploadedFile::fake()->image("$piece.png", 40, 40)])->all(),
            'options' => json_encode($options),
        ]);
    }

    public function test_les_fanals_la_bande_les_poches_les_manches_et_les_patchs_se_relisent(): void
    {
        $pg = $this->pg();
        $id = $this->actingAs($pg)->post(route('qveur.biaude.apparences.enregistrer'), $this->envoiAvecOptions($this->toutesLesOptions(['intrus' => 'x', 'poches' => ['intrus' => 'x']])))
            ->assertCreated()->json('id');

        $lu = $this->actingAs($pg)->getJson(route('qveur.biaude.apparences.voir', $id))->assertOk()->json();
        $this->assertSame('matous', $lu['options']['bande']);
        $this->assertSame(['taille' => 80, 'position' => -30, 'rotation' => 45], $lu['options']['fanaux']['gauche']);
        $this->assertTrue($lu['options']['fanaux']['bouts']);
        $this->assertSame('etirer', $lu['options']['poches']['cadrages']['haut_droite']);
        $this->assertSame('remplir', $lu['options']['poches']['cadrages']['bas_gauche']);
        $this->assertSame(['coupes' => [0.25, 0.6], 'tranches' => ['#c62a2f', null, 'image'], 'posees' => []], $lu['options']['manches']['gauche']);
        $this->assertSame('pin', $lu['options']['patchs'][0]['genre']);
        $this->assertSame([0.1, 0.2, 0.15], $lu['options']['patchs'][0]['point']);
        // Ce qu'on n'attend pas n'entre pas en base.
        $this->assertStringNotContainsString('intrus', json_encode(ApparenceBiaude::findOrFail($id)->reglages));

        foreach (['manche_gauche_2', 'patch_0', 'poche_haut_gauche'] as $piece) {
            $this->actingAs($pg)->get($lu['pieces'][$piece])->assertOk()->assertHeader('Content-Type', 'image/webp');
        }
        $this->actingAs($pg)->get(route('qveur.biaude.apparences.image', [$id, 'patch_1']))->assertNotFound();
        $this->actingAs($pg)->get(route('qveur.biaude.apparences.image', [$id, 'inconnue']))->assertNotFound();
    }

    public function test_les_zones_grises_et_les_images_posees_sur_une_manche_se_relisent(): void
    {
        $pg = $this->pg();
        $images = ['zone_depucelage', 'manche_gauche_posee_0'];
        $options = $this->toutesLesOptions([
            'zones' => ['depucelage' => ['couleur' => null, 'cadrage' => 'ajuster'], 'dos_gauche' => ['couleur' => '#2f8f3e'], 'intrus' => ['couleur' => '#000000']],
            'manches' => ['gauche' => ['posees' => [['bras' => 0.4, 'tour' => 0.5, 'taille' => 25, 'rotation' => -90, 'intrus' => 'x']]]],
        ]);
        $id = $this->actingAs($pg)->post(route('qveur.biaude.apparences.enregistrer'), $this->envoiAvecOptions($options, $images))->assertCreated()->json('id');

        $lu = $this->actingAs($pg)->getJson(route('qveur.biaude.apparences.voir', $id))->assertOk()->json();
        $this->assertSame(['couleur' => null, 'cadrage' => 'ajuster'], $lu['options']['zones']['depucelage']);
        $this->assertSame(['couleur' => '#2f8f3e', 'cadrage' => 'remplir'], $lu['options']['zones']['dos_gauche']);
        $this->assertSame([['bras' => 0.4, 'tour' => 0.5, 'taille' => 25, 'rotation' => -90]], $lu['options']['manches']['gauche']['posees']);
        $this->assertStringNotContainsString('intrus', json_encode($lu));
        foreach ($images as $piece) {
            $this->actingAs($pg)->get($lu['pieces'][$piece])->assertOk()->assertHeader('Content-Type', 'image/webp');
        }
    }

    public function test_les_images_posees_sur_une_manche_sont_limitees_par_un_reglage(): void
    {
        Reglages::definir('biaude.posees_max', 1, null);
        $posee = ['bras' => 0.4, 'tour' => 0.5, 'taille' => 25, 'rotation' => 0];

        $this->actingAs($this->pg())->postJson(route('qveur.biaude.apparences.enregistrer'), $this->envoiAvecOptions($this->toutesLesOptions(['manches' => ['gauche' => ['posees' => [$posee, $posee]]]])))
            ->assertStatus(422)->assertJsonValidationErrors('options.manches.gauche.posees');
    }

    private const GALON = ['place' => 'poignet', 'cote' => 'deux', 'hauteur' => 50, 'style' => 'drapeau', 'drapeau' => 'eu', 'couleur' => '#c62a2f', 'largeur' => 25];

    public function test_les_galons_se_relisent_et_leur_nombre_est_un_reglage(): void
    {
        $pg = $this->pg();
        $galons = [self::GALON, ['place' => 'corps', 'style' => 'image'] + self::GALON];
        $envoi = fn () => $this->envoiAvecOptions($this->toutesLesOptions(['galons' => [$galons[0] + ['intrus' => 'x'], $galons[1]]]), ['galon_1']);
        $id = $this->actingAs($pg)->post(route('qveur.biaude.apparences.enregistrer'), $envoi())->assertCreated()->json('id');

        $lu = $this->actingAs($pg)->getJson(route('qveur.biaude.apparences.voir', $id))->assertOk()->json();
        $this->assertEquals($galons, $lu['options']['galons']);
        $this->actingAs($pg)->get($lu['pieces']['galon_1'])->assertOk()->assertHeader('Content-Type', 'image/webp');

        Reglages::definir('biaude.galons_max', 1, null);
        $this->actingAs($pg)->postJson(route('qveur.biaude.apparences.enregistrer'), $envoi())
            ->assertStatus(422)->assertJsonValidationErrors('options.galons');
    }

    public function test_une_apparence_sans_options_reste_lisible(): void
    {
        $pg = $this->pg();
        $id = $this->actingAs($pg)->post(route('qveur.biaude.apparences.enregistrer'), $this->envoi())->assertCreated()->json('id');

        // Comme celles enregistrées avant les fanals, la bande, les poches…
        $apparence = ApparenceBiaude::findOrFail($id);
        $apparence->update(['reglages' => ['moutarde' => $apparence->reglages['moutarde'], 'cadrage' => 'remplir', 'pieces' => ['zados' => 'image', 'col' => 'exemple', 'rallonge' => null]]]);

        $lu = $this->actingAs($pg)->getJson(route('qveur.biaude.apparences.voir', $id))->assertOk()->json();
        $this->assertNull($lu['options'] ?? null);
        $this->assertStringContainsString('/images/zados', $lu['pieces']['zados']);
    }

    public function test_des_options_inattendues_sont_refusees(): void
    {
        $pg = $this->pg();
        $mauvaises = [
            'options.bande' => ['bande' => 'inconnue'],
            'options.manches.gauche.tranches.0' => ['manches' => ['gauche' => ['tranches' => ['url(x)']]]],
            'options.zones.depucelage.couleur' => ['zones' => ['depucelage' => ['couleur' => 'url(x)']]],
            'options.manches.gauche.posees.0.bras' => ['manches' => ['gauche' => ['posees' => [['bras' => 7, 'tour' => 0, 'taille' => 25, 'rotation' => 0]]]]],
            'options.galons.0.style' => ['galons' => [['style' => 'inconnu'] + self::GALON]],
            'options.galons.0.couleur' => ['galons' => [['couleur' => 'url(x)'] + self::GALON]],
            'options.galons.0.largeur' => ['galons' => [['largeur' => 900] + self::GALON]],
            'options.patchs.0.point.0' => ['patchs' => [['point' => [99]]]],
            'options.patchs.0.genre' => ['patchs' => [['genre' => 'autre']]],
            'options.poches.cadrages.bas_gauche' => ['poches' => ['cadrages' => ['bas_gauche' => 'tordu']]],
        ];
        foreach ($mauvaises as $champ => $mauvaise) {
            $this->actingAs($pg)->postJson(route('qveur.biaude.apparences.enregistrer'), $this->envoiAvecOptions($this->toutesLesOptions($mauvaise)))
                ->assertStatus(422)->assertJsonValidationErrors($champ);
        }
        $this->actingAs($pg)->postJson(route('qveur.biaude.apparences.enregistrer'), $this->envoi('Illisible', ['options' => '{pas du json']))
            ->assertStatus(422)->assertJsonValidationErrors('options');
        $this->assertSame(0, ApparenceBiaude::count());
    }

    public function test_les_plafonds_d_images_de_patchs_et_de_tranches_sont_des_reglages(): void
    {
        $pg = $this->pg();
        $envoyer = fn () => $this->actingAs($pg)->postJson(route('qveur.biaude.apparences.enregistrer'), $this->envoiAvecOptions(
            $this->toutesLesOptions(['patchs' => [1 => ['genre' => 'patch', 'taille' => 80, 'rotation' => 0, 'point' => [0, 0, 0], 'normale' => [0, 0, 1]]]]),
            ['manche_gauche_2', 'patch_0', 'patch_1', 'zados'],
        ));

        Reglages::definir('biaude.patchs_max', 1, null);
        $envoyer()->assertStatus(422)->assertJsonValidationErrors('options.patchs');
        Reglages::definir('biaude.patchs_max', 10, null);
        Reglages::definir('biaude.tranches_max', 2, null);
        $envoyer()->assertStatus(422)->assertJsonValidationErrors('options.manches.gauche.tranches');
        Reglages::definir('biaude.tranches_max', 6, null);
        Reglages::definir('biaude.images_max', 3, null);
        $envoyer()->assertStatus(422)->assertJsonFragment(['message' => 'Trop d’images dans cette apparence : 3 au plus.']);
        Reglages::definir('biaude.images_max', 20, null);
        $envoyer()->assertCreated();
    }
}
