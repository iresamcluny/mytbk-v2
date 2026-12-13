<?php

namespace Tests\Feature\Commandes;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Caisse\Produit;
use App\Domaines\Commandes\Commande;
use App\Domaines\Commandes\OptionCommande;
use App\Domaines\Commandes\ServiceCommandes;
use App\Domaines\Commandes\StatutCommande;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Les fausses données du service burger (pour tester sans rien saisir). */
class CommandesSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_seeder_cree_le_service_burger_sa_carte_son_role_et_des_tickets(): void
    {
        $this->seed(DatabaseSeeder::class);

        $burgers = Pians::where('slug', 'burgers')->firstOrFail();
        $this->assertNotNull(ServiceCommandes::de($burgers));
        $this->assertGreaterThanOrEqual(6, Produit::where('pians_id', $burgers->id)->count());
        $this->assertGreaterThanOrEqual(6, OptionCommande::where('pians_id', $burgers->id)->count());

        $chef = Pg::where('email', 'burgers@example.test')->firstOrFail();
        foreach ([Permission::PrendreCommande, Permission::Cuisine, Permission::GererProduits, Permission::AnnulerHorsDelai] as $p) {
            $this->assertTrue($chef->aLaPermission($p, $burgers), $p->value);
        }
        $this->assertTrue(Pg::where('email', 'burgers.comptoir@example.test')->firstOrFail()->aLaPermission(Permission::PrendreCommande, $burgers));
        $this->assertTrue(Pg::where('email', 'burgers.cuisine@example.test')->firstOrFail()->aLaPermission(Permission::Cuisine, $burgers));

        $commandes = Commande::where('pians_id', $burgers->id)->get();
        $this->assertGreaterThanOrEqual(5, $commandes->count());
        $this->assertTrue($commandes->contains('statut', StatutCommande::AFaire));
        $this->assertTrue($commandes->contains('statut', StatutCommande::Retiree));
        $this->assertSame([], app(Journal::class)->ecarts(Entite::Asso));
    }
}
