<?php

namespace Tests\Feature\Biaude;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Biaude\ApparenceBiaude;
use App\Domaines\Biaude\PartageBiaude;
use App\Domaines\Biaude\PartagesBiaude;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Rechargement\CodeQr;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Rgpd\DonneesPersonnelles;
use App\Domaines\Rgpd\ExportDonnees;
use App\Livewire\Biaude\Zagrisoscope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Montrer sa biaude : par un lien secret (copie figée) ou au Zagrisoscope
 * (une par PG, avec son accord). Droits, retrait, modération, module, RGPD.
 */
class ZagrisoscopeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function pg(array $attributs = [], array $permissions = [Permission::VoirQveur]): Pg
    {
        $pg = Pg::factory()->create($attributs);
        $this->donnerRole($pg, $permissions);

        return $pg;
    }

    private function envoi(array $en_plus = [], array $options = []): array
    {
        return $en_plus + [
            'accord' => '1',
            'inspirer' => '0',
            'moutarde' => ['buque' => 'Zouk', 'fams' => '92-1', 'policeBuque' => 'Smokum', 'policeFams' => 'Fugaz One', 'tailleBuque' => 100, 'tailleFams' => 90],
            'cadrage' => 'remplir',
            'options' => json_encode($options),
            'pieces' => ['zados' => 'image'],
            'images' => ['zados' => UploadedFile::fake()->image('dos.png', 200, 400), 'vignette' => UploadedFile::fake()->image('vignette.png', 640, 400)],
        ];
    }

    private function montrer(Pg $pg, array $en_plus = [], array $options = []): PartageBiaude
    {
        $this->actingAs($pg)->post(route('qveur.zagrisoscope.partager'), $this->envoi($en_plus, $options))->assertCreated();

        return PartageBiaude::where('pg_id', $pg->id)->firstOrFail();
    }

    public function test_un_lien_montre_une_copie_figee_aux_pg_connectes(): void
    {
        $auteur = $this->pg();
        Storage::disk('local')->put('biaude/biaude.glb', 'modele');
        $reponse = $this->actingAs($auteur)->post(route('qveur.biaude.liens.creer'), $this->envoi())->assertCreated()->json();
        $lien = ApparenceBiaude::where('genre', 'lien')->firstOrFail();
        $this->assertSame(route('qveur.biaude.vue', $lien->jeton), $reponse['adresse']);
        $this->assertGreaterThanOrEqual(24, strlen($lien->jeton)); // on ne la devine pas

        $this->actingAs($this->pg())->get($reponse['adresse'])->assertOk()->assertSee('data-test="titre"', false)->assertSee($auteur->buque);
        $lu = $this->getJson(route('qveur.biaude.partages.voir', $lien->jeton))->assertOk()->json();
        $this->assertSame('Zouk', $lu['moutarde']['buque']);
        $this->get($lu['pieces']['zados'])->assertOk()->assertHeader('Content-Type', 'image/webp');

        $this->actingAs($this->pg([], []))->get($reponse['adresse'])->assertForbidden();
        auth()->logout();
        $this->get($reponse['adresse'])->assertRedirect(route('login'));
    }

    public function test_un_compte_desactive_n_est_plus_montre_meme_par_son_adresse(): void
    {
        $auteur = $this->pg();
        $this->actingAs($auteur)->post(route('qveur.biaude.liens.creer'), $this->envoi())->assertCreated();
        $lien = ApparenceBiaude::where('genre', 'lien')->firstOrFail();
        $sien = $this->montrer($auteur, ['inspirer' => '1']);
        $autre = $this->montrer($this->pg());
        $visiteur = $this->pg();

        $auteur->update(['etat' => EtatCompte::Desactive]);
        $this->actingAs($visiteur);
        foreach ([$lien->jeton, $sien->apparence->jeton] as $jeton) {
            $this->get(route('qveur.biaude.vue', $jeton))->assertNotFound();
            $this->getJson(route('qveur.biaude.partages.voir', $jeton))->assertNotFound();
            $this->get(route('qveur.biaude.partages.image', [$jeton, 'zados']))->assertNotFound();
        }
        $this->get(route('qveur.zagrisoscope.comparer', [$sien->id, $autre->id]))->assertNotFound();
        $this->getJson(route('qveur.zagrisoscope.inspiration', $sien))->assertNotFound();
        app(PartagesBiaude::class)->aimer($sien, $visiteur);
        $this->assertSame(0, $sien->jaime()->count());

        // Un compte réactivé retrouve ses liens.
        $auteur->update(['etat' => EtatCompte::Actif]);
        $this->getJson(route('qveur.biaude.partages.voir', $lien->jeton))->assertOk();
    }

    public function test_un_lien_ne_se_melange_pas_aux_apparences_et_son_auteur_seul_le_supprime(): void
    {
        $auteur = $this->pg();
        $this->actingAs($auteur)->post(route('qveur.biaude.liens.creer'), $this->envoi())->assertCreated();
        $lien = ApparenceBiaude::where('genre', 'lien')->firstOrFail();
        $this->assertSame([], $this->getJson(route('qveur.biaude.apparences'))->assertOk()->json());
        $this->getJson(route('qveur.biaude.liens'))->assertOk()->assertJsonCount(1);

        $this->actingAs($this->pg())->deleteJson(route('qveur.biaude.liens.supprimer', $lien))->assertNotFound();
        $this->actingAs($auteur)->deleteJson(route('qveur.biaude.liens.supprimer', $lien))->assertOk();
        $this->getJson(route('qveur.biaude.partages.voir', $lien->jeton))->assertNotFound();
        $this->assertSame([], Storage::disk('local')->allFiles('biaude/apparences'));
    }

    public function test_le_nombre_de_liens_est_un_reglage(): void
    {
        Reglages::definir('biaude.liens_max', 1, null);
        $this->actingAs($this->pg())->post(route('qveur.biaude.liens.creer'), $this->envoi())->assertCreated();
        $this->postJson(route('qveur.biaude.liens.creer'), $this->envoi())->assertUnprocessable()->assertJsonFragment(['message' => 'Tes liens sont au complet (1 au plus) : supprimes-en un dans la bulle « Apparences ».']);
    }

    public function test_on_montre_une_seule_biaude_et_seulement_avec_son_accord(): void
    {
        $pg = $this->pg();
        $this->actingAs($pg)->postJson(route('qveur.zagrisoscope.partager'), $this->envoi(['accord' => '0']))->assertUnprocessable();
        $this->assertDatabaseCount('biaude_partages', 0);

        $premier = $this->montrer($pg, [], ['bande' => 'matous']);
        $this->assertSame('matous', $premier->bande);
        $this->assertNotNull($premier->accord_le);
        $second = $this->montrer($pg, ['inspirer' => '1'], ['bande' => 'gones']);
        $this->assertSame($premier->id, $second->id); // les « j'aime » restent
        $this->assertSame('gones', $second->bande);
        $this->assertDatabaseCount('biaude_apparences', 1);

        $this->actingAs($this->pg())->get(route('qveur.zagrisoscope'))->assertOk()->assertSee($pg->nomAffiche());
    }

    public function test_la_liste_se_filtre_par_proms_fams_bande_et_recherche(): void
    {
        $zouk = $this->pg(['buque' => 'Zoukette', 'fams' => '92', 'promo' => '225']);
        $moi = $this->pg(['buque' => 'Kaporal', 'fams' => '92', 'promo' => '224']);
        $this->montrer($zouk, [], ['bande' => 'matous']);
        $this->montrer($moi, [], ['bande' => 'gones']);

        $noms = fn ($liste) => $liste->get()->map(fn ($p) => $p->pg->buque)->sort()->values()->all();
        $partages = app(PartagesBiaude::class);
        $this->assertSame(['Kaporal', 'Zoukette'], $noms($partages->liste($moi, [])));
        $this->assertSame(['Zoukette'], $noms($partages->liste($moi, ['recherche' => 'Zoukette'])));
        $this->assertSame(['Zoukette'], $noms($partages->liste($moi, ['proms' => '225'])));
        $this->assertSame(['Zoukette'], $noms($partages->liste($moi, ['bande' => 'matous'])));
        $this->assertSame(['Kaporal'], $noms($partages->liste($moi, ['vue' => 'ma_proms'])));
        $this->assertSame(['Kaporal', 'Zoukette'], $noms($partages->liste($moi, ['vue' => 'ma_fams'])));
        $this->assertSame(['Kaporal'], $noms($partages->liste($moi, ['vue' => 'ma_bande'])));

        $zouk->update(['etat' => EtatCompte::Desactive]);
        $this->assertSame(['Kaporal'], $noms($partages->liste($moi, [])));
    }

    public function test_on_aime_une_fois_jamais_la_sienne_et_la_plus_aimee_est_celle_du_mois(): void
    {
        [$auteur, $autre] = [$this->pg(), $this->pg()];
        $partage = $this->montrer($auteur);
        $partages = app(PartagesBiaude::class);
        $this->assertNull($partages->biaudeDuMois());

        Livewire::actingAs($auteur)->test(Zagrisoscope::class)->call('aimer', $partage->id);
        $this->assertDatabaseCount('biaude_jaime', 0);
        Livewire::actingAs($autre)->test(Zagrisoscope::class)->call('aimer', $partage->id)->assertSee('Biaude du mois');
        $this->assertSame($partage->id, $partages->biaudeDuMois()->id);
        $this->travel(2)->months();
        $this->assertNull($partages->biaudeDuMois());
        Livewire::actingAs($autre)->test(Zagrisoscope::class)->call('aimer', $partage->id);
        $this->assertDatabaseCount('biaude_jaime', 0); // un deuxième appui retire
    }

    public function test_on_s_inspire_des_couleurs_jamais_des_images_et_seulement_si_l_auteur_veut(): void
    {
        $curieux = $this->pg();
        $ferme = $this->montrer($this->pg());
        $this->actingAs($curieux)->getJson(route('qveur.zagrisoscope.inspiration', $ferme))->assertNotFound();

        $ouvert = $this->montrer($this->pg(), ['inspirer' => '1'], ['bande' => 'gones']);
        $lu = $this->actingAs($curieux)->getJson(route('qveur.zagrisoscope.inspiration', $ouvert))->assertOk()->json();
        $this->assertSame(['galons', 'manches', 'zones'], collect($lu)->keys()->sort()->values()->all());
        $this->actingAs($curieux)->get(route('qveur.biaude', ['inspiration' => $ouvert->id]))->assertOk();
    }

    public function test_on_compare_deux_biaudes(): void
    {
        [$un, $deux] = [$this->montrer($this->pg()), $this->montrer($this->pg())];
        Livewire::actingAs($this->pg())->test(Zagrisoscope::class)
            ->call('comparer', $un->id)->assertSee('Choisis une deuxième biaude')
            ->call('comparer', $deux->id)->assertRedirect(route('qveur.zagrisoscope.comparer', [$un->id, $deux->id]));
        $this->get(route('qveur.zagrisoscope.comparer', [$un->id, $deux->id]))->assertOk();
    }

    public function test_l_auteur_retire_la_sienne_un_moderateur_celle_des_autres_et_c_est_note(): void
    {
        $auteur = $this->pg();
        $partage = $this->montrer($auteur);
        Livewire::actingAs($this->pg())->test(Zagrisoscope::class)->call('retirer', $partage->id)->call('retirer', $partage->id)->assertForbidden();
        $this->assertModelExists($partage);

        $moderateur = $this->pg([], [Permission::VoirQveur, Permission::ModererZagrisoscope]);
        Livewire::actingAs($moderateur)->test(Zagrisoscope::class)->call('retirer', $partage->id)->assertSee('Confirmer')->call('retirer', $partage->id);
        $this->assertModelMissing($partage);
        $this->assertDatabaseHas('historique', ['action' => 'biaude.retiree_du_zagrisoscope']);

        $this->montrer($auteur);
        $this->actingAs($auteur)->deleteJson(route('qveur.zagrisoscope.retirer'))->assertOk();
        $this->assertDatabaseCount('biaude_partages', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('biaude/apparences'));
    }

    public function test_sans_le_droit_ou_module_eteint_rien_ne_s_ouvre(): void
    {
        $this->actingAs($this->pg([], []))->get(route('qveur.zagrisoscope'))->assertForbidden();

        $pg = $this->pg();
        $jeton = $this->montrer($pg)->apparence->jeton;
        $this->actingAs($pg)->get(route('qveur'))->assertSee('data-test="lien-zagrisoscope"', false);
        Reglages::definir('modules.zagrisoscope', 0, null);
        $this->get(route('qveur.zagrisoscope'))->assertNotFound();
        $this->getJson(route('qveur.biaude.partages.voir', $jeton))->assertNotFound();
        $this->get(route('qveur'))->assertOk()->assertDontSee('data-test="lien-zagrisoscope"', false);
    }

    public function test_rgpd_l_export_dit_ce_qui_est_montre_et_l_effacement_enleve_tout(): void
    {
        [$pg, $autre] = [$this->pg(), $this->pg()];
        $partages = app(PartagesBiaude::class);
        $partages->aimer($this->montrer($autre), $pg);
        $partages->aimer($this->montrer($pg), $autre);

        $export = json_encode(app(ExportDonnees::class)->pour($pg));
        foreach (['au_zagrisoscope', 'accord_donne_le', 'biaudes_aimees'] as $cle) {
            $this->assertStringContainsString($cle, $export);
        }

        MembreRole::where('pg_id', $pg->id)->delete();
        app(DonneesPersonnelles::class)->anonymiser($pg, $this->adminIresam()->id);
        $this->assertSame([$autre->id], PartageBiaude::pluck('pg_id')->all());
        $this->assertSame(0, DB::table('biaude_jaime')->count());
    }

    public function test_le_code_qr_se_donne_en_points_pour_la_fiche(): void
    {
        $points = CodeQr::points('https://exemple.test/x');
        $this->assertSame(count($points), strlen($points[0])); // carré
        $this->assertGreaterThanOrEqual(21, count($points));
    }

    /** Ni adresse extérieure, ni image d'un tiers : le décor, le mannequin et les patchs sont dessinés ici. */
    public function test_le_mannequin_et_les_fenetres_sont_dans_le_depot(): void
    {
        $this->assertIsArray(json_decode(File::get(resource_path('biaude/mannequin.json')), true));
        foreach (['mannequin', 'abbaye', 'detourage', 'broderie', 'bibliotheque', 'film', 'fiche', 'redressement'] as $module) {
            $this->assertFileExists(resource_path("js/biaude/$module.js"));
        }
        $scene = File::get(resource_path('js/biaude/scene.js'));
        foreach (["import('./mannequin')", "import('./abbaye')"] as $aLaDemande) {
            $this->assertStringContainsString($aLaDemande, $scene); // rien de plus à télécharger pour qui ne les ouvre pas
        }
    }
}
