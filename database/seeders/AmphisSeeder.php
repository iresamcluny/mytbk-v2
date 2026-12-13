<?php

namespace Database\Seeders;

use App\Domaines\Amphis\Amphis;
use App\Domaines\Amphis\DepotsPdf;
use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Permission as P;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

/**
 * Amphis de démonstration (étape 6 quinquies) : un rôle « Gestionnaires
 * d'amphi » (chef² : amphis@example.test / password, comptes fictifs du
 * seeder uniquement), deux amphis, deux plages demain et après-demain avec
 * des créneaux pris, certains confirmés, certains avec un PDF.
 */
class AmphisSeeder extends Seeder
{
    /** Le plus petit PDF valide d'une page blanche : assez pour tester le dépôt, le zip et la projection. */
    private const PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]>>endobj\ntrailer<</Root 1 0 R/Size 4>>\n%%EOF\n";

    /** @param  Collection<int, Pg>|\Illuminate\Support\Collection<int, Pg>  $pgs */
    public function run(GestionRoles $roles, Pg $admin, $pgs): void
    {
        $service = app(Amphis::class);
        $depots = app(DepotsPdf::class);

        $gestionnaire = $pgs[24];
        $gestionnaire->update(['email' => 'amphis@example.test']);
        $role = $roles->creerRole($admin, 'Gestionnaires d’amphi', [P::GererAmphis], $gestionnaire);

        $amphiA = $service->creerAmphi($admin, 'Amphi A', 'Bâtiment principal', $role->id);
        $service->creerAmphi($admin, 'Amphi B', 'Bâtiment des projets', $role->id);

        $demain = Horloge::local(now())->addDay()->format('Y-m-d');
        $apresDemain = Horloge::local(now())->addDays(2)->format('Y-m-d');

        $plage = $service->ouvrirPlage($gestionnaire, $amphiA, Horloge::depuisLocal($demain, '14:00'), Horloge::depuisLocal($demain, '17:00'), 'Soutenances de projet');
        $service->ouvrirPlage($gestionnaire, $amphiA, Horloge::depuisLocal($apresDemain, '09:00'), Horloge::depuisLocal($apresDemain, '12:00'), 'Présentation des stages');

        $titres = ['Un robot qui trie les canettes', 'Mon stage à Lyon', 'Étude d’un moteur', 'Retour de mobilité à Montréal', 'Projet de fin d’année'];
        $departs = ['14:00' => 20, '14:20' => 15, '14:40' => 30, '15:15' => 10, '15:30' => 25];

        $fichier = tempnam(sys_get_temp_dir(), 'seed');
        File::put($fichier, self::PDF);

        $i = 0;
        foreach ($departs as $heure => $minutes) {
            $pg = $pgs[30 + $i];
            $debut = Horloge::depuisLocal($demain, $heure);
            $r = $service->reserver($pg, $plage, $debut, $minutes, $titres[$i], 'Présentation de '.$minutes.' minutes avec questions.');
            if ($i % 2 === 0) {
                $service->confirmer($gestionnaire, $r);
            }
            if ($i < 3) {
                $depots->deposer($pg, $r, new UploadedFile($fichier, 'presentation-'.($i + 1).'.pdf', 'application/pdf', null, true));
            }
            $i++;
        }

        File::delete($fichier);
    }
}
