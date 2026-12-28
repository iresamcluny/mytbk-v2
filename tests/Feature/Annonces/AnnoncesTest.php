<?php

namespace Tests\Feature\Annonces;

use App\Domaines\Annonces\Annonce;
use App\Domaines\Annonces\AnnonceRefusee;
use App\Domaines\Annonces\Annonces;
use App\Domaines\Annonces\StatutAnnonce;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Rgpd\DonneesPersonnelles;
use App\Domaines\Rgpd\ExportDonnees;
use App\Domaines\Rgpd\PurgeDonnees;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Les annonces : droits, cycle de vie, fenêtre d'affichage, lecture, RGPD. */
class AnnoncesTest extends TestCase
{
    use RefreshDatabase;

    private Annonces $annonces;

    private Pg $bureau;

    protected function setUp(): void
    {
        parent::setUp();
        $this->annonces = app(Annonces::class);
        $this->bureau = Pg::factory()->create();
        $this->donnerRole($this->bureau, [Permission::PublierAnnonce]);
    }

    private function donnees(array $surcharge = []): array
    {
        return $surcharge + ['titre' => 'Soirée de rentrée', 'texte' => 'Rendez-vous **samedi**.', 'importante' => false, 'debut_le' => null, 'fin_le' => null];
    }

    // --- Droits ---------------------------------------------------------------------------

    public function test_seuls_le_bureau_et_l_admin_publient(): void
    {
        $this->assertTrue($this->annonces->peutGerer($this->bureau));
        $this->assertTrue($this->annonces->peutGerer($this->adminIresam()));
        $this->assertFalse($this->annonces->peutGerer(Pg::factory()->create()));
    }

    public function test_un_pg_sans_droit_ne_peut_rien_ecrire(): void
    {
        $this->expectException(AnnonceRefusee::class);
        $this->annonces->enregistrer(Pg::factory()->create(), null, $this->donnees());
    }

    public function test_la_permission_se_range_dans_une_section_et_se_delegue(): void
    {
        $this->assertSame('Vie de l’école', Permission::PublierAnnonce->section());
        $this->assertTrue(Permission::PublierAnnonce->delegable());
    }

    // --- Écrire --------------------------------------------------------------------------

    public function test_une_annonce_enregistree_est_un_brouillon_note_dans_l_historique(): void
    {
        $annonce = $this->annonces->enregistrer($this->bureau, null, $this->donnees());

        $this->assertSame(StatutAnnonce::Brouillon, $annonce->statut);
        $this->assertSame($this->bureau->id, $annonce->auteur_pg_id);
        $this->assertTrue(Historique::where('action', 'annonce.creee')->exists());
        $this->assertFalse(Annonce::query()->enLigne()->exists(), 'Un brouillon n’est visible de personne.');
    }

    public function test_titre_texte_et_dates_sont_controles(): void
    {
        foreach ([
            $this->donnees(['titre' => 'ab']),
            $this->donnees(['titre' => str_repeat('x', 121)]),
            $this->donnees(['texte' => str_repeat('x', 3001)]),
            $this->donnees(['debut_le' => now()->addDays(2), 'fin_le' => now()->addDay()]),
        ] as $donnees) {
            try {
                $this->annonces->enregistrer($this->bureau, null, $donnees);
                $this->fail('Une saisie invalide a été acceptée.');
            } catch (AnnonceRefusee) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, Annonce::count());
    }

    public function test_on_corrige_une_annonce_en_ligne(): void
    {
        $annonce = Annonce::factory()->publiee()->create(['auteur_pg_id' => $this->bureau->id]);

        $this->annonces->enregistrer($this->bureau, $annonce, $this->donnees(['titre' => 'Titre corrigé']));

        $this->assertSame('Titre corrigé', $annonce->fresh()->titre);
        $this->assertSame(StatutAnnonce::Publiee, $annonce->fresh()->statut);
        $this->assertTrue(Historique::where('action', 'annonce.modifiee')->exists());
    }

    // --- Publier, retirer, supprimer (chaque geste se défait) ------------------------------------

