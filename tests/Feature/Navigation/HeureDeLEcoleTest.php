<?php

namespace Tests\Feature\Navigation;

use App\Domaines\Amphis\Horloge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * La base garde des instants en UTC ; tout ce qu'on affiche (et les heures de
 * règle comme « fin de soirée ») est à l'heure de l'école.
 */
class HeureDeLEcoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_instant_s_affiche_a_l_heure_de_paris_hiver_et_ete(): void
    {
        $this->assertSame('14/12 01:53', Horloge::afficher(Carbon::parse('2026-12-14 00:53:00', 'UTC')));
        $this->assertSame('14/07 02:53', Horloge::afficher(Carbon::parse('2026-07-14 00:53:00', 'UTC')));
        $this->assertSame('01h53', Horloge::afficher(Carbon::parse('2026-12-14 00:53:00', 'UTC'), 'H\hi'));
    }

    public function test_les_bornes_d_un_jour_sont_celles_de_l_ecole_en_utc(): void
    {
        // Le 15 décembre à Paris commence le 14 à 23 h UTC et finit le 15 à 22 h 59 min 59 s UTC.
        $this->assertSame('2026-12-14 23:00:00', Horloge::debutDuJour('2026-12-15')->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-15 22:59:59', Horloge::finDuJour('2026-12-15')->format('Y-m-d H:i:s'));
        // En été : deux heures de décalage.
        $this->assertSame('2026-07-14 22:00:00', Horloge::debutDuJour(Carbon::parse('2026-07-15'))->format('Y-m-d H:i:s'));
    }

    public function test_aujourd_hui_est_le_jour_de_l_ecole(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 23:30:00', 'UTC'));
        $this->assertSame('2026-12-15', Horloge::aujourdhui());
        Carbon::setTestNow();
    }

    public function test_aucune_vue_n_affiche_une_heure_utc_brute(): void
    {
        $fautifs = [];
        $dossier = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($dossier as $fichier) {
            if ($fichier->isFile() && str_ends_with($fichier->getFilename(), '.blade.php')
                && preg_match("/->format\('[^']*H:i[^']*'\)/", file_get_contents($fichier->getPathname()))) {
                $fautifs[] = str_replace(base_path().'/', '', $fichier->getPathname());
            }
        }

        $this->assertSame([], $fautifs, 'Affiche les heures avec Horloge::afficher (heure de l\'école), pas ->format(… H:i).');
    }
}
