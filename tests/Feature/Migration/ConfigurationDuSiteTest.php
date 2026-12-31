<?php

namespace Tests\Feature\Migration;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Caisse\Produit;
use App\Domaines\Migration\ConfigurationDuSite;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ConfigurationDuSiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_configuration_passe_sans_compte_ni_argent(): void
    {
        Storage::fake('local');

        // Le « site de test » : un bar, une conso avec image, un rôle avec un PG repris et un compte de démo.
        $repris = Pg::factory()->create(['ancien_id' => 42]);
        $demo = Pg::factory()->create(['ancien_id' => null]);
        $bar = Pians::factory()->create(['slug' => 'bar-test', 'ancien_id' => 7]);
        $conso = Produit::factory()->create(['pians_id' => $bar->id, 'nom' => 'Pinte', 'prix_centimes' => 250]);
        $chemin = "consos/{$bar->id}/abc-123.webp";
        $conso->update(['image' => $chemin]);
        Storage::disk('local')->put($chemin, 'image');
        $role = $this->donnerRole($repris, [], $bar);
        $role->membres()->create(['pg_id' => $demo->id, 'niveau_id' => $role->niveaux()->firstOrFail()->id]);
        Reglages::definir('argent.buquage_libre_max_centimes', 1234, null);

        $configuration = app(ConfigurationDuSite::class);
        $fichier = json_decode(json_encode($configuration->exporter()), true);

        // La « prod » juste après la reprise : les mêmes PG et pian's, rien d'autre.
        DB::table('membres_role')->delete();
        DB::table('niveaux')->delete();
        DB::table('roles')->delete();
        DB::table('produits')->delete();
        DB::table('reglages')->delete();
        Storage::disk('local')->delete($chemin);

        $configuration->importer($fichier, essai: true);
        $this->assertSame(0, Produit::count());
        Storage::disk('local')->assertMissing($chemin);

        $rapport = $configuration->importer($fichier, essai: false);
        $this->assertSame(1, $rapport['creees']['produits']);
        $this->assertSame(1, $rapport['mises_a_jour']['pians']);
        $this->assertSame(1, $rapport['membres']);
        $this->assertSame(1, $rapport['membres_sans_compte']);
        $this->assertSame(250, Produit::firstOrFail()->prix_centimes);
        $this->assertSame(1234, Reglages::valeur('argent.buquage_libre_max_centimes'));
        Storage::disk('local')->assertExists($chemin);

        // Relancer ne double rien.
        $configuration->importer($fichier, essai: false);
        $this->assertSame(1, Produit::count());
        $this->assertSame(1, DB::table('membres_role')->count());
    }

    public function test_refuse_avant_la_reprise_de_l_ancien_buqueur(): void
    {
        $fichier = app(ConfigurationDuSite::class)->exporter();

        $this->expectException(RuntimeException::class);
        app(ConfigurationDuSite::class)->importer($fichier, essai: true);
    }
}