    public function test_publier_retirer_et_remettre_en_ligne(): void
    {
        $annonce = Annonce::factory()->create(['auteur_pg_id' => $this->bureau->id]);

        $this->annonces->publier($annonce, $this->bureau);
        $this->assertTrue($annonce->fresh()->enLigne());
        $this->assertCount(1, $this->annonces->enLigne(Pg::factory()->create()));

        $this->annonces->retirer($annonce->fresh(), $this->bureau);
        $this->assertCount(0, $this->annonces->enLigne(Pg::factory()->create()));

        $this->annonces->publier($annonce->fresh(), $this->bureau);
        $this->assertCount(1, $this->annonces->enLigne(Pg::factory()->create()));
        $this->assertSame(['annonce.publiee', 'annonce.retiree', 'annonce.publiee'], Historique::whereIn('action', ['annonce.publiee', 'annonce.retiree'])->orderBy('id')->pluck('action')->all());
    }

    public function test_une_annonce_deja_publiee_ne_se_publie_pas_deux_fois(): void
    {
        $annonce = Annonce::factory()->publiee()->create();

        $this->expectException(AnnonceRefusee::class);
        $this->annonces->publier($annonce, $this->bureau);
    }

    public function test_on_ne_publie_pas_une_annonce_dont_la_fin_est_passee(): void
    {
        $annonce = Annonce::factory()->create(['fin_le' => now()->subHour()]);

        $this->expectException(AnnonceRefusee::class);
        $this->annonces->publier($annonce, $this->bureau);
    }

    public function test_la_fenetre_de_dates_decide_de_l_affichage(): void
    {
        $planifiee = Annonce::factory()->planifiee()->create();
        $terminee = Annonce::factory()->terminee()->create();
        $enCours = Annonce::factory()->publiee()->create(['debut_le' => now()->subDay(), 'fin_le' => now()->addDay()]);

        $this->assertSame([$enCours->id], $this->annonces->enLigne(Pg::factory()->create())->pluck('id')->all());
        $this->assertSame('Planifiée', $planifiee->etatAffiche());
        $this->assertSame('Terminée', $terminee->etatAffiche());
        $this->assertSame('En ligne', $enCours->etatAffiche());

        // Le temps passe : la planifiée démarre, l'autre finit.
        $this->travel(3)->days();
        $this->assertSame([$planifiee->id], $this->annonces->enLigne(Pg::factory()->create())->pluck('id')->all());
    }

    public function test_les_importantes_passent_devant_puis_les_plus_recentes(): void
    {
        $vieille = Annonce::factory()->publiee()->create(['publiee_le' => now()->subDays(3)]);
        $recente = Annonce::factory()->publiee()->create(['publiee_le' => now()->subHour()]);
        $importante = Annonce::factory()->publiee()->importante()->create(['publiee_le' => now()->subDays(5)]);

        $this->assertSame([$importante->id, $recente->id, $vieille->id], $this->annonces->enLigne(Pg::factory()->create())->pluck('id')->all());
    }

    public function test_on_ne_supprime_pas_une_annonce_en_ligne(): void
    {
        $annonce = Annonce::factory()->publiee()->create();

        try {
            $this->annonces->supprimer($annonce, $this->bureau);
            $this->fail('Une annonce en ligne a été supprimée.');
        } catch (AnnonceRefusee) {
            $this->assertNotNull($annonce->fresh());
        }

        $this->annonces->retirer($annonce, $this->bureau);
        $this->annonces->supprimer($annonce->fresh(), $this->bureau);
        $this->assertNull(Annonce::find($annonce->id));
        $this->assertTrue(Historique::where('action', 'annonce.supprimee')->exists());
    }

    // --- Importantes : « j'ai lu » -----------------------------------------------------------------

    public function test_une_annonce_importante_est_a_lire_une_fois_par_pg(): void
    {
        $annonce = Annonce::factory()->publiee()->importante()->create();
        Annonce::factory()->publiee()->create(); // normale : jamais « à lire »
        $pg = Pg::factory()->create();
        $autre = Pg::factory()->create();

        $this->assertTrue($this->annonces->aDesAnnoncesALire($pg));
        $this->assertSame([$annonce->id], $this->annonces->aLire($pg)->pluck('id')->all());

        $this->annonces->marquerLue($annonce, $pg);
        $this->annonces->marquerLue($annonce, $pg); // un second clic ne casse rien

        $this->assertFalse($this->annonces->aDesAnnoncesALire($pg));
        $this->assertTrue($this->annonces->aDesAnnoncesALire($autre), 'Les autres PG la lisent encore.');
        $this->assertSame(1, DB::table('lectures_annonce')->where('annonce_id', $annonce->id)->count());
    }

