<?php

namespace Database\Seeders;

use App\Domaines\Annonces\Annonce;
use App\Domaines\Annonces\Annonces;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Permission as P;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Fausses annonces pour tester l'écran (jamais de vraies données) :
 * - annonces@example.test (mot de passe « password ») peut publier ;
 * - une annonce importante avec trois images (elle s'affiche à la connexion),
 *   une annonce avec une image, une annonce de texte, une planifiée et un brouillon.
 * Les images sont des dégradés dessinés ici, sans fichier à fournir.
 */
class AnnoncesSeeder extends Seeder
{
    /** @param  Collection<int, Pg>  $pgs */
    public function run(Pg $admin, Collection $pgs, GestionRoles $roles, Annonces $annonces): void
    {
        $com = $pgs[132];
        $com->update(['email' => 'annonces@example.test', 'buque' => 'Annonces']);
        $roles->creerRole($admin, 'Communication', [P::PublierAnnonce], $com);
        $com = $com->fresh();

        $importante = $this->ecrire($annonces, $com, [
            'titre' => 'Le foy’s est fermé samedi soir',
            'texte' => "Une **fuite d’eau** dans la réserve : on répare samedi.\n\n- Le bb reste ouvert comme d’habitude\n- Réouverture du foy’s **dimanche 18 h**\n\nMerci de ta compréhension !",
            'importante' => true,
        ], [[0x1D4FB0, 0xA8387F], [0x6A4BB0, 0x1D4FB0], [0xA8387F, 0x6A4BB0]]);
        $annonces->publier($importante, $com);

        // Les faux PG l'ont déjà lue : sinon chaque compte de démo (et chaque test qui charge ces données)
        // serait renvoyé vers la page « à lire ». Seul « Annonces » la voit à sa connexion ; pour la montrer
        // à tous, « Gérer les annonces » > « Réafficher à tous ».
        DB::table('lectures_annonce')->insert($pgs->reject(fn (Pg $pg) => $pg->id === $com->id)->map(fn (Pg $pg) => [
            'annonce_id' => $importante->id, 'pg_id' => $pg->id, 'lue_le' => now(),
        ])->all());
        DB::table('lectures_annonce')->insertOrIgnore([['annonce_id' => $importante->id, 'pg_id' => $admin->id, 'lue_le' => now()]]);

        $this->publier($annonces, $com, [
            'titre' => 'Soirée de rentrée, jeudi 20 h',
            'texte' => 'Rendez-vous au foy’s. Entrée libre, [le programme est ici](https://example.test/programme).',
        ], [[0x6A4BB0, 0x1D4FB0]]);

        $this->publier($annonces, $com, [
            'titre' => 'Nouveaux horaires du bb',
            'texte' => 'Désormais ouvert **dès 17 h** du lundi au jeudi.',
        ], []);

        $planifiee = $this->ecrire($annonces, $com, [
            'titre' => 'Tournoi de baby-foot (bientôt)',
            'texte' => 'Inscriptions la semaine prochaine.',
            'debut_le' => now()->addDays(4),
        ], []);
        $annonces->publier($planifiee, $com);

        $this->ecrire($annonces, $com, ['titre' => 'Brouillon : remerciements aux bénévoles', 'texte' => 'À compléter…'], []);
    }

    private function publier(Annonces $annonces, Pg $auteur, array $champs, array $couleurs): void
    {
        $annonces->publier($this->ecrire($annonces, $auteur, $champs, $couleurs), $auteur);
    }

    /** @param  list<array{0: int, 1: int}>  $couleurs  un dégradé (haut, bas) par image */
    private function ecrire(Annonces $annonces, Pg $auteur, array $champs, array $couleurs): Annonce
    {
        $images = [];
        foreach ($couleurs as $rang => [$haut, $bas]) {
            $images[] = ['fichier' => $this->degrade($haut, $bas), 'alt' => 'Image décorative '.($rang + 1)];
        }

        return $annonces->enregistrer($auteur, null, $champs + [
            'texte' => null, 'importante' => false, 'debut_le' => null, 'fin_le' => null,
        ], $images);
    }

    /** Un dégradé vertical avec quelques cercles, enregistré en JPEG temporaire. */
    private function degrade(int $haut, int $bas): UploadedFile
    {
        [$largeur, $hauteur] = [1200, 675];
        $image = imagecreatetruecolor($largeur, $hauteur);
        for ($y = 0; $y < $hauteur; $y++) {
            $t = $y / $hauteur;
            $couleur = imagecolorallocate(
                $image,
                (int) ((($haut >> 16) & 255) * (1 - $t) + (($bas >> 16) & 255) * $t),
                (int) ((($haut >> 8) & 255) * (1 - $t) + (($bas >> 8) & 255) * $t),
                (int) (($haut & 255) * (1 - $t) + ($bas & 255) * $t),
            );
            imageline($image, 0, $y, $largeur, $y, $couleur);
        }
        imagealphablending($image, true);
        foreach ([[220, 560, 260, 28], [930, 160, 190, 40], [640, 420, 90, 60]] as [$x, $y, $rayon, $opacite]) {
            imagefilledellipse($image, $x, $y, $rayon * 2, $rayon * 2, imagecolorallocatealpha($image, 255, 255, 255, 127 - (int) ($opacite * 1.27)));
        }

        $chemin = tempnam(sys_get_temp_dir(), 'annonce').'.jpg';
        imagejpeg($image, $chemin, 88);

        return new UploadedFile($chemin, 'illustration.jpg', 'image/jpeg', null, true);
    }
}
