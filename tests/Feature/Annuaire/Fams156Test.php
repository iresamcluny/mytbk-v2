<?php

namespace Tests\Feature\Annuaire;

use App\Domaines\Annuaire\Fams156;
use App\Domaines\Annuaire\Pg;
use App\Livewire\Annuaire\Annuaire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** La fam's 156 s'affiche avec la police Kremlin, partout où un PG est nommé. */
class Fams156Test extends TestCase
{
    use RefreshDatabase;

    private const ECRIT = '<span class="fams-156">156</span>';

    public function test_le_nom_d_un_pg_156_a_sa_police_et_le_texte_simple_ne_change_pas(): void
    {
        $pg = Pg::factory()->make(['buque' => 'Zébu', 'fams' => '156', 'tbk' => 'Cl', 'promo' => 225]);

        $this->assertSame('Zébu '.self::ECRIT.' Cl225', (string) $pg->nomEnHtml());
        $this->assertSame('Zébu '.self::ECRIT, (string) $pg->buqueEtFams());
        $this->assertSame('Zébu 156 Cl225', $pg->nomAffiche());
    }

    public function test_les_autres_pg_gardent_la_police_du_site(): void
    {
        foreach (['15', '1156', '1560', '92-123'] as $fams) {
            $pg = Pg::factory()->make(['buque' => 'Zébu', 'fams' => $fams, 'tbk' => 'Cl', 'promo' => 225]);
            $this->assertSame($pg->nomAffiche(), (string) $pg->nomEnHtml());
        }

        // Une prom's 156 ou une buque « 156 » n'est pas une fam's.
        $ancien = Pg::factory()->make(['buque' => '156', 'fams' => '12', 'tbk' => 'Cl', 'promo' => 156]);
        $this->assertSame('156 12 Cl156', (string) $ancien->nomEnHtml());
    }

    public function test_une_fams_double_qui_contient_156_est_reconnue(): void
    {
        $pg = Pg::factory()->make(['buque' => 'Zébu', 'fams' => '92-156', 'tbk' => 'Cl', 'promo' => 225]);

        $this->assertSame('Zébu 92-'.self::ECRIT.' Cl225', (string) $pg->nomEnHtml());
        $this->assertSame('À Zébu 92-'.self::ECRIT.' Cl225.', (string) Fams156::phrase('À '.$pg->nomAffiche().'.'));
    }

    #[DataProvider('phrases')]
    public function test_dans_une_phrase_seul_le_156_d_un_pg_est_reconnu(string $phrase, string $attendu): void
    {
        $this->assertSame($attendu, (string) Fams156::phrase($phrase));
    }

    public static function phrases(): array
    {
        return [
            'un envoi' => ['156,00 € envoyés à Zébu 156 Cl225', '156,00 € envoyés à Zébu '.self::ECRIT.' Cl225'],
            'deux PG' => ['Zébu 156 Cl225, Zouzou 156-12 Ai224', 'Zébu '.self::ECRIT.' Cl225, Zouzou '.self::ECRIT.'-12 Ai224'],
            'une quantité' => ['156 bières à 156 €', '156 bières à 156 €'],
            'un volume' => ['156 cl', '156 cl'],
            'vide' => ['', ''],
        ];
    }

    public function test_aucun_html_venu_d_un_nom_ne_passe(): void
    {
        $pg = Pg::factory()->make(['buque' => '<b>Zébu</b>', 'fams' => '156', 'tbk' => 'Cl', 'promo' => 225]);

        $this->assertSame('&lt;b&gt;Zébu&lt;/b&gt; '.self::ECRIT.' Cl225', (string) $pg->nomEnHtml());
        $this->assertSame('&lt;b&gt;Zébu&lt;/b&gt; '.self::ECRIT.' Cl225', (string) Fams156::phrase($pg->nomAffiche()));
    }

    public function test_une_recherche_surligne_sans_perdre_la_police(): void
    {
        $this->assertSame('<mark class="surligne">'.self::ECRIT.'</mark>', (string) Fams156::fams('156', '156'));
        $this->assertSame(
            '<mark class="surligne"><span class="fams-156">15</span></mark><span class="fams-156">6</span>',
            (string) Fams156::fams('156', '15'),
        );
    }

    public function test_l_annuaire_l_accueil_et_le_menu_montrent_la_police(): void
    {
        $pg = Pg::factory()->create(['buque' => 'Zébu', 'fams' => '156', 'tbk' => 'Cl', 'promo' => 225]);
        $this->actingAs($pg);

        $this->get(route('accueil'))->assertOk()
            ->assertSee('Sal’ss Zébu '.self::ECRIT.' !', false)
            ->assertSee('Zébu '.self::ECRIT.' Cl225', false);
        Livewire::test(Annuaire::class)->set('recherche', 'Zébu')->assertSeeHtml('fams-156');
    }

    /** Une nouvelle page qui affiche un PG avec le texte simple oublierait la police. */
    public function test_aucune_vue_n_affiche_le_nom_simple_d_un_pg(): void
    {
        $oublis = [];
        foreach (File::allFiles(resource_path('views')) as $vue) {
            foreach (file($vue->getPathname()) as $i => $ligne) {
                // Dans un attribut (aria-label, wire:confirm), le texte simple est le bon.
                $ligne = preg_replace('/[\w:.-]+="[^"]*"/', '', $ligne);
                preg_match_all('/\{\{(?!--).*?\}\}/', $ligne, $affichages);
                foreach ($affichages[0] as $affichage) {
                    if (str_contains($affichage, 'nomAffiche()') && ! str_contains($affichage, 'Fams156::')) {
                        $oublis[] = $vue->getRelativePathname().':'.($i + 1);
                    }
                }
            }
        }

        $this->assertSame([], $oublis, 'Dans une vue, écrire $pg->nomEnHtml() (ou Fams156::phrase(…) dans une phrase) au lieu de nomAffiche().');
    }

    public function test_la_police_est_fournie_par_le_site(): void
    {
        $this->assertFileExists(resource_path('polices/kremlin.ttf'));
        $css = File::get(resource_path('css/app.css'));
        $this->assertStringContainsString("url('../polices/kremlin.ttf')", $css);
        $this->assertStringContainsString('.fams-156', $css);
    }
}
