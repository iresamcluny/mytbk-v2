<?php

namespace Tests\Feature\Reglages;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Reglages\Reglages;
use App\Livewire\Reglages\ListeReglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * L'écran admin des réglages (dont la date de début des exances).
 */
class EcranReglagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_pg_sans_le_droit_n_y_a_pas_acces(): void
    {
        $this->actingAs(Pg::factory()->create())->get('/admin/reglages')->assertForbidden();
    }

    public function test_la_recherche_des_reglages_n_a_pas_de_directive_blade_non_compilee(): void
    {
        // Un @js(...) avec une fonction fléchée n'était pas compilé : erreur JavaScript dans la page.
        $this->actingAs($this->adminIresam())->get('/admin/reglages')->assertOk()->assertDontSee('@js(', false)->assertSee('aucun-reglage', false);
    }

    public function test_l_admin_regle_la_date_des_exances_et_peut_annuler(): void
    {
        $admin = $this->adminIresam();
        $this->actingAs($admin)->get('/admin/reglages')->assertOk()->assertSee('exances.date');

        Livewire::actingAs($admin)->test(ListeReglages::class)
            ->set('valeurs.exances__date', '2027-01-04')
            ->call('enregistrer', 'exances.date')
            ->assertHasNoErrors()
            ->assertSee('Réglage « exances.date » enregistré.');

        $this->assertSame('2027-01-04', Reglages::valeur('exances.date'));
        $this->assertTrue(DB::table('historique')->where('action', 'reglage.modifie')->exists());

        Livewire::actingAs($admin)->test(ListeReglages::class)
            ->set('valeurs.exances__nombre_promos', '3')
            ->call('enregistrer', 'exances.nombre_promos')
            ->call('annulerDernierChangement');

        $this->assertSame(2, Reglages::valeur('exances.nombre_promos'));
    }

    public function test_une_date_ou_un_nombre_invalide_est_refuse(): void
    {
        Livewire::actingAs($this->adminIresam())->test(ListeReglages::class)
            ->set('valeurs.exances__date', '2027-02-30')
            ->call('enregistrer', 'exances.date')
            ->assertHasErrors('exances__date')
            ->set('valeurs.exances__nombre_promos', '9999')
            ->call('enregistrer', 'exances.nombre_promos')
            ->assertHasErrors('exances__nombre_promos')
            ->set('valeurs.exances__tbk', '')
            ->call('enregistrer', 'exances.tbk')
            ->assertHasErrors('exances__tbk');

        $this->assertNull(Reglages::valeur('exances.date'));
        $this->assertSame(2, Reglages::valeur('exances.nombre_promos'));
        $this->assertSame('Cl', Reglages::valeur('exances.tbk'));
    }

    public function test_vider_la_date_retire_le_calendrier(): void
    {
        Reglages::definir('exances.date', '2027-01-04', null);

        Livewire::actingAs($this->adminIresam())->test(ListeReglages::class)
            ->set('valeurs.exances__date', '')
            ->call('enregistrer', 'exances.date')
            ->assertHasNoErrors();

        $this->assertNull(Reglages::valeur('exances.date'));
    }

    public function test_un_reglage_sensible_demande_une_confirmation(): void
    {
        $admin = $this->adminIresam();

        Livewire::actingAs($admin)->test(ListeReglages::class)
            ->set('valeurs.argent__decouvert_asso_centimes', '80,00')
            ->call('enregistrer', 'argent.decouvert_asso_centimes')
            ->assertSee('Confirmer ce changement sensible ?')
            ->assertSee('50,00 €')
            ->assertSee('80,00 €');

        $this->assertSame(5000, Reglages::valeur('argent.decouvert_asso_centimes'));

        Livewire::actingAs($admin)->test(ListeReglages::class)
            ->set('valeurs.argent__decouvert_asso_centimes', '80')
            ->call('enregistrer', 'argent.decouvert_asso_centimes')
            ->call('confirmerChangement')
            ->assertSet('enAttente', null);

        $this->assertSame(8000, Reglages::valeur('argent.decouvert_asso_centimes'));
    }

    public function test_on_peut_abandonner_un_changement_sensible(): void
    {
        Livewire::actingAs($this->adminIresam())->test(ListeReglages::class)
            ->set('valeurs.argent__decouvert_asso_centimes', '80')
            ->call('enregistrer', 'argent.decouvert_asso_centimes')
            ->call('abandonnerChangement')
            ->assertSet('enAttente', null);

        $this->assertSame(5000, Reglages::valeur('argent.decouvert_asso_centimes'));
    }

    public function test_les_reglages_sont_ranges_en_familles_repliables_avec_recherche(): void
    {
        Livewire::actingAs($this->adminIresam())->test(ListeReglages::class)
            ->assertSee('Caisse et argent')
            ->assertSee('Prévention')
            ->assertSee('PIN serveur')
            ->assertSee('Alcoolémie')
            ->assertSee('data-test="recherche-reglages"', false)
            ->assertSee('data-test="tout-replier"', false)
            // la recherche se fait dans le navigateur : toutes les lignes sont dans la page
            ->assertSee('argent.decouvert_asso_centimes')
            ->assertSee('pin.essais_max')
            ->assertSee('data-repli="caisse-et-argent"', false);
    }

    public function test_chaque_prefixe_de_reglage_a_sa_famille_et_son_titre(): void
    {
        $familles = Reglages::parFamilles();

        $this->assertArrayNotHasKey(Reglages::AUTRES, $familles, 'Un préfixe de config/mytbk.php manque dans Reglages::FAMILLES.');
        $this->assertCount(7, $familles);

        // Aucun réglage perdu ni compté deux fois.
        $nombre = collect($familles)->flatten(1)->sum(fn ($reglages) => count($reglages));
        $this->assertSame(count(config('mytbk.reglages')), $nombre);

        foreach (array_keys(config('mytbk.reglages')) as $cle) {
            $prefixe = explode('.', $cle)[0];
            $this->assertArrayHasKey($prefixe, Reglages::GROUPES, "Titre manquant pour « $prefixe » dans Reglages::GROUPES.");
        }
    }

    public function test_un_montant_se_tape_en_euros_et_s_enregistre_en_centimes(): void
    {
        $admin = $this->adminIresam();

        $ecran = Livewire::actingAs($admin)->test(ListeReglages::class)
            // l'écran montre le montant en euros
            ->assertSet('valeurs.caisse__montant_max_centimes', '50,00')
            ->set('valeurs.caisse__montant_max_centimes', '12,5')
            ->call('enregistrer', 'caisse.montant_max_centimes')
            ->assertSee('Confirmer ce changement sensible ?')
            ->call('confirmerChangement')
            ->assertSet('valeurs.caisse__montant_max_centimes', '12,50');

        $this->assertSame(1250, Reglages::valeur('caisse.montant_max_centimes'));

        $ecran->set('valeurs.caisse__montant_max_centimes', 'beaucoup')
            ->call('enregistrer', 'caisse.montant_max_centimes')
            ->assertHasErrors('caisse__montant_max_centimes');
        $this->assertSame(1250, Reglages::valeur('caisse.montant_max_centimes'));

        // Hors bornes (de 1,00 € à 500,00 €) : refusé tout de suite, en euros.
        $ecran->set('valeurs.caisse__montant_max_centimes', '900')
            ->call('enregistrer', 'caisse.montant_max_centimes')
            ->assertHasErrors('caisse__montant_max_centimes')
            ->assertSee('entre 1,00 € et 500,00 €')
            ->assertSet('enAttente', null);
        $this->assertSame(1250, Reglages::valeur('caisse.montant_max_centimes'));
    }

    public function test_enregistrer_n_apparait_que_sur_la_ligne_modifiee(): void
    {
        $ecran = Livewire::actingAs($this->adminIresam())->test(ListeReglages::class)
            ->assertDontSee('data-test="enregistrer-pin.essais_max"', false)
            ->set('valeurs.pin__essais_max', '4')
            ->assertSee('data-test="enregistrer-pin.essais_max"', false)
            ->assertDontSee('data-test="enregistrer-exances.nombre_promos"', false);

        // Enregistrer une valeur inchangée n'écrit rien dans l'historique.
        $ecran->set('valeurs.pin__essais_max', '3')->call('enregistrer', 'pin.essais_max');
        $this->assertSame(0, DB::table('historique_reglages')->count());
    }

    public function test_les_explications_des_montants_parlent_en_euros(): void
    {
        $this->assertStringNotContainsString('centimes', Reglages::explication('caisse.montant_max_centimes'));
        $this->assertStringContainsString('Exemple : 50,00 €.', Reglages::explication('caisse.montant_max_centimes'));
        // Les réglages qui ne sont pas des montants gardent leur texte.
        $this->assertSame(config('mytbk.reglages')['pin.essais_max']['explication'], Reglages::explication('pin.essais_max'));
    }

    public function test_l_historique_permet_de_retablir_une_ancienne_valeur(): void
    {
        $admin = $this->adminIresam();
        Reglages::definir('pin.essais_max', 4, $admin->id);

        Livewire::actingAs($admin)->test(ListeReglages::class)
            ->assertSee('pin.essais_max')
            ->call('retablir', DB::table('historique_reglages')->value('id'));

        $this->assertSame(3, Reglages::valeur('pin.essais_max'));
        $this->assertSame(2, DB::table('historique_reglages')->where('cle', 'pin.essais_max')->count());
    }

    public function test_la_confirmation_d_un_reglage_sensible_s_affiche_sous_ce_reglage(): void
    {
        // Sur téléphone, une confirmation en haut de page passait inaperçue :
        // le réglage ne s'enregistrait jamais (bug du 14/12, réglages HelloAsso).
        $admin = $this->adminIresam();

        $ecran = Livewire::actingAs($admin)->test(ListeReglages::class)
            ->set('valeurs.helloasso__organisation', 'mon-asso-de-test')
            ->call('enregistrer', 'helloasso.organisation');
        $this->dansCetOrdre($ecran->html(), [
            'data-test="reglage-helloasso.organisation"',
            'data-test="confirmation-reglage"',
            'data-test="reglage-helloasso.client_id"',
        ]);
        $this->assertNull(Reglages::valeur('helloasso.organisation'));

        $ecran->call('confirmerChangement')
            ->assertDispatched('enregistre', cle: 'helloasso.organisation');
        $this->dansCetOrdre($ecran->html(), [
            'data-test="reglage-helloasso.organisation"',
            'data-test="reglage-enregistre"',
            'data-test="reglage-helloasso.client_id"',
        ]);
        $this->assertSame('mon-asso-de-test', Reglages::valeur('helloasso.organisation'));
    }

    public function test_un_reglage_sensible_refuse_le_dit_avant_la_confirmation(): void
    {
        Livewire::actingAs($this->adminIresam())->test(ListeReglages::class)
            ->set('valeurs.rechargement__helloasso_actif', '2')
            ->call('enregistrer', 'rechargement.helloasso_actif')
            ->assertHasErrors('rechargement__helloasso_actif')
            ->assertSee('data-test="erreur-rechargement.helloasso_actif"', false)
            ->assertSet('enAttente', null);

        $this->assertSame(0, Reglages::valeur('rechargement.helloasso_actif'));
    }

    public function test_activer_le_rechargement_en_ligne_s_enregistre_apres_confirmation(): void
    {
        Livewire::actingAs($this->adminIresam())->test(ListeReglages::class)
            ->set('valeurs.rechargement__helloasso_actif', '1')
            ->call('enregistrer', 'rechargement.helloasso_actif')
            ->assertSee('Confirmer ce changement sensible ?')
            ->call('confirmerChangement')
            ->assertHasNoErrors();

        $this->assertSame(1, Reglages::valeur('rechargement.helloasso_actif'));
    }

    public function test_retablir_un_reglage_sensible_se_confirme_dans_l_historique(): void
    {
        $admin = $this->adminIresam();
        Reglages::definir('rechargement.helloasso_actif', 1, $admin->id);
        $ligne = DB::table('historique_reglages')->value('id');

        $ecran = Livewire::actingAs($admin)->test(ListeReglages::class)->call('retablir', $ligne);
        $this->dansCetOrdre($ecran->html(), ['data-test="historique-reglages"', 'data-test="confirmation-reglage"']);
        $ecran->call('confirmerChangement');

        $this->assertSame(0, Reglages::valeur('rechargement.helloasso_actif'));
    }

    /** Les morceaux apparaissent dans la page, dans cet ordre. */
    private function dansCetOrdre(string $html, array $morceaux): void
    {
        $position = 0;
        foreach ($morceaux as $morceau) {
            $trouve = strpos($html, $morceau, $position);
            $this->assertNotFalse($trouve, "« $morceau » manque ou n'est pas à sa place.");
            $position = $trouve + strlen($morceau);
        }
    }
}
