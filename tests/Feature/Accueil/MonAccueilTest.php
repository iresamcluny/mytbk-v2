<?php

namespace Tests\Feature\Accueil;

use App\Domaines\Accueil\PersonnalisationAccueil;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Droits\Permission;
use App\Livewire\Accueil\MonAccueil;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * « Mon accueil » : raccourcis et blocs cachés, choisis par chaque PG.
 */
class MonAccueilTest extends TestCase
{
    use RefreshDatabase;

    private function pgAvecCompte(): Pg
    {
        $pg = Pg::factory()->create()->refresh();
        app(Journal::class)->ouvrirCompte(Entite::Asso, $pg->id);

        return $pg;
    }

    public function test_sans_choix_l_accueil_reste_comme_avant(): void
    {
        $pg = $this->pgAvecCompte();

        $this->actingAs($pg)->get('/accueil')
            ->assertOk()
            ->assertDontSeeHtml('data-test="raccourcis"')
            ->assertSeeHtml('data-test="bloc-mouvements"')
            ->assertSeeHtml('data-test="lien-personnaliser"');
    }

    public function test_l_accueil_salue_avec_la_buque_et_la_fams_sinon_le_prenom(): void
    {
        $pg = $this->pgAvecCompte();

        $pg->forceFill(['prenom' => 'Zoé', 'buque' => 'Zizou', 'fams' => '119'])->save();
        $this->actingAs($pg)->get('/accueil')->assertOk()->assertSee('Sal’ss Zizou 119 !');

        $pg->forceFill(['buque' => null])->save();
        $this->actingAs($pg)->get('/accueil')->assertOk()->assertSee('Sal’ss Zoé !');
    }

    public function test_un_pg_enregistre_ses_raccourcis_dans_l_ordre_et_les_voit_a_l_accueil(): void
    {
        $pg = $this->pgAvecCompte();
        $this->actingAs($pg);

        Livewire::test(MonAccueil::class)
            ->call('ajouter', 'annuaire')
            ->call('ajouter', 'mes-buquages')
            ->call('monter', 1)
            ->call('enregistrer')
            ->assertSet('raccourcis', ['mes-buquages', 'annuaire']);

        $this->assertSame(['mes-buquages', 'annuaire'], $pg->refresh()->accueil_raccourcis);

        $html = $this->get('/accueil')->assertSeeHtml('data-test="raccourci-annuaire"')->getContent();
        $this->assertLessThan(strpos($html, 'data-test="raccourci-annuaire"'), strpos($html, 'data-test="raccourci-mes-buquages"'));
    }

    public function test_un_raccourci_qu_il_ne_peut_pas_avoir_est_refuse_et_ne_s_affiche_pas(): void
    {
        $pg = $this->pgAvecCompte(); // sans la permission « Voir Tuysse »
        $this->actingAs($pg);

        Livewire::test(MonAccueil::class)
            ->call('ajouter', 'tuysse')
            ->call('ajouter', 'n-importe-quoi')
            ->assertSet('raccourcis', []);

        // Même forcé en base, le bouton ne s'affiche pas sans le droit.
        $pg->forceFill(['accueil_raccourcis' => ['tuysse', 'annuaire']])->save();
        $this->get('/accueil')
            ->assertDontSeeHtml('data-test="raccourci-tuysse"')
            ->assertSeeHtml('data-test="raccourci-annuaire"');

        // Avec le droit, il s'affiche (il était déjà dans sa liste).
        $this->donnerRole($pg, [Permission::VoirTuysse]);
        $this->assertTrue(app(PersonnalisationAccueil::class)->disponible('tuysse', $pg->fresh()));
        $this->get('/accueil')->assertSeeHtml('data-test="raccourci-tuysse"');
    }

