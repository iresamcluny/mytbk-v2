<?php

namespace Tests\Feature\Micromarche;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Micromarche\EcartsInventaire;
use App\Domaines\Micromarche\Micromarche;
use App\Domaines\Rgpd\Charte;
use App\Domaines\Stock\Inventaire;
use App\Livewire\Micromarche\CodesImprimes;
use App\Livewire\Micromarche\Suivi;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Les fausses données du micromarché sont crédibles et exploitables : le
 * gestionnaire fictif voit un suivi avec une alerte, et les soldes restent
 * justes après les achats du seeder.
 */
class FausseDonneesTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_seeder_cree_un_micromarche_avec_ses_articles_ses_achats_et_deux_inventaires(): void
    {
        $this->seed(DatabaseSeeder::class);

        $micromarche = app(Micromarche::class);
        $bar = $micromarche->bar();
        $this->assertSame('micromarché', $bar->nom);
        $this->assertFalse($bar->a_une_caisse);
        $this->assertCount(10, $micromarche->produits($bar));
        $this->assertCount(3, $micromarche->produitsSansCodeBarres($bar));
        $this->assertSame(2, Inventaire::where('pians_id', $bar->id)->count());

        $releves = app(EcartsInventaire::class)->releves($bar);
        $this->assertTrue($releves->first()['alerte'], 'Le dernier inventaire du seeder dépasse le seuil d’alerte.');

        $this->assertSame([], app(Journal::class)->ecarts(Entite::Asso));
    }

    public function test_le_gestionnaire_fictif_voit_le_suivi_et_les_codes(): void
    {
        $this->seed(DatabaseSeeder::class);

        $gestionnaire = Pg::where('email', 'micromarche@example.test')->firstOrFail();
        // Les faux comptes du seeder n'ont pas encore accepté la charte.
        app(Charte::class)->accepter($gestionnaire);
        $this->actingAs($gestionnaire)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $gestionnaire->id)->value('id')]);

        Livewire::test(Suivi::class)->assertSeeHtml('data-test="alerte-ecart"')->assertSeeHtml('data-test="ventes"');
        Livewire::test(CodesImprimes::class)->assertSee('Pomme')->assertSee('Banane')->assertSee('Cookie maison');
    }
}
