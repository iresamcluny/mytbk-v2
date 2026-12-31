<?php

namespace Tests\Feature\Wifi;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Historique\Historique;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Rgpd\DonneesPersonnelles;
use App\Domaines\Rgpd\ExportDonnees;
use App\Domaines\Wifi\Wifi;
use App\Domaines\Wifi\WifiAppareil;
use App\Domaines\Wifi\WifiCompte;
use App\Domaines\Wifi\WifiRefuse;
use App\Livewire\Wifi\MonWifi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class MonWifiTest extends TestCase
{
    use RefreshDatabase;

    private const MOT_DE_PASSE = 'secret-wifi-de-test';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.wifi.url' => 'https://radius.example.test/mytbk-radius.php',
            'services.wifi.jeton' => str_repeat('a', 64),
        ]);
        Reglages::definir('modules.wifi', 1, null);
        Cache::flush();

        Http::fake(['radius.example.test/*' => function (Request $requete) {
            return match ($requete['action']) {
                'verify' => Http::response($requete['password'] === self::MOT_DE_PASSE
                    ? ['ok' => true, 'username' => 'jdupont']
                    : ['ok' => false]),
                'network' => Http::response(['ok' => true, 'data' => ['users' => 120, 'sessions' => 187, 'access_points' => 33, 'observed_at' => '2026-12-31 12:00:00']]),
                'snapshot' => Http::response(['ok' => true, 'data' => [
                    'username' => $requete['username'],
                    'observed_at' => '2026-12-31 12:00:00',
                    'account' => ['state' => 'no_known_restriction', 'limit' => 3, 'expires_at' => null],
                    'totals' => ['received' => 1500000000, 'sent' => 2000000],
                    'recent_sessions' => 1,
                    'devices' => [['mac' => 'AA-BB-CC-DD-EE-FF', 'last_seen' => '2026-12-31 11:59:00']],
                    'sessions' => [['mac' => 'AA-BB-CC-DD-EE-FF', 'state' => 'recent', 'ip' => '10.1.2.3', 'ap' => 'borne-secrete']],
                    'last_reject' => null,
                ]]),
            };
        }]);
    }

    public function test_le_module_est_eteint_par_defaut(): void
    {
        $this->assertSame(0, config('mytbk.reglages')['modules.wifi']['defaut']);

        Reglages::definir('modules.wifi', 0, null);
        $this->actingAs(Pg::factory()->create())->get(route('wifi'))->assertNotFound();
    }

    public function test_un_pg_associe_son_compte_et_voit_son_acces_sans_detail_des_bornes(): void
    {
        $pg = Pg::factory()->create();

        Livewire::actingAs($pg)->test(MonWifi::class)
            ->set('identifiant', 'JDupont')
            ->set('motDePasse', self::MOT_DE_PASSE)
            ->call('associer')
            ->assertSet('motDePasse', '')
            ->assertSee('Actif')
            ->assertSee('AA-BB-CC-DD-EE-FF')
            ->assertSee('1,5 Go')
            ->assertSee('Comptes personnels connectés')
            ->assertDontSee('10.1.2.3')
            ->assertDontSee('borne-secrete');

        // Le nom gardé est celui du serveur RADIUS, pas celui tapé.
        $this->assertSame('jdupont', WifiCompte::query()->where('pg_id', $pg->id)->value('identifiant'));
        $this->assertStringNotContainsString(self::MOT_DE_PASSE, Historique::query()->get()->toJson());
    }

    public function test_un_mauvais_mot_de_passe_n_associe_rien_et_les_essais_sont_limites(): void
    {
        $pg = Pg::factory()->create();
        $wifi = app(Wifi::class);

        for ($i = 0; $i < Wifi::ESSAIS_PAR_PG; $i++) {
            try {
                $wifi->associer($pg, 'jdupont', 'faux');
                $this->fail();
            } catch (WifiRefuse) {
            }
        }

        $this->expectException(WifiRefuse::class);
        $this->expectExceptionMessage('Trop d’essais');
        $wifi->associer($pg, 'jdupont', self::MOT_DE_PASSE);
    }

    public function test_le_compte_va_a_celui_qui_prouve_le_mot_de_passe(): void
    {
        [$ancien, $nouveau] = Pg::factory()->count(2)->create();
        $wifi = app(Wifi::class);

        $wifi->associer($ancien, 'jdupont', self::MOT_DE_PASSE);
        $wifi->associer($nouveau, 'jdupont', self::MOT_DE_PASSE);

        $this->assertNull($wifi->compteDe($ancien));
        $this->assertSame('jdupont', $wifi->compteDe($nouveau)->identifiant);
    }

    public function test_nommer_un_appareil_ne_garde_pas_son_adresse(): void
    {
        $pg = Pg::factory()->create();
        $wifi = app(Wifi::class);
        $wifi->associer($pg, 'jdupont', self::MOT_DE_PASSE);
        $empreinte = $wifi->etat($pg)['appareils'][0]['empreinte'];

        $wifi->nommer($pg, $empreinte, 'Mon téléphone');

        $this->assertSame('Mon téléphone', $wifi->etat($pg)['appareils'][0]['nom']);
        $this->assertStringNotContainsString('AA-BB', WifiAppareil::query()->get()->toJson());

        $this->expectException(WifiRefuse::class);
        $wifi->nommer($pg, str_repeat('0', 64), 'Appareil d’un autre');
    }

    public function test_dissocier_export_et_anonymisation(): void
    {
        $pg = Pg::factory()->create();
        $wifi = app(Wifi::class);
        $wifi->associer($pg, 'jdupont', self::MOT_DE_PASSE);

        $this->assertSame('jdupont', app(ExportDonnees::class)->pour($pg)['wifi']['identifiant']);

        $wifi->dissocier($pg);
        $this->assertNull($wifi->compteDe($pg));

        $wifi->associer($pg, 'jdupont', self::MOT_DE_PASSE);
        app(DonneesPersonnelles::class)->anonymiser($pg, $this->adminIresam()->id);
        $this->assertSame(0, WifiCompte::query()->count());
    }

    public function test_les_totaux_des_collecteurs_sont_montres_sans_les_bornes_et_pas_quand_ils_sont_vieux(): void
    {
        $dossier = sys_get_temp_dir().'/wifi-'.uniqid();
        mkdir($dossier);
        config(['services.wifi.stats' => $dossier]);
        $ecrire = fn (string $le) => file_put_contents($dossier.'/unifi.json', json_encode([
            'observed_at' => $le, 'devices' => 432,
            'networks' => [['ssid' => 'IRESAM-1A', 'devices' => 210]],
            'access_points' => ['zones' => ['borne-secrete']],
        ]));

        $ecrire(now('UTC')->format('Y-m-d H:i:s'));
        Livewire::actingAs(Pg::factory()->create())->test(MonWifi::class)
            ->assertSee('432')->assertSee('IRESAM-1A')->assertDontSee('borne-secrete');

        $ecrire(now('UTC')->subHour()->format('Y-m-d H:i:s'));
        $this->assertNull(app(Wifi::class)->mesures()['appareils']);

        unlink($dossier.'/unifi.json');
        rmdir($dossier);
    }

    public function test_la_page_tient_quand_le_serveur_wifi_ne_repond_pas(): void
    {
        $pg = Pg::factory()->create();
        WifiCompte::query()->create(['pg_id' => $pg->id, 'identifiant' => 'jdupont']);
        config(['services.wifi.url' => null]);

        Livewire::actingAs($pg)->test(MonWifi::class)
            ->assertSee('Le serveur Wi-Fi ne répond pas')
            ->assertSee('Chiffres indisponibles');
    }
}