    public function test_un_pg_peut_cacher_des_blocs_et_tout_remettre(): void
    {
        $pg = $this->pgAvecCompte();
        $this->actingAs($pg);

        Livewire::test(MonAccueil::class)
            ->set('blocsCaches', ['mouvements', 'consomme', 'inconnu'])
            ->call('enregistrer');

        $this->assertSame(['mouvements', 'consomme'], $pg->refresh()->accueil_blocs_caches);
        $this->get('/accueil')
            ->assertDontSeeHtml('data-test="bloc-mouvements"')
            ->assertDontSeeHtml('data-test="consomme-1"')
            ->assertSeeHtml('data-test="comptes"')
            ->assertSeeHtml('data-test="lien-contester"');

        Livewire::test(MonAccueil::class)->call('toutRemettre')->call('enregistrer');
        $this->assertNull($pg->refresh()->accueil_blocs_caches);
        $this->assertNull($pg->accueil_raccourcis);
        $this->get('/accueil')->assertSeeHtml('data-test="bloc-mouvements"');
    }

    public function test_les_alertes_restent_meme_avec_tous_les_blocs_caches(): void
    {
        $pg = $this->pgAvecCompte();
        $pg->forceFill(['zk_asso' => true, 'motif_zk_asso' => 'Test ZK', 'accueil_blocs_caches' => array_keys(PersonnalisationAccueil::BLOCS)])->save();

        $this->actingAs($pg)->get('/accueil')
            ->assertSee('Ton compte Asso est ZK')
            ->assertSeeHtml('sr-only') // le titre reste pour les lecteurs d'écran
            ->assertDontSeeHtml('data-test="bloc-mouvements"');
    }

    public function test_la_disposition_des_raccourcis_se_choisit_et_s_applique(): void
    {
        $pg = $this->pgAvecCompte();
        $this->actingAs($pg);

        $this->get('/accueil'); // rien de choisi : pas de bande
        Livewire::test(MonAccueil::class)
            ->assertSet('disposition', 'boutons')
            ->call('ajouter', 'annuaire')
            ->set('disposition', 'defilant')
            ->call('enregistrer');
        $this->assertSame('defilant', $pg->refresh()->accueil_disposition);
        $this->get('/accueil')->assertSeeHtml('data-disposition="defilant"')->assertSeeHtml('overflow-x-auto');

        Livewire::test(MonAccueil::class)->set('disposition', 'liste')->call('enregistrer');
        $this->get('/accueil')->assertSeeHtml('data-disposition="liste"')->assertSeeHtml('class="lien-action w-full"');

        // Une valeur inconnue retombe sur les boutons.
        Livewire::test(MonAccueil::class)->set('disposition', 'nimporte')->call('enregistrer');
        $this->assertNull($pg->refresh()->accueil_disposition);
        $this->get('/accueil')->assertSeeHtml('data-disposition="boutons"');
    }

    public function test_les_choix_d_un_pg_ne_changent_pas_l_accueil_d_un_autre(): void
    {
        $pg = $this->pgAvecCompte();
        $autre = $this->pgAvecCompte();
        $pg->forceFill(['accueil_raccourcis' => ['annuaire'], 'accueil_blocs_caches' => ['mouvements']])->save();

        $this->actingAs($autre)->get('/accueil')
            ->assertDontSeeHtml('data-test="raccourci-annuaire"')
            ->assertSeeHtml('data-test="bloc-mouvements"');
    }

    public function test_recharger_et_envoyer_ne_sont_pas_des_raccourcis(): void
    {
        $pg = $this->pgAvecCompte();
        // Un choix fait avant leur retrait est ignoré, sans erreur.
        $pg->forceFill(['accueil_raccourcis' => ['recharger', 'envoyer', 'annuaire']])->save();

        $this->actingAs($pg)->get('/accueil')
            ->assertOk()
            ->assertSeeHtml('data-test="raccourci-annuaire"')
            ->assertDontSeeHtml('data-test="raccourci-recharger"')
            ->assertDontSeeHtml('data-test="raccourci-envoyer"');

        Livewire::test(MonAccueil::class)
            ->assertSet('raccourcis', ['annuaire'])
            ->assertDontSeeHtml('data-test="ajouter-recharger"')
            ->assertDontSeeHtml('data-test="ajouter-envoyer"');
    }

    public function test_la_page_demande_une_connexion(): void
    {
        $this->get('/settings/accueil')->assertRedirect('/login');
    }
}
