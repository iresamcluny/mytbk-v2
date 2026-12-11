<?php

namespace Tests\Feature\Rgpd;

use App\Domaines\Reglages\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Confidentialité et mentions légales : les noms viennent des réglages rgpd.*.
 */
class PagesLegalesTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_confidentialite_donne_le_responsable_le_contact_et_les_durees(): void
    {
        $this->get('/confidentialite')
            ->assertOk()
            ->assertSee('I-RESAM Cluny')
            ->assertSee('iresam.cluny@gmail.com')
            ->assertSee('12 mois')
            ->assertSee('90 jours')
            ->assertSee('Qui voit quoi');
    }

    public function test_les_durees_affichees_suivent_les_reglages(): void
    {
        Reglages::definir('rgpd.ip_conservation_mois', 6, null);
        Reglages::definir('rgpd.import_conservation_jours', 30, null);

        $this->get('/confidentialite')->assertSee('6 mois')->assertSee('30 jours');
    }

    public function test_le_responsable_de_l_annee_s_affiche_quand_il_est_nomme(): void
    {
        $this->get('/confidentialite')->assertDontSee('responsable RGPD de l’année');

        Reglages::definir('rgpd.referent', 'Chacal 92', null);

        $this->get('/confidentialite')->assertSee('responsable RGPD de l’année : Chacal 92', false);
    }

    public function test_les_mentions_legales_donnent_l_editeur_et_l_hebergeur(): void
    {
        $this->get('/mentions-legales')
            ->assertOk()
            ->assertSee('20 rue Porte de Paris')
            ->assertSee('dans ses locaux à Cluny');
    }

    public function test_le_referent_peut_etre_vide_mais_pas_le_responsable(): void
    {
        Reglages::definir('rgpd.referent', null, null);
        $this->assertNull(Reglages::valeur('rgpd.referent'));

        $this->expectException(InvalidArgumentException::class);
        Reglages::definir('rgpd.responsable', '', null);
    }

    public function test_un_texte_trop_long_est_refuse_selon_sa_longueur_maximale(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Reglages::definir('rgpd.contact', str_repeat('a', 121), null);
    }

    public function test_les_durees_ont_des_bornes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Reglages::definir('rgpd.ip_conservation_mois', 24, null);
    }
}
