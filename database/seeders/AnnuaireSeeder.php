<?php

namespace Database\Seeders;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\Telephone;
use App\Domaines\Droits\GestionRoles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Annuaire de démonstration : des rôles sans droit (anciennes « boquettes »)
 * avec leurs grades, des numéros de téléphone fictifs (06 39 98 xx xx, plage
 * réservée à la fiction), une fam's double et une même fam's dans deux
 * prom's, pour voir la recherche et la présentation de l'annuaire.
 */
class AnnuaireSeeder extends Seeder
{
    /** Nom du rôle => [grades du plus haut au plus bas, nombre de membres]. */
    private const BOQUETTES = [
        'Fanfare' => [['chef²', 'boul’ss', 'membre'], 9],
        'Club ski' => [['chef²', 'trésorier', 'membre'], 6],
        'Comité des fêtes' => [['chef²', 'membre'], 7],
        'Cinéclub' => [['chef²', 'membre'], 4],
    ];

    /** @param  Collection<int, Pg>|\Illuminate\Database\Eloquent\Collection<int, Pg>  $pgs */
    public function run(GestionRoles $roles, Telephone $telephones, Pg $admin, $pgs): void
    {
        // Des numéros pour deux PG sur trois ; un sur dix l'a masqué.
        foreach ($pgs->values() as $i => $pg) {
            if ($i % 3 !== 2) {
                $telephones->enregistrer($pg, sprintf('06 39 98 %02d %02d', intdiv($i, 100), $i % 100), masque: $i % 10 === 7);
            }
        }

        // Une fam's double, et la même fam's dans deux prom's.
        $pgs[40]->update(['fams' => '35-36', 'promo' => '224']);
        $pgs[41]->update(['fams' => '93', 'promo' => '224']);
        $pgs[42]->update(['fams' => '93', 'promo' => '225']);
        $pgs[43]->update(['fams' => '193', 'promo' => '224']);

        $prochain = 50;
        foreach (self::BOQUETTES as $nom => [$grades, $nombre]) {
            $role = $roles->creerRole($admin, $nom, [], $pgs[$prochain]);
            $niveaux = [];
            foreach (array_slice($grades, 1) as $grade) {
                $niveaux[] = $roles->creerNiveau($admin, $role, $grade, []);
            }
            for ($k = 1; $k < $nombre; $k++) {
                $roles->ajouterMembre($admin, $role, $pgs[$prochain + $k], $niveaux[min($k - 1, count($niveaux) - 1)]);
            }
            $prochain += $nombre;
        }
    }
}
