<?php

namespace Database\Seeders;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Boutique\Boutique;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Permission as P;
use App\Domaines\Pians\Pians;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * L'e-boutique du C-vis de démonstration : un petit catalogue (dont un article
 * à 0 de stock, invisible des acheteurs) et un rôle C-vis.
 *
 * Le C-vis se connecte avec cvis@example.test / password (compte fictif du
 * seeder uniquement) : il gère la boutique et peut aussi y acheter.
 */
class BoutiqueSeeder extends Seeder
{
    /** @param  Collection<int, Pg>  $pgs */
    public function run(Pians $pians, Pg $admin, Collection $pgs, GestionRoles $roles, Boutique $boutique): void
    {
        $cvis = $pgs[41];
        $cvis->update(['email' => 'cvis@example.test']);
        $roles->creerRole($admin, 'C-vis', [P::GererBoutique, P::AcheterALaBoutique], $cvis, $pians);

        foreach ([
            ['Polo de la promo', 2500, 12],
            ['Casquette', 1500, 8],
            ['Gourde', 1200, 20],
            ['Autocollants (lot de 5)', 300, 50],
            ['Sweat (épuisé)', 4000, 0],
        ] as [$nom, $prix, $stock]) {
            $boutique->enregistrerArticle($pians, $cvis, ['nom' => $nom, 'prix_centimes' => $prix, 'stock' => $stock]);
        }
    }
}
