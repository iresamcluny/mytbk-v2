<?php

namespace Tests\Feature\Sondages;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Groupe;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Ciblage\TypeCible;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Sondages\BulletinSondage;
use App\Domaines\Sondages\ExportSondage;
use App\Domaines\Sondages\ParticipationSondage;
use App\Domaines\Sondages\Sondage;
use App\Domaines\Sondages\SondageRefuse;
use App\Domaines\Sondages\Sondages;
use App\Domaines\Sondages\StatutSondage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Les sondages (§ 5 quater) : créer et proposer, valider ou refuser, voter,
 * anonymat réel, vote obligatoire (blocage, dispenses, vote tardif), RGPD.
 */
class SondagesTest extends TestCase
{
    use RefreshDatabase;

    private Sondages $sondages;

    private Pg $createur;

    private Pg $publieur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sondages = app(Sondages::class);
        $this->createur = Pg::factory()->create();
        $this->donnerRole($this->createur, [Permission::CreerSondage]);
        $this->publieur = Pg::factory()->create();
        $this->donnerRole($this->publieur, [Permission::PublierSondage]);
    }

    /** Un PG arrivé il y a longtemps : les sondages récents le concernent. */
    private function pg(array $champs = []): Pg
    {
        return Pg::factory()->create($champs + ['created_at' => now()->subMonths(3)]);
    }

    private function donnees(array $surcharge = []): array
    {
        return $surcharge + [
            'titre' => 'Quel jour pour le gala ?',
            'choix' => ['Vendredi', 'Samedi'],
            'cloture_le' => now()->addDays(5),
        ];
    }

    private function ids(Sondage $s): array
    {
        return $s->choix()->pluck('id')->all();
    }

    /** Un sondage publié, ouvert ou clos, créé directement. */
    private function publie(array $champs = [], bool $clos = false): Sondage
    {
        $fabrique = Sondage::factory()->state(['createur_pg_id' => $this->createur->id] + $champs);

        return ($clos ? $fabrique->clos() : $fabrique->publie())->create();
    }

    // --- Droits et rédaction -------------------------------------------------

    public function test_sans_le_droit_on_ne_cree_pas_de_sondage(): void
    {
        $this->expectException(SondageRefuse::class);

        $this->sondages->enregistrer($this->pg(), null, $this->donnees());
    }

    public function test_un_admin_iresam_cree_et_publie(): void
    {
        $admin = $this->adminIresam();

        $this->assertTrue($this->sondages->peutCreer($admin));
        $this->assertTrue($this->sondages->peutPublier($admin));
    }

    public function test_cycle_complet_brouillon_proposition_publication(): void
    {
        $s = $this->sondages->enregistrer($this->createur, null, $this->donnees());
        $this->assertSame(StatutSondage::Brouillon, $s->statut);
        $this->assertSame(['Vendredi', 'Samedi'], $s->choix()->pluck('libelle')->all());

        $this->sondages->proposer($s, $this->createur);
        $this->assertSame(StatutSondage::Propose, $s->fresh()->statut);

        $this->sondages->publier($s->fresh(), $this->publieur);
        $s = $s->fresh();
        $this->assertSame(StatutSondage::Publie, $s->statut);
        $this->assertSame($this->publieur->id, $s->decide_par_pg_id);
        $this->assertNotNull($s->publie_le);
        $this->assertTrue(Historique::where('action', 'sondage.publie')->where('sujet_id', $s->id)->exists());
    }

    public function test_un_sondage_incomplet_ne_se_propose_pas(): void
    {
        $unSeulChoix = $this->sondages->enregistrer($this->createur, null, $this->donnees(['choix' => ['Seul']]));
        try {
            $this->sondages->proposer($unSeulChoix, $this->createur);
            $this->fail('Un sondage à un seul choix ne doit pas partir.');
        } catch (SondageRefuse $e) {
            $this->assertStringContainsString('deux choix', $e->getMessage());
        }

        $passe = $this->sondages->enregistrer($this->createur, null, $this->donnees(['cloture_le' => now()->subDay()]));
        $this->expectException(SondageRefuse::class);
        $this->sondages->proposer($passe, $this->createur);
    }

    public function test_les_choix_en_double_ou_trop_nombreux_sont_refuses(): void
    {
        try {
            $this->sondages->enregistrer($this->createur, null, $this->donnees(['choix' => ['Oui', 'oui']]));
            $this->fail('Un doublon doit être refusé.');
        } catch (SondageRefuse) {
            // attendu
        }

        $this->expectException(SondageRefuse::class);
        $this->sondages->enregistrer($this->createur, null, $this->donnees(['choix' => range(1, 11)]));
    }

    public function test_il_faut_une_cible_si_ce_n_est_pas_tout_le_monde(): void
    {
        $s = $this->sondages->enregistrer($this->createur, null, $this->donnees(['tous_les_pg' => false]));

        $this->expectException(SondageRefuse::class);
        $this->sondages->proposer($s, $this->createur);
    }

    public function test_une_cible_inconnue_est_refusee(): void
    {
        $this->expectException(SondageRefuse::class);

        $this->sondages->enregistrer($this->createur, null, $this->donnees(['tous_les_pg' => false, 'cibles' => [['type' => 'groupe', 'valeur' => 99999]]]));
    }

    public function test_un_vote_anonyme_n_est_jamais_modifiable(): void
    {
        $s = $this->sondages->enregistrer($this->createur, null, $this->donnees(['anonyme' => true, 'vote_modifiable' => true]));

        $this->assertFalse($s->vote_modifiable);
    }

    public function test_refus_motive_puis_correction_et_nouvelle_proposition(): void
    {
        $s = $this->sondages->enregistrer($this->createur, null, $this->donnees());
        $this->sondages->proposer($s, $this->createur);

        try {
            $this->sondages->refuser($s->fresh(), $this->publieur, 'x');
            $this->fail('Une raison trop courte doit être refusée.');
        } catch (SondageRefuse) {
            // attendu
        }

        $this->sondages->refuser($s->fresh(), $this->publieur, 'Reformule la question.');
        $s = $s->fresh();
        $this->assertSame(StatutSondage::Refuse, $s->statut);
        $this->assertSame('Reformule la question.', $s->motif_decision);

        $this->sondages->enregistrer($this->createur, $s, $this->donnees(['titre' => 'Quel soir pour le gala ?']));
        $this->sondages->proposer($s->fresh(), $this->createur);
        $this->assertSame(StatutSondage::Propose, $s->fresh()->statut);
        $this->assertNull($s->fresh()->motif_decision);
    }

    public function test_le_createur_reprend_sa_proposition_et_supprime_son_brouillon(): void
    {
        $s = $this->sondages->enregistrer($this->createur, null, $this->donnees());
        $this->sondages->proposer($s, $this->createur);
        $this->sondages->retirerLaProposition($s->fresh(), $this->createur);
        $this->assertSame(StatutSondage::Brouillon, $s->fresh()->statut);

        $this->sondages->supprimer($s->fresh(), $this->createur);
        $this->assertNull(Sondage::find($s->id));
    }

    public function test_un_autre_createur_ne_corrige_pas_ce_sondage(): void
    {
        $s = $this->sondages->enregistrer($this->createur, null, $this->donnees());
        $autre = $this->pg();
        $this->donnerRole($autre, [Permission::CreerSondage]);

        $this->expectException(SondageRefuse::class);
        $this->sondages->enregistrer($autre, $s, $this->donnees());
    }

    public function test_seul_celui_qui_publie_publie_et_l_obligation_doit_etre_acceptee(): void
    {
        $s = $this->sondages->enregistrer($this->createur, null, $this->donnees(['obligatoire' => true]));
        $this->sondages->proposer($s, $this->createur);

        try {
            $this->sondages->publier($s->fresh(), $this->createur);
            $this->fail('Le créateur sans droit de publier ne publie pas.');
        } catch (SondageRefuse) {
            // attendu
        }

        try {
            $this->sondages->publier($s->fresh(), $this->publieur);
            $this->fail('Un sondage obligatoire exige l’accord explicite.');
        } catch (SondageRefuse $e) {
            $this->assertStringContainsString('obligatoire', $e->getMessage());
        }

        $this->sondages->publier($s->fresh(), $this->publieur, true);
        $this->assertSame($this->publieur->id, $s->fresh()->obligation_acceptee_par_pg_id);
    }

    public function test_le_contenu_ne_change_plus_une_fois_publie(): void
    {
        $s = $this->publie();

        $this->expectException(SondageRefuse::class);
        $this->sondages->enregistrer($this->createur, $s, $this->donnees());
    }

    // --- Qui est visé -----------------------------------------------------------

    public function test_les_cibles_promo_groupe_et_role_visent_les_bons_pg(): void
    {
        $dePromo = $this->pg(['promo' => '225']);
        $deGroupe = $this->pg(['promo' => '223']);
        $deRole = $this->pg(['promo' => '223']);
        $personne = $this->pg(['promo' => '223']);
        $groupe = Groupe::factory()->create();
        $groupe->membres()->attach($deGroupe->id);
        $role = $this->donnerRole($deRole, [Permission::VoirTuysse]);

        $s = $this->sondages->enregistrer($this->createur, null, $this->donnees([
            'tous_les_pg' => false,
            'cibles' => [['type' => 'promo', 'valeur' => '225'], ['type' => 'groupe', 'valeur' => $groupe->id], ['type' => 'role', 'valeur' => $role->id]],
        ]));

        foreach ([$dePromo, $deGroupe, $deRole] as $vise) {
            $this->assertTrue($this->sondages->estVise($s, $vise), 'visé');
        }
        $this->assertFalse($this->sondages->estVise($s, $personne));

        // La requête et le test PG par PG doivent toujours être d'accord.
        $ids = $this->sondages->pgVises($s)->pluck('id')->all();
        foreach (Pg::all() as $pg) {
            $this->assertSame($this->sondages->estVise($s, $pg), in_array($pg->id, $ids, true), "PG {$pg->id}");
        }
        $this->assertNotContains($personne->id, $ids);
    }

    public function test_les_comptes_desactives_temporaires_ou_anonymises_ne_sont_jamais_vises(): void
    {
        $s = $this->publie();
        $actif = $this->pg();
        $desactive = $this->pg(['etat' => EtatCompte::Desactive]);
        $temporaire = $this->pg(['expire_le' => now()->addMonth()]);
        $zk = $this->pg(['zk_asso' => true]);

        $this->assertTrue($this->sondages->estVise($s, $actif));
        $this->assertTrue($this->sondages->estVise($s, $zk), 'un compte ZK peut voter');
        $this->assertFalse($this->sondages->estVise($s, $desactive));
        $this->assertFalse($this->sondages->estVise($s, $temporaire));

        $ids = $this->sondages->pgVises($s)->pluck('id')->all();
        $this->assertContains($actif->id, $ids);
        $this->assertNotContains($desactive->id, $ids);
        $this->assertNotContains($temporaire->id, $ids);
    }

    // --- Voter --------------------------------------------------------------------

    public function test_un_pg_non_vise_ne_vote_pas_et_un_brouillon_ne_se_vote_pas(): void
    {
        $s = $this->publie(['tous_les_pg' => false]);
        $pg = $this->pg();

        try {
            $this->sondages->voter($s, $pg, [$this->ids($s)[0]]);
            $this->fail('Non visé.');
        } catch (SondageRefuse) {
            // attendu
        }

        $brouillon = Sondage::factory()->create(['createur_pg_id' => $this->createur->id]);
        $this->expectException(SondageRefuse::class);
        $this->sondages->voter($brouillon, $pg, [$this->ids($brouillon)[0]]);
    }

    public function test_reponse_unique_ou_multiple(): void
    {
        $unique = $this->publie();
        $pg = $this->pg();

        try {
            $this->sondages->voter($unique, $pg, $this->ids($unique));
            $this->fail('Une seule réponse est possible.');
        } catch (SondageRefuse) {
            // attendu
        }
        try {
            $this->sondages->voter($unique, $pg, []);
            $this->fail('Une réponse est obligatoire.');
        } catch (SondageRefuse) {
            // attendu
        }
        try {
            $this->sondages->voter($unique, $pg, [999999]);
            $this->fail('Réponse inconnue.');
        } catch (SondageRefuse) {
            // attendu
        }

        $multiple = $this->publie(['choix_multiple' => true]);
        $this->sondages->voter($multiple, $pg, $this->ids($multiple));
        $this->assertSame(2, BulletinSondage::where('sondage_id', $multiple->id)->count());
    }

    public function test_un_vote_public_se_change_jusqu_a_la_cloture(): void
    {
        $s = $this->publie(['vote_modifiable' => true]);
        $pg = $this->pg();
        [$a, $b] = $this->ids($s);

        $this->sondages->voter($s, $pg, [$a]);
        $this->sondages->voter($s, $pg, [$b]);

        $this->assertSame([$b], $this->sondages->sesChoix($s, $pg));
        $this->assertSame(1, ParticipationSondage::where('sondage_id', $s->id)->count());
        $this->assertSame(1, BulletinSondage::where('sondage_id', $s->id)->count());
    }

    public function test_un_vote_non_modifiable_reste(): void
    {
        $s = $this->publie();
        $pg = $this->pg();
        $this->sondages->voter($s, $pg, [$this->ids($s)[0]]);

        $this->expectException(SondageRefuse::class);
        $this->sondages->voter($s, $pg, [$this->ids($s)[1]]);
    }

    public function test_anonymat_reel_aucun_lien_entre_le_pg_et_son_bulletin(): void
    {
        $s = $this->publie(['anonyme' => true]);
        $pg = $this->pg();
        $this->sondages->voter($s, $pg, [$this->ids($s)[0]]);

        // « X a voté » est connu, pour l'obligation…
        $this->assertTrue($this->sondages->aVote($s, $pg));
        // … mais le bulletin ne désigne personne, et rien ne permet de rapprocher les deux.
        $bulletin = BulletinSondage::where('sondage_id', $s->id)->sole();
        $this->assertNull($bulletin->pg_id);
        $this->assertSame([], $this->sondages->sesChoix($s, $pg));
        $this->assertSame([], $this->sondages->votesNominatifs($s));
        $this->assertSame(32, strlen($bulletin->id));
        $this->assertFalse(Schema::hasColumn('sondage_bulletins', 'created_at'), 'pas de date sur un bulletin');
        $this->assertFalse(Schema::hasColumn('sondage_participations', 'created_at'), 'pas de date sur une participation');
        $this->assertFalse(Schema::hasColumn('sondage_participations', 'id'), 'pas de numéro d’ordre sur une participation');
        // Voter ne laisse aucune trace dans l'historique.
        $this->assertSame(0, Historique::where('action', 'like', 'sondage.vote%')->count());
    }

    public function test_un_vote_anonyme_ne_se_change_pas(): void
    {
        $s = $this->publie(['anonyme' => true]);
        $pg = $this->pg();
        $this->sondages->voter($s, $pg, [$this->ids($s)[0]]);

        $this->expectException(SondageRefuse::class);
        $this->sondages->voter($s, $pg, [$this->ids($s)[1]]);
    }

    // --- Résultats ----------------------------------------------------------------

    public function test_les_resultats_comptent_les_bulletins_dans_les_temps(): void
    {
        $s = $this->publie();
        [$a, $b] = $this->ids($s);
        foreach ([$a, $a, $b] as $choix) {
            $this->sondages->voter($s, $this->pg(), [$choix]);
        }

        $r = $this->sondages->resultats($s);
        $this->assertSame(3, $r['votants']);
        $this->assertSame([2, 1], array_column($r['choix'], 'votes'));
        $this->assertSame([67, 33], array_column($r['choix'], 'pourcentage'));
    }

    public function test_visibilite_des_resultats(): void
    {
        $vise = $this->pg();
        $autre = $this->pg();

        // Pas en direct : caché jusqu'à la clôture, même après son vote.
        $cache = $this->publie();
        $this->sondages->voter($cache, $vise, [$this->ids($cache)[0]]);
        $this->assertFalse($this->sondages->peutVoirResultats($cache, $vise));
        $this->assertFalse($this->sondages->peutVoirResultats($cache, $this->createur), 'le créateur voit la participation, pas les résultats');

        // En direct : seulement après son vote.
        $direct = $this->publie(['resultats_en_direct' => true]);
        $this->assertFalse($this->sondages->peutVoirResultats($direct, $vise));
        $this->sondages->voter($direct, $vise, [$this->ids($direct)[0]]);
        $this->assertTrue($this->sondages->peutVoirResultats($direct, $vise));
        $this->assertTrue($this->sondages->peutVoirResultats($direct, $this->publieur));

        // Clos : tous les visés et ceux qui gèrent.
        $clos = $this->publie([], true);
        $this->assertTrue($this->sondages->peutVoirResultats($clos, $autre));
        $this->assertTrue($this->sondages->peutVoirResultats($clos, $this->publieur));

        // Annulé : seulement ceux qui gèrent.
        $this->sondages->annuler($direct->fresh(), $this->publieur, 'Doublon.');
        $this->assertFalse($this->sondages->peutVoirResultats($direct->fresh(), $vise));
        $this->assertTrue($this->sondages->peutVoirResultats($direct->fresh(), $this->publieur));
    }

    public function test_un_vote_public_montre_qui_a_vote_quoi(): void
    {
        $s = $this->publie();
        $pg = $this->pg(['buque' => 'Pinpin', 'fams' => '12', 'promo' => '225', 'tbk' => 'Cl']);
        $this->sondages->voter($s, $pg, [$this->ids($s)[0]]);

        $noms = $this->sondages->votesNominatifs($s);

        $this->assertSame([$pg->nomAffiche()], $noms[$this->ids($s)[0]]);
    }

    public function test_les_votes_nominatifs_lisent_tous_les_votants_en_une_fois(): void
    {
        $s = $this->publie();
        foreach (['Castor', 'Fennec', 'Pinpin'] as $buque) {
            $this->sondages->voter($s, $this->pg(['buque' => $buque]), [$this->ids($s)[0]]);
        }

        DB::enableQueryLog();
        $noms = $this->sondages->votesNominatifs($s);
        $pourLEcran = $this->lecturesDePg();
        DB::flushQueryLog();
        $detail = app(ExportSondage::class)->detail($s);

        $this->assertCount(3, $noms[$this->ids($s)[0]]);
        $this->assertSame(1, $pourLEcran);
        $this->assertSame(1, $this->lecturesDePg());
        // Le détail reste rangé par buque.
        $this->assertMatchesRegularExpression('/Castor.*Fennec.*Pinpin/s', $detail);
    }

    private function lecturesDePg(): int
    {
        return count(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $q) => str_contains($q, 'from `pg`')));
    }

    public function test_a_voter_ne_garde_que_les_sondages_ouverts_vises_et_sans_vote(): void
    {
        $pg = $this->pg(['promo' => '225']);
        $tard = $this->publie(['cloture_le' => now()->addDays(6)]);
        $tot = $this->publie(['cloture_le' => now()->addDays(2)]);
        $dejaVote = $this->publie();
        $this->sondages->voter($dejaVote, $pg, [$this->ids($dejaVote)[0]]);
        $this->publie([], true);
        Sondage::factory()->create();
        $pourDAutres = $this->publie(['tous_les_pg' => false]);
        $pourDAutres->cibles()->create(['type' => TypeCible::Promo, 'valeur' => '223']);

        $this->assertSame([$tot->id, $tard->id], $this->sondages->aVoter($pg)->pluck('id')->all(), 'le premier à clore d’abord');
        $this->assertCount(0, $this->sondages->aVoter($this->pg(['etat' => EtatCompte::Desactive])));
    }

    public function test_les_sondages_clos_n_ajoutent_aucune_requete_au_menu(): void
    {
        $pg = $this->pg(['promo' => '225']);
        $this->publie();
        $this->sondages->aVoter($pg);   // les réglages sont maintenant en mémoire

        $compter = function () use ($pg): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->assertCount(1, $this->sondages->aVoter($pg));
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $avant = $compter();

        $groupe = Groupe::factory()->create();
        for ($i = 0; $i < 10; $i++) {
            $this->publie(['tous_les_pg' => false], true)->cibles()->create(['type' => TypeCible::Groupe, 'valeur' => (string) $groupe->id]);
        }

        $this->assertSame($avant, $compter());
    }

    public function test_export_csv_des_resultats_et_du_detail(): void
    {
        $s = $this->publie(['titre' => 'Soirée ?']);
        $pg = $this->pg(['buque' => 'Pinpin']);
        $this->sondages->voter($s, $pg, [$this->ids($s)[0]]);
        $export = app(ExportSondage::class);

        $resultats = $export->resultats($s);
        $this->assertStringContainsString('"Choix";"Votes"', $resultats);
        $this->assertStringContainsString('"Vendredi";"1";"100"', $resultats);
        $this->assertStringNotContainsString('Pinpin', $resultats, 'les résultats ne portent aucun nom');

        $detail = $export->detail($s);
        $this->assertStringContainsString('Pinpin', $detail);
        $this->assertStringContainsString('"Vendredi"', $detail);

        $anonyme = $this->publie(['anonyme' => true]);
        $this->expectException(SondageRefuse::class);
        $export->detail($anonyme);
    }

    // --- Clôture, annulation -----------------------------------------------------------

    public function test_cloture_anticipee_fige_les_resultats_et_rend_un_vote_tardif(): void
    {
        $s = $this->publie(['obligatoire' => true]);
        $pg = $this->pg();

        $this->sondages->cloturerPlusTot($s, $this->publieur, 'Assez de réponses.');
        $s = $s->fresh();
        $this->assertTrue($s->estClos());
        $this->assertNotNull($s->cloture_anticipee_le);

        $this->sondages->voter($s, $pg, [$this->ids($s)[0]]);
        $this->assertSame(0, $this->sondages->resultats($s)['votants']);
        $this->assertSame(1, $this->sondages->resultats($s)['hors_delai']);
    }

    public function test_annuler_demande_une_raison_et_retire_le_sondage(): void
    {
        $s = $this->publie();
        $pg = $this->pg();

        try {
            $this->sondages->annuler($s, $this->publieur, '');
            $this->fail('La raison est obligatoire.');
        } catch (SondageRefuse) {
            // attendu
        }

        $this->sondages->annuler($s, $this->publieur, 'Doublon avec un autre sondage.');

        $this->assertSame(StatutSondage::Annule, $s->fresh()->statut);
        $this->assertFalse($this->sondages->pourLePg($pg)->contains('id', $s->id));
        $this->expectException(SondageRefuse::class);
        $this->sondages->voter($s->fresh(), $pg, [$this->ids($s)[0]]);
    }

    // --- Vote obligatoire ---------------------------------------------------------------

    public function test_un_sondage_obligatoire_clos_bloque_celui_qui_n_a_pas_vote(): void
    {
        $s = $this->publie(['obligatoire' => true], true);
        $pg = $this->pg();

        $this->assertSame($s->id, $this->sondages->bloquantPour($pg)?->id);
        $this->assertStringContainsString($s->titre, $this->sondages->messageDeBlocage($s));

        // Il vote (après la clôture) : débloqué tout de suite, mais son vote ne compte pas.
        $this->sondages->voter($s, $pg, [$this->ids($s)[0]]);
        $this->assertNull($this->sondages->bloquantPour($pg));
        $this->assertSame(0, $this->sondages->resultats($s)['votants']);
        $this->assertSame(1, $this->sondages->resultats($s)['hors_delai']);
    }

    public function test_avant_la_cloture_rien_ne_bloque(): void
    {
        $this->publie(['obligatoire' => true]);

        $this->assertNull($this->sondages->bloquantPour($this->pg()));
    }

    public function test_un_sondage_non_obligatoire_ne_bloque_jamais_et_ne_se_vote_plus_apres_la_cloture(): void
    {
        $s = $this->publie([], true);
        $pg = $this->pg();

        $this->assertNull($this->sondages->bloquantPour($pg));
        $this->expectException(SondageRefuse::class);
        $this->sondages->voter($s, $pg, [$this->ids($s)[0]]);
    }

    public function test_seuls_les_pg_vises_sont_bloques(): void
    {
        $this->publie(['obligatoire' => true, 'tous_les_pg' => false], true);

        $this->assertNull($this->sondages->bloquantPour($this->pg()));
    }

    public function test_un_sondage_annule_ne_bloque_plus(): void
    {
        $s = $this->publie(['obligatoire' => true], true);
        $pg = $this->pg();
        $this->assertNotNull($this->sondages->bloquantPour($pg));

        $this->sondages->annuler($s, $this->publieur, 'Plus d’actualité.');

        $this->assertNull($this->sondages->bloquantPour($pg));
    }

    public function test_un_pg_arrive_apres_la_publication_n_est_pas_bloque(): void
    {
        $this->publie(['obligatoire' => true], true);

        $this->assertNull($this->sondages->bloquantPour(Pg::factory()->create(['created_at' => now()])));
    }

    public function test_les_comptes_desactives_ne_sont_pas_bloques(): void
    {
        $this->publie(['obligatoire' => true], true);

        $this->assertNull($this->sondages->bloquantPour($this->pg(['etat' => EtatCompte::Desactive])));
        $this->assertNull($this->sondages->bloquantPour($this->pg(['expire_le' => now()->addMonth()])));
    }

    public function test_dispenser_debloque_et_se_retire(): void
    {
        $s = $this->publie(['obligatoire' => true], true);
        $pg = $this->pg();

        $this->sondages->dispenser($s, $pg, $this->publieur, 'En stage');
        $this->assertNull($this->sondages->bloquantPour($pg));
        $this->assertSame(1, $this->sondages->participation($s)['dispenses']);
        $this->assertNotContains($pg->id, $this->sondages->nonVotants($s)->pluck('id')->all());
        // L'historique ne porte ni le nom ni le motif : il ne s'efface pas à l'anonymisation.
        $this->assertSame(['pg_id' => $pg->id], Historique::where('action', 'sondage.dispense')->sole()->details);

        $this->sondages->retirerLaDispense($s, $pg, $this->publieur);
        $this->assertSame($s->id, $this->sondages->bloquantPour($pg)?->id);
    }

    public function test_seul_celui_qui_publie_dispense_et_seulement_un_sondage_obligatoire(): void
    {
        $s = $this->publie(['obligatoire' => true], true);
        $pg = $this->pg();

        try {
            $this->sondages->dispenser($s, $pg, $this->createur);
            $this->fail('Le créateur sans droit de publier ne dispense pas.');
        } catch (SondageRefuse) {
            // attendu
        }

        $facultatif = $this->publie([], false);
        $this->expectException(SondageRefuse::class);
        $this->sondages->dispenser($facultatif, $pg, $this->publieur);
    }

    public function test_la_participation_et_les_non_votants(): void
    {
        $s = $this->publie(['obligatoire' => true]);
        $a = $this->pg();
        $this->pg();
        $this->sondages->voter($s, $a, [$this->ids($s)[0]]);

        $p = $this->sondages->participation($s);

        $this->assertSame(1, $p['votants']);
        $this->assertSame($this->sondages->pgVises($s)->count(), $p['vises']);
        $this->assertNotContains($a->id, $this->sondages->nonVotants($s)->pluck('id')->all());
    }

    // --- RGPD ----------------------------------------------------------------------------

    public function test_la_purge_efface_qui_a_vote_mais_garde_les_totaux_et_debloque(): void
    {
        $s = $this->publie(['obligatoire' => true, 'anonyme' => false], true);
        $s->update(['cloture_le' => now()->subMonths(30)]);
        $votant = $this->pg();
        $absent = $this->pg();
        $this->sondages->voter($s->fresh(), $votant, [$this->ids($s)[0]]);
        // Voté tardivement (clôture il y a 30 mois) : il compte comme tardif.
        $this->assertNotNull($this->sondages->bloquantPour($absent));

        $this->assertSame(1, $this->sondages->purgerLesAnciens());

        $s = $s->fresh();
        $this->assertNotNull($s->donnees_purgees_le);
        $this->assertSame(0, ParticipationSondage::count());
        $this->assertNull(BulletinSondage::first()->pg_id);
        $this->assertSame(1, $this->sondages->resultats($s)['hors_delai'], 'les totaux restent après la purge');
        $this->assertNull($this->sondages->bloquantPour($absent), 'un sondage purgé ne bloque plus');
        $this->assertSame(0, $this->sondages->purgerLesAnciens(), 'la purge ne repasse pas');
    }

    public function test_la_purge_laisse_les_sondages_recents(): void
    {
        $this->publie([], true);

        $this->assertSame(0, $this->sondages->purgerLesAnciens());
    }

    public function test_l_export_des_donnees_contient_les_sondages(): void
    {
        $public = $this->publie(['titre' => 'Public ?']);
        $anonyme = $this->publie(['titre' => 'Anonyme ?', 'anonyme' => true]);
        $pg = $this->pg();
        $this->sondages->voter($public, $pg, [$this->ids($public)[1]]);
        $this->sondages->voter($anonyme, $pg, [$this->ids($anonyme)[0]]);

        $export = $this->sondages->pourMesDonnees($pg);

        $this->assertCount(2, $export['participations']);
        $this->assertSame([['sondage' => 'Public ?', 'ton_choix' => 'Samedi', 'apres_la_cloture' => false]], $export['votes_publics']);
        $this->assertEqualsCanonicalizing(['Public ?', 'Anonyme ?'], array_column($export['participations'], 'sondage'));
    }

    public function test_l_anonymisation_oublie_les_votes_du_pg(): void
    {
        $public = $this->publie(['obligatoire' => true]);
        $pg = $this->pg();
        $this->sondages->voter($public, $pg, [$this->ids($public)[0]]);
        $this->sondages->dispenser($public, $pg, $this->publieur, 'Stage');

        $this->sondages->oublier($pg);

        $this->assertSame(0, ParticipationSondage::where('pg_id', $pg->id)->count());
        $this->assertSame(0, BulletinSondage::where('pg_id', $pg->id)->count());
        $this->assertSame(1, BulletinSondage::count(), 'le bulletin reste, sans nom : les totaux ne bougent pas');
        $this->assertSame(0, $public->dispenses()->count());
    }

    // --- Notifications (§ 7.5) ------------------------------------------------

    public function test_les_pg_vises_sont_prevenus_de_la_publication(): void
    {
        $vise = $this->pg();
        $sondage = Sondage::factory()->propose()->create(['createur_pg_id' => $this->createur->id]);

        $this->sondages->publier($sondage, $this->publieur);

        $this->assertSame('Nouveau sondage', $vise->fresh()->notifications()->first()->data['titre']);
    }

    public function test_rappel_24_h_avant_puis_blocage_annonce_une_seule_fois(): void
    {
        $votant = $this->pg();
        $retardataire = $this->pg();
        $sondage = $this->publie(['obligatoire' => true, 'cloture_le' => now()->addHours(10)]);
        $this->sondages->voter($sondage, $votant, [$this->ids($sondage)[0]]);

        $this->artisan('mytbk:rappeler-sondages')->assertSuccessful();
        $this->artisan('mytbk:rappeler-sondages')->assertSuccessful();

        $this->assertSame(['Sondage : plus que 24 h'], $retardataire->fresh()->notifications()->pluck('data')->pluck('titre')->all());
        $this->assertSame(0, $votant->fresh()->notifications()->count());

        Carbon::setTestNow(now()->addHours(11));
        $this->artisan('mytbk:rappeler-sondages')->assertSuccessful();
        $this->artisan('mytbk:rappeler-sondages')->assertSuccessful();
        Carbon::setTestNow();

        $this->assertSame(1, $retardataire->fresh()->notifications()->where('data->titre', 'Conso bloquée : vote manquant')->count());
        $this->assertSame(0, $votant->fresh()->notifications()->count());
    }

    public function test_un_pg_qui_a_coupe_les_sondages_ne_recoit_rien(): void
    {
        $vise = $this->pg(['notifications_coupees' => ['sondage']]);
        $sondage = Sondage::factory()->propose()->create(['createur_pg_id' => $this->createur->id]);

        $this->sondages->publier($sondage, $this->publieur);

        $this->assertSame(0, $vise->fresh()->notifications()->count());
    }

    public function test_la_notification_d_un_sondage_annule_reste_ouvrable(): void
    {
        $vise = $this->pg();
        $sondage = $this->publie(['tous_les_pg' => true]);
        $this->sondages->annuler($sondage, $this->publieur, 'Doublon');

        $this->actingAs($vise)->get(route('sondages.voir', $sondage))
            ->assertOk()
            ->assertSee('data-test="annule"', false)
            ->assertDontSee('data-test="voter"', false);
    }

    public function test_un_brouillon_annule_jamais_publie_reste_ferme(): void
    {
        $sondage = $this->publie(['tous_les_pg' => true]);
        $sondage->update(['statut' => StatutSondage::Annule, 'publie_le' => null]);

        $this->assertFalse($this->sondages->peutVoir($sondage->fresh(), $this->pg()));
    }

    public function test_le_blocage_commence_30_minutes_avant_la_cloture_selon_le_reglage(): void
    {
        $sondage = $this->publie(['obligatoire' => true, 'cloture_le' => now()->addHours(2)]);
        $pg = $this->pg();

        Carbon::setTestNow(now()->addMinutes(89));
        $this->assertNull($this->sondages->bloquantPour($pg));
        Carbon::setTestNow(now()->addMinutes(2));
        $this->assertSame($sondage->id, $this->sondages->bloquantPour($pg)?->id);
        $this->assertArrayHasKey($pg->id, $this->sondages->pgBloques(collect([$pg])));

        // Il vote pendant cette demi-heure : débloqué, et son vote compte.
        $this->sondages->voter($sondage, $pg, [$this->ids($sondage)[0]]);
        $this->assertNull($this->sondages->bloquantPour($pg));
        $this->assertSame(1, $this->sondages->participation($sondage)['votants']);

        Reglages::definir('sondages.blocage_avant_cloture_minutes', 0, null);
        $this->assertNull($this->sondages->bloquantPour($this->pg()));
        Carbon::setTestNow();
    }

    public function test_les_totaux_restent_justes_quand_des_votants_partent(): void
    {
        $s = $this->publie();
        [$anonymise, $archive, $reste] = [$this->pg(), $this->pg(), $this->pg()];
        foreach ([$anonymise, $archive, $reste] as $pg) {
            $this->sondages->voter($s, $pg, [$this->ids($s)[0]]);
        }
        $vises = $this->sondages->resultats($s)['vises'];

        $this->sondages->oublier($anonymise);
        $anonymise->forceFill(['etat' => EtatCompte::Archive, 'anonymise_le' => now()])->save();
        $archive->update(['etat' => EtatCompte::Archive]);

        $resultats = $this->sondages->resultats($s->fresh());
        $this->assertSame(3, $resultats['votants']);
        $this->assertSame(3, $resultats['choix'][0]['votes']);
        $this->assertSame(100, $resultats['choix'][0]['pourcentage']);
        $this->assertSame($vises, $resultats['vises']);
        $this->assertSame(3, $this->sondages->participation($s->fresh())['votants']);
    }

    public function test_un_pg_arrive_apres_la_publication_ne_lit_pas_que_sa_conso_est_bloquee(): void
    {
        $this->publie(['obligatoire' => true, 'cloture_le' => now()->subMinute()])->update(['publie_le' => now()->subDays(5)]);
        $ancien = $this->pg();
        $nouveau = $this->pg(['created_at' => now()->subDay()]);

        $this->artisan('mytbk:rappeler-sondages')->assertSuccessful();

        $this->assertSame(1, $ancien->notifications()->count());
        $this->assertNull($this->sondages->bloquantPour($nouveau));
        $this->assertSame(0, $nouveau->notifications()->count());
    }

    public function test_le_rappel_ne_menace_pas_de_blocage_un_pg_arrive_apres_la_publication(): void
    {
        $this->publie(['obligatoire' => true, 'cloture_le' => now()->addHours(10)])->update(['publie_le' => now()->subDays(5)]);
        $ancien = $this->pg(['created_at' => now()->subYear()]);
        $nouveau = $this->pg(['created_at' => now()->subDay()]);

        $this->artisan('mytbk:rappeler-sondages')->assertSuccessful();

        $texte = fn (Pg $pg) => $pg->notifications()->sole()->data['texte'];
        $this->assertStringContainsString('ta conso sera bloquée', $texte($ancien));
        $this->assertStringContainsString('tu n’as pas encore voté', $texte($nouveau));
        $this->assertStringNotContainsString('bloquée', $texte($nouveau));
    }

    public function test_voter_efface_les_rappels_de_ce_sondage_seulement(): void
    {
        $pg = $this->pg();
        $sondage = $this->publie(['obligatoire' => true, 'cloture_le' => now()->addHours(10)]);
        $autre = $this->publie(['cloture_le' => now()->addHours(10)]);
        $this->artisan('mytbk:rappeler-sondages')->assertSuccessful();
        $this->assertSame(2, $pg->notifications()->count());

        $this->sondages->voter($sondage, $pg, [$this->ids($sondage)[0]]);

        $this->assertSame([route('sondages.voir', $autre)], $pg->notifications()->pluck('data')->pluck('lien')->all());
    }

    public function test_une_cloture_trop_lointaine_est_refusee_avec_un_message(): void
    {
        $this->expectExceptionMessage('trop lointaine');
        Sondage::dateDepuisUnChamp('2099-01-01T10:00');
    }
}
