<?php

namespace Tests\Feature\Stats;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Caisse\GestionConsos;
use App\Domaines\Caisse\Produit;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Stats\StatsDuBar;
use App\Domaines\Stock\Stock;
use App\Livewire\Stats\EcranStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Les stats du bar : ventes par conso et par heure, litres, buquages
 * annulés ignorés, export CSV, droit « Voir les stats ».
 */
class StatsDuBarTest extends TestCase
{
    use RefreshDatabase;

    private Pians $bar;

    private Pg $zident;

    private Pg $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bar = Pians::factory()->create(['nom' => 'bb']);
        $this->zident = Pg::factory()->create();
        $this->donnerRole($this->zident, [Permission::Buquer, Permission::VoirStats], $this->bar);

        $this->client = Pg::factory()->create();
        $journal = app(Journal::class);
        $journal->ouvrirCompte($this->bar->entite, $this->client->id);
        $journal->enregistrer(new NouvelleEcriture($this->bar->entite, $this->client->id, TypeMouvement::RechargeCb, 5000, Canal::Prestataire));
    }

    private function vendre(Produit $produit, int $qte): Mouvement
    {
        return app(Buqueur::class)->buquer($this->bar, $this->client, [['id' => $produit->id, 'qte' => $qte]], $this->zident, null, (string) Str::uuid());
    }

    public function test_les_stats_comptent_les_consos_les_litres_et_ignorent_les_annulations(): void
    {
        $kro = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Pinte', 'prix_centimes' => 300, 'volume_cl' => 50]);
        $this->vendre($kro, 2);
        $annule = $this->vendre($kro, 5);
        app(Buqueur::class)->annuler($annule, $this->zident);

        $stats = app(StatsDuBar::class)->pour($this->bar, Horloge::aujourdhui(), Horloge::aujourdhui());

        $this->assertSame(1, $stats['buquages']);
        $this->assertSame(600, $stats['centimes']);
        $this->assertSame(100, $stats['centilitres']);
        $this->assertSame(2, $stats['produits'][0]['quantite']);
        $this->assertSame(2, $stats['heures'][(int) Horloge::local(now())->format('G')]['quantite']);
    }

    public function test_la_journee_est_celle_de_l_ecole_pas_celle_de_l_utc(): void
    {
        $kro = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Pinte', 'prix_centimes' => 300, 'volume_cl' => 50]);

        // 23 h 30 UTC le 14 décembre = 00 h 30 à Paris le 15.
        Carbon::setTestNow(Carbon::parse('2026-12-14 23:30:00', 'UTC'));
        $this->vendre($kro, 1);
        Carbon::setTestNow();

        $stats = app(StatsDuBar::class);
        $this->assertSame(0, $stats->pour($this->bar, '2026-12-14', '2026-12-14')['buquages']);
        $this->assertSame(1, $stats->pour($this->bar, '2026-12-15', '2026-12-15')['buquages']);
    }

    public function test_une_meme_heure_utc_reste_juste_en_ete_et_en_hiver(): void
    {
        $kro = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Pinte', 'prix_centimes' => 300]);

        // 18 h UTC = 20 h à Paris en été, 19 h en hiver ; deux ventes dans la même heure.
        foreach (['2026-07-01 18:05:00', '2026-07-01 18:55:00', '2026-12-01 18:05:00'] as $quand) {
            Carbon::setTestNow(Carbon::parse($quand, 'UTC'));
            $this->vendre($kro, 1);
        }
        Carbon::setTestNow();

        $heures = app(StatsDuBar::class)->pour($this->bar, '2026-06-01', '2026-12-31')['heures'];
        $this->assertSame([1, 2], [$heures[19]['quantite'], $heures[20]['quantite']]);
    }

    public function test_une_autre_periode_ne_compte_rien(): void
    {
        $kro = Produit::factory()->create(['pians_id' => $this->bar->id, 'prix_centimes' => 300]);
        $this->vendre($kro, 1);

        $stats = app(StatsDuBar::class)->pour($this->bar, '2020-01-01', '2020-01-31');

        $this->assertSame(0, $stats['buquages']);
        $this->assertCount(0, $stats['produits']);
    }

    public function test_l_ecran_et_l_export_csv(): void
    {
        $kro = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Pinte', 'prix_centimes' => 300, 'volume_cl' => 50]);
        $this->vendre($kro, 2);
        $this->actingAs($this->zident)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $this->zident->id)->value('id')]);

        $ecran = Livewire::test(EcranStats::class)->assertSee('Pinte')->assertDontSee('sans ceux qui ont été annulés');
        $ecran->call('exporter')->assertFileDownloaded();

        $csv = app(StatsDuBar::class)->csv(app(StatsDuBar::class)->pour($this->bar, Horloge::aujourdhui(), Horloge::aujourdhui()));
        $this->assertStringContainsString('"Pinte";"2";"6,00";"1,00"', $csv);
    }

    public function test_le_menu_montre_stats_seulement_avec_le_droit(): void
    {
        $this->actingAs($this->zident)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $this->zident->id)->value('id')]);
        $this->get(route('service.tableau'))->assertSeeHtml('data-test="menu-stats"');

        $autre = Pg::factory()->create();
        $this->donnerRole($autre, [Permission::Buquer], $this->bar);
        $this->actingAs($autre)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $autre->id)->value('id')]);
        $this->get(route('service.tableau'))->assertDontSeeHtml('data-test="menu-stats"');
    }

    public function test_sans_le_droit_voir_les_stats_c_est_refuse(): void
    {
        $autre = Pg::factory()->create();
        $this->donnerRole($autre, [Permission::Buquer], $this->bar);
        $this->actingAs($autre)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $autre->id)->value('id')]);

        $this->get(route('service.stats'))->assertForbidden();
    }

    public function test_l_ecran_montre_les_litres_par_fut(): void
    {
        $stock = app(Stock::class);
        $fut = $stock->enregistrerArticle($this->bar, $this->zident, ['nom' => 'Fût de blonde', 'unite' => 'fût', 'fut_volume_cl' => 3000]);
        $stock->recevoir($this->bar, $this->zident, [['conditionnement_id' => $fut->conditionnements()->first()->id, 'nombre' => 1]]);
        $pinte = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Pinte', 'prix_centimes' => 300, 'volume_cl' => 50]);
        app(GestionConsos::class)->definirFut($pinte, $fut->id, $this->zident);
        $stock->percuter($fut, $this->zident);
        $this->vendre($pinte, 2);
        $this->actingAs($this->zident)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $this->zident->id)->value('id')]);

        Livewire::test(EcranStats::class)
            ->assertSee('Fût de blonde')
            ->assertSee('1,0 L servis');
    }

    public function test_le_graphe_par_heure_dessine_la_barre_de_l_heure_vendue(): void
    {
        $kro = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Pinte', 'prix_centimes' => 300, 'volume_cl' => 50]);
        $this->vendre($kro, 2);
        $this->actingAs($this->zident)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $this->zident->id)->value('id')]);

        $html = Livewire::test(EcranStats::class)->html();

        $this->assertSame(24, substr_count($html, 'data-test="barre-heure"'));
        // La seule heure vendue atteint 100 % de la hauteur, les autres 0 %.
        $this->assertSame(1, substr_count($html, 'style="height: 100%"'));
        $this->assertSame(23, substr_count($html, 'style="height: 0%"'));
    }

    public function test_la_grille_heure_par_conso_dit_quoi_se_boit_a_chaque_heure(): void
    {
        $stats = app(StatsDuBar::class);
        $croise = [
            'Pinte' => [21 => 5, 22 => 12],
            'Shot' => [22 => 3],
            'Soda' => [20 => 1],
        ];

        $g = $stats->parHeure($croise);

        $this->assertSame(['Pinte', 'Shot', 'Soda'], array_column($g['lignes'], 'libelle'));
        $this->assertSame(20, $g['de']);
        $this->assertSame(22, $g['a']);
        $this->assertSame(12, $g['max']);
        $this->assertSame(['heure' => 22, 'quantite' => 15, 'libelle' => 'Pinte', 'part' => 12], $g['pic']);
        $this->assertSame(15, $g['totaux'][22]);
    }

    public function test_la_grille_regroupe_les_consos_rares_en_autres(): void
    {
        $croise = [];
        foreach (range(1, 12) as $i) {
            $croise["Conso $i"] = [22 => 20 - $i];
        }

        $g = app(StatsDuBar::class)->parHeure($croise, 8);

        $this->assertCount(8, $g['lignes']);
        $this->assertSame('Autres', $g['lignes'][7]['libelle']);
        // 7 consos gardées, les consos 8 à 12 passent dans « Autres ».
        $this->assertSame(12 + 11 + 10 + 9 + 8, $g['lignes'][7]['total']);
    }

    public function test_l_ecran_montre_la_grille_et_le_pic(): void
    {
        $kro = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Pinte', 'prix_centimes' => 300, 'volume_cl' => 50]);
        $this->vendre($kro, 3);
        $this->actingAs($this->zident)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $this->zident->id)->value('id')]);

        Livewire::test(EcranStats::class)
            ->assertSeeHtml('data-test="grille-heures"')
            // La grille se cale sur l'heure du pic à l'ouverture (téléphone).
            ->assertSeeHtml('data-pic')
            ->assertSee('Pic à '.Horloge::local(now())->format('G').' h');
    }
}
