<?php

namespace Tests\Feature\Sondages;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Permission;
use App\Domaines\Sondages\BulletinSondage;
use App\Domaines\Sondages\ExportSondage;
use App\Domaines\Sondages\FormatReponse;
use App\Domaines\Sondages\Sondage;
use App\Domaines\Sondages\SondageRefuse;
use App\Domaines\Sondages\Sondages;
use App\Livewire\Sondages\Editer;
use App\Livewire\Sondages\Voir;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** Réponses écrites, « Autre », réponse facultative et format attendu. */
class ReponsesLibresTest extends TestCase
{
    use RefreshDatabase;

    private Sondages $sondages;

    private Pg $createur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sondages = app(Sondages::class);
        $this->createur = Pg::factory()->create();
        $this->donnerRole($this->createur, [Permission::CreerSondage, Permission::PublierSondage]);
    }

    private function publie(array $champs = [], array $choix = []): Sondage
    {
        $s = $this->sondages->enregistrer($this->createur, null, $champs + [
            'titre' => 'Une idée ?', 'choix' => $choix, 'cloture_le' => now()->addDays(3),
        ]);
        $this->sondages->proposer($s, $this->createur);
        $this->sondages->publier($s, $this->createur, true);

        return $s->refresh();
    }

    private function pg(): Pg
    {
        return Pg::factory()->create(['created_at' => now()->subMonths(3)]);
    }

    private function refuse(callable $action): void
    {
        try {
            $action();
            $this->fail('La réponse aurait dû être refusée.');
        } catch (SondageRefuse) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_reponse_ecrite_publique_avec_le_nom(): void
    {
        $s = $this->publie(['format' => 'texte', 'resultats_en_direct' => true]);
        $pg = $this->pg();

        $this->refuse(fn () => $this->sondages->voter($s, $pg, [], '   '));
        $this->sondages->voter($s, $pg, [], 'Une fanfare');

        $r = $this->sondages->resultats($s);
        $this->assertSame([['texte' => 'Une fanfare', 'nom' => $pg->nomAffiche()]], $r['textes']);
        $this->assertSame('Une fanfare', $this->sondages->sonTexte($s, $pg));
        $this->assertStringContainsString('Une fanfare', app(ExportSondage::class)->detail($s));
    }

    public function test_reponse_ecrite_anonyme_cachee_jusqu_a_la_cloture_et_sans_lien(): void
    {
        $s = $this->publie(['format' => 'paragraphe', 'anonyme' => true, 'resultats_en_direct' => true]);
        $this->sondages->voter($s, $this->pg(), [], 'Secret');

        $this->assertSame([], $this->sondages->resultats($s)['textes']);
        $this->assertTrue($this->sondages->resultats($s)['textes_caches']);
        $this->assertNull(BulletinSondage::query()->sole()->pg_id);

        Carbon::setTestNow(now()->addDays(4));
        $this->assertSame([['texte' => 'Secret', 'nom' => null]], $this->sondages->resultats($s->fresh())['textes']);
    }

    public function test_formats_nombre_et_date(): void
    {
        $nombre = $this->publie(['format' => 'nombre']);
        $this->refuse(fn () => $this->sondages->voter($nombre, $this->pg(), [], 'douze'));
        $this->sondages->voter($nombre, $this->pg(), [], '12,5');
        $this->sondages->voter($nombre, $this->pg(), [], '7,5');
        $this->assertSame(10.0, $this->sondages->resultats($nombre)['moyenne']);

        $date = $this->publie(['format' => 'date']);
        $this->refuse(fn () => $this->sondages->voter($date, $this->pg(), [], '2027-02-30'));
        $this->sondages->voter($date, $this->pg(), [], '2027-02-03');
        $this->assertSame('03/02/2027', $this->sondages->resultats($date)['textes'][0]['texte']);
    }

    public function test_autre_a_preciser(): void
    {
        $sans = $this->publie(choix: ['A', 'B']);
        $this->refuse(fn () => $this->sondages->voter($sans, $this->pg(), [], 'C'));

        $avec = $this->publie(['autre_possible' => true], ['A', 'B']);
        $premier = $avec->choix()->value('id');
        $this->refuse(fn () => $this->sondages->voter($avec, $this->pg(), [$premier], 'C'));
        $this->sondages->voter($avec, $this->pg(), [], 'C');

        $r = $this->sondages->resultats($avec);
        $this->assertSame(1, $r['autres']);
        $this->assertSame([0, 0], array_column($r['choix'], 'votes'));
    }

    public function test_une_reponse_facultative_peut_rester_vide_et_debloque(): void
    {
        $s = $this->publie(['facultatif' => true, 'obligatoire' => true], ['A', 'B']);
        $pg = $this->pg();
        Carbon::setTestNow(now()->addDays(4));
        $this->assertNotNull($this->sondages->bloquantPour($pg));

        $this->sondages->voter($s, $pg, []);

        $this->assertNull($this->sondages->bloquantPour($pg));
        $this->assertSame(0, BulletinSondage::query()->count());
    }

    public function test_les_textes_sont_effaces_a_l_anonymisation(): void
    {
        $s = $this->publie(['format' => 'texte']);
        $pg = $this->pg();
        $this->sondages->voter($s, $pg, [], 'Mon numéro');

        $this->assertSame('Mon numéro', $this->sondages->pourMesDonnees($pg)['votes_publics'][0]['ton_choix']);
        $this->sondages->oublier($pg);

        $this->assertSame(0, BulletinSondage::query()->count());
    }

    public function test_ecrire_et_repondre_depuis_les_ecrans(): void
    {
        Livewire::actingAs($this->createur)->test(Editer::class)
            ->set('titre', 'Quel thème ?')
            ->set('reponse', 'unique')
            ->set('choix', ['Années 80', 'Pyjama'])
            ->set('autre_possible', true)
            ->call('proposer')
            ->assertHasNoErrors();
        $s = Sondage::query()->sole();
        $this->sondages->publier($s, $this->createur);
        $pg = $this->pg();

        Livewire::actingAs($pg)->test(Voir::class, ['sondage' => $s->fresh()])
            ->set('unique', 'autre')
            ->call('voter')
            ->assertSee('Précise ta réponse')
            ->set('autre', 'Pirates')
            ->call('voter')
            ->assertSee('Tu as voté');

        $this->assertSame('Pirates', BulletinSondage::query()->sole()->texte);
    }

    public function test_un_nombre_colle_avec_des_espaces_insecables_est_compris(): void
    {
        $this->assertSame('1000.5', FormatReponse::Nombre->lire("1\u{202F}000,5"));
        $this->assertSame('1000', FormatReponse::Nombre->lire("1\u{00A0}000 "));
    }
}
