<?php

namespace Tests\Feature\Alcoolemie;

use App\Domaines\Alcoolemie\Boisson;
use App\Domaines\Alcoolemie\ModeleAlcoolemie;
use App\Domaines\Alcoolemie\ParametresAlcoolemie;
use App\Domaines\Reglages\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Le calcul d'alcoolémie estimée (repris de l'ancien mytbk). On vérifie les
 * ordres de grandeur et le sens des variations, pas des décimales : c'est
 * une estimation.
 */
class ModeleAlcoolemieTest extends TestCase
{
    use RefreshDatabase;

    private const MAINTENANT = 1_800_000_000;

    private function modele(): ModeleAlcoolemie
    {
        return new ModeleAlcoolemie(ParametresAlcoolemie::depuisReglages());
    }

    /** Une bière (25 cl à 5 %) servie il y a $minutes minutes. */
    private function biere(int $minutes): Boisson
    {
        return new Boisson(self::MAINTENANT - $minutes * 60, ModeleAlcoolemie::grammes(25, 50));
    }

    public function test_une_biere_contient_environ_10_grammes_d_alcool_pur(): void
    {
        $this->assertEqualsWithDelta(9.86, ModeleAlcoolemie::grammes(25, 50), 0.01);
        $this->assertEqualsWithDelta(19.73, ModeleAlcoolemie::grammes(25, 50, 2), 0.01);
        $this->assertSame(0.0, ModeleAlcoolemie::grammes(25, 0));
    }

    public function test_sans_boisson_le_taux_est_nul(): void
    {
        $statut = $this->modele()->evaluer([], self::MAINTENANT, null, null);

        $this->assertSame(0.0, $statut->actuel);
        $this->assertSame(0.0, $statut->pic);
        $this->assertNull($statut->picSiServi);
        $this->assertFalse($statut->seuilDepasse());
    }

    public function test_une_biere_servie_il_y_a_5_minutes_n_a_pas_encore_d_effet_mais_le_taux_va_monter(): void
    {
        $statut = $this->modele()->evaluer([$this->biere(5)], self::MAINTENANT, 70, 'h');

        $this->assertSame(0.0, $statut->actuel);
        $this->assertGreaterThan(0.1, $statut->pic);
        $this->assertGreaterThan(10, $statut->minutesVersPic);
        $this->assertSame('hausse', $statut->tendance);
    }

    public function test_une_biere_une_heure_plus_tard_le_taux_est_haut_puis_baisse(): void
    {
        $statut = $this->modele()->evaluer([$this->biere(60)], self::MAINTENANT, 70, null);

        $this->assertGreaterThan(0.1, $statut->actuel);
        $this->assertLessThan(0.23, $statut->actuel);
        $this->assertSame('baisse', $statut->tendance);
    }

    public function test_cinq_heures_plus_tard_il_ne_reste_rien(): void
    {
        $statut = $this->modele()->evaluer([$this->biere(300)], self::MAINTENANT, 70, null);

        $this->assertSame(0.0, $statut->actuel);
    }

    public function test_plus_leger_donne_un_taux_plus_haut(): void
    {
        $leger = $this->modele()->evaluer([$this->biere(45)], self::MAINTENANT, 50, 'h');
        $lourd = $this->modele()->evaluer([$this->biere(45)], self::MAINTENANT, 90, 'h');

        $this->assertGreaterThan($lourd->actuel, $leger->actuel);
    }

    public function test_une_femme_a_un_taux_plus_haut_qu_un_homme_du_meme_poids(): void
    {
        $homme = $this->modele()->evaluer([$this->biere(45)], self::MAINTENANT, 70, 'h');
        $femme = $this->modele()->evaluer([$this->biere(45)], self::MAINTENANT, 70, 'f');

        $this->assertGreaterThan($homme->actuel, $femme->actuel);
    }

    public function test_le_profil_est_complet_seulement_avec_le_poids_et_le_sexe(): void
    {
        $this->assertTrue($this->modele()->evaluer([], self::MAINTENANT, 70, 'f')->profilComplet);
        $this->assertFalse($this->modele()->evaluer([], self::MAINTENANT, 70, null)->profilComplet);
        $this->assertFalse($this->modele()->evaluer([], self::MAINTENANT, null, 'h')->profilComplet);
    }

    public function test_le_panier_fait_monter_le_pic_et_peut_depasser_le_seuil(): void
    {
        $deuxBieres = new Boisson(self::MAINTENANT, ModeleAlcoolemie::grammes(25, 50, 2));
        $dixBieres = new Boisson(self::MAINTENANT, ModeleAlcoolemie::grammes(25, 50, 10));

        $peu = $this->modele()->evaluer([$this->biere(60)], self::MAINTENANT, 70, null, $deuxBieres);
        $beaucoup = $this->modele()->evaluer([$this->biere(60)], self::MAINTENANT, 70, null, $dixBieres);

        $this->assertGreaterThan($peu->actuel, $peu->picSiServi);
        $this->assertFalse($peu->seuilDepasse());
        $this->assertTrue($beaucoup->seuilDepasse());
        $this->assertSame($beaucoup->picSiServi, $beaucoup->tauxAVerifier());
    }

    public function test_le_temps_avant_de_pouvoir_conduire(): void
    {
        $boissons = array_map(fn () => $this->biere(60), range(1, 4));
        $statut = $this->modele()->evaluer($boissons, self::MAINTENANT, 70, null);

        $this->assertGreaterThan(0.5, $statut->actuel);
        $this->assertGreaterThan(30, $statut->minutesAvantConduite);
        $this->assertLessThan(24 * 60, $statut->minutesAvantConduite);
    }

    public function test_les_constantes_viennent_des_reglages(): void
    {
        $normal = $this->modele()->evaluer([$this->biere(45)], self::MAINTENANT, 70, 'h');

        Reglages::definir('alcoolemie.coeff_homme_milliemes', 500, null);
        $autre = $this->modele()->evaluer([$this->biere(45)], self::MAINTENANT, 70, 'h');

        $this->assertGreaterThan($normal->actuel, $autre->actuel);
    }
}