    public function test_une_importante_planifiee_ou_retiree_n_est_pas_a_lire(): void
    {
        Annonce::factory()->planifiee()->importante()->create();
        Annonce::factory()->retiree()->importante()->create();
        Annonce::factory()->importante()->create();

        $this->assertFalse($this->annonces->aDesAnnoncesALire(Pg::factory()->create()));
    }

    public function test_reafficher_efface_les_lectures_d_une_importante_seulement(): void
    {
        $importante = Annonce::factory()->publiee()->importante()->create();
        $normale = Annonce::factory()->publiee()->create();
        $pg = Pg::factory()->create();
        $this->annonces->marquerLue($importante, $pg);

        $this->annonces->reafficher($importante, $this->bureau);
        $this->assertTrue($this->annonces->aDesAnnoncesALire($pg));

        $this->expectException(AnnonceRefusee::class);
        $this->annonces->reafficher($normale, $this->bureau);
    }

    public function test_les_chiffres_de_lecture_comptent_les_comptes_actifs(): void
    {
        $annonce = Annonce::factory()->publiee()->importante()->create();
        $lecteur = Pg::factory()->create();
        Pg::factory()->create();
        $this->annonces->marquerLue($annonce, $lecteur);

        $chiffres = $this->annonces->lectures($annonce);

        $this->assertSame(1, $chiffres['lues']);
        $this->assertSame(Pg::query()->where('etat', 'actif')->count(), $chiffres['concernes']);
    }

    // --- Texte sûr --------------------------------------------------------------------------------------

    public function test_le_texte_est_du_markdown_sans_html_ni_lien_dangereux(): void
    {
        $annonce = Annonce::factory()->make(['texte' => "**gras**\n\n<script>alert(1)</script>\n\n[piège](javascript:alert(1)) [bon](https://example.test)\n\n<img src=x onerror=alert(1)>"]);

        $html = (string) $annonce->texteHtml();

        $this->assertStringContainsString('<strong>gras</strong>', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onerror', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('href="https://example.test"', $html);
    }

    // --- RGPD --------------------------------------------------------------------------------------------

    public function test_ce_que_le_pg_a_lu_est_dans_son_export_puis_efface_a_l_anonymisation(): void
    {
        $annonce = Annonce::factory()->publiee()->importante()->create(['titre' => 'Fermeture du bar']);
        $pg = Pg::factory()->create(['etat' => 'desactive']);
        $this->annonces->marquerLue($annonce, $pg);

        $export = app(ExportDonnees::class)->pour($pg);
        $this->assertSame('Fermeture du bar', $export['annonces']['lues'][0]['annonce']);

        app(DonneesPersonnelles::class)->anonymiser($pg, $this->bureau->id);

        $this->assertSame(0, DB::table('lectures_annonce')->where('pg_id', $pg->id)->count());
        $this->assertNotNull(Annonce::find($annonce->id), 'L’annonce reste : c’est un texte public.');
    }

    public function test_la_purge_efface_qui_a_lu_apres_la_conservation_mais_pas_avant(): void
    {
        $pg = Pg::factory()->create();
        $ancienne = Annonce::factory()->importante()->create(['statut' => StatutAnnonce::Publiee, 'publiee_le' => now()->subMonths(20), 'debut_le' => now()->subMonths(20), 'fin_le' => now()->subMonths(14)]);
        $recente = Annonce::factory()->importante()->create(['statut' => StatutAnnonce::Publiee, 'publiee_le' => now()->subMonths(3), 'debut_le' => now()->subMonths(3), 'fin_le' => now()->subMonth()]);
        $enLigne = Annonce::factory()->publiee()->importante()->create(['publiee_le' => now()->subMonths(30)]);
        foreach ([$ancienne, $recente, $enLigne] as $a) {
            $this->annonces->marquerLue($a, $pg);
        }

        $resultat = app(PurgeDonnees::class)->purger();

        $this->assertSame(1, $resultat['annonces']);
        $this->assertSame([$recente->id, $enLigne->id], DB::table('lectures_annonce')->orderBy('annonce_id')->pluck('annonce_id')->map(fn ($i) => (int) $i)->all());
    }

    public function test_les_retours_a_la_ligne_du_texte_se_voient(): void
    {
        $html = (string) Annonce::enHtml("Samedi 20 h\nAmphi A\n\n- tenue\n- **badge**");

        $this->assertStringContainsString("<p>Samedi 20 h<br>\nAmphi A</p>", $html);
        $this->assertStringContainsString('<li><strong>badge</strong></li>', $html);
    }
}
