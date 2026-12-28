<?php

namespace Tests\Feature\Harpags;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Harpags\BuquagesDeService;
use App\Domaines\Harpags\ListeBuquage;
use App\Domaines\Harpags\ListesDeBuquage;
use App\Domaines\Harpags\LotBuquage;
use App\Domaines\Harpags\StatutListe;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Livewire\Harpags\ListesAValider;
use App\Livewire\Harpags\SoumettreUneListe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Les listes de buquage soumises par les bars et validées par les harpag's (§ 4.1).
 */
class ListesDeBuquageTest extends TestCase
{
    use RefreshDatabase;

    private Journal $journal;

    private ListesDeBuquage $listes;

    private Pians $bb;

    private Pg $serveur;

    private Pg $harpags;

    protected function setUp(): void
    {
        parent::setUp();
        $this->journal = app(Journal::class);
        $this->listes = app(ListesDeBuquage::class);

        $this->bb = Pians::factory()->create(['nom' => 'bb']);
        $this->serveur = Pg::factory()->create();
        $this->donnerRole($this->serveur, [Permission::SoumettreListeBuquage], $this->bb);

        $this->harpags = Pg::factory()->create();
        $this->serie($this->harpags, Entite::Asso);
    }

    private function serie(Pg $pg, Entite $entite)
    {
        $role = $this->donnerRole($pg, [Permission::ValiderListesHarpags]);
        $role->update(['entite' => $entite]);

        return $role;
    }

    private function pg(int $solde, array $attributs = [], Entite $entite = Entite::Asso): Pg
    {
        $pg = Pg::factory()->create($attributs);
        $this->journal->ouvrirCompte($entite, $pg->id);
        if ($solde > 0) {
            $this->journal->enregistrer(new NouvelleEcriture($entite, $pg->id, TypeMouvement::ApproEspeces, $solde, Canal::Tresorerie));
        }

        return $pg;
    }

    private function soumettre(array $quantites, int $unitaire = 1500, string $description = 'Cotisation gala'): ListeBuquage
    {
        return $this->listes->soumettre($this->serveur, $this->bb, $description, $unitaire, $quantites);
    }

    public function test_un_bar_soumet_une_liste_en_attente(): void
    {
        $a = $this->pg(5000);
        $b = $this->pg(5000);

        $liste = $this->soumettre([$a->id => 1, $b->id => 2, Pg::factory()->create()->id => 0]);

        $this->assertSame(StatutListe::EnAttente, $liste->statut);
        $this->assertSame(Entite::Asso, $liste->entite);
        $this->assertSame(2, $liste->lignes()->count());
        $this->assertSame(4500, $liste->total());
        $this->assertSame('harpags.liste_soumise', Historique::latest('id')->first()->action);
    }

    public function test_sans_le_droit_ou_pour_un_autre_bar_c_est_refuse(): void
    {
        $a = $this->pg(5000);
        $autreBar = Pians::factory()->create();

        $this->expectException(OperationRefusee::class);
        $this->listes->soumettre($this->serveur, $autreBar, 'x', 100, [$a->id => 1]);
    }

    public function test_les_controles_de_la_soumission(): void
    {
        $a = $this->pg(5000);

        foreach ([
            ['', 100, [$a->id => 1]],
            ['x', 0, [$a->id => 1]],
            ['x', 20001, [$a->id => 1]],
            ['x', 100, []],
            ['x', 100, [$a->id => 100]],
            ['x', 100, [999999 => 1]],
            [str_repeat('a', 101), 100, [$a->id => 1]],
        ] as [$description, $unitaire, $quantites]) {
            try {
                $this->listes->soumettre($this->serveur, $this->bb, $description, $unitaire, $quantites);
                $this->fail('Cette liste aurait dû être refusée.');
            } catch (OperationRefusee) {
                $this->assertSame(0, ListeBuquage::count());
            }
        }
    }

    public function test_l_apercu_lit_les_comptes_en_une_fois_et_garde_ses_messages(): void
    {
        $riche = $this->pg(5000);
        $absent = $this->pg(5000);
        $this->journal->changerModeAbsence(Entite::Asso, $absent->id, true);
        $juste = $this->pg(1000);
        $sansCompte = Pg::factory()->create();
        $liste = $this->soumettre([$riche->id => 1, $absent->id => 1, $juste->id => 1, $sansCompte->id => 1]);

        $lectures = 0;
        DB::listen(function ($q) use (&$lectures) {
            $lectures += str_contains($q->sql, 'soldes') ? 1 : 0;
        });
        $apercu = collect($this->listes->apercu($liste))->keyBy(fn ($l) => $l['pg']->id);

        $this->assertSame(1, $lectures);
        $this->assertSame([[], []], [$apercu[$riche->id]['erreurs'], $apercu[$riche->id]['avertissements']]);
        $this->assertSame(['Compte en mode absence : débité quand même.'], $apercu[$absent->id]['avertissements']);
        $this->assertStringContainsString('Le compte passera à', implode($apercu[$juste->id]['avertissements']));
        $this->assertSame(["Ce PG n'a pas de compte Asso."], $apercu[$sansCompte->id]['erreurs']);
    }

    public function test_la_validation_debite_tout_le_monde_au_nom_du_bar_dans_un_lot(): void
    {
        $a = $this->pg(5000);
        $b = $this->pg(5000);
        $liste = $this->soumettre([$a->id => 1, $b->id => 2]);

        $lot = $this->listes->valider($this->harpags, $liste);

        $this->assertSame(3500, $this->journal->solde(Entite::Asso, $a->id));
        $this->assertSame(2000, $this->journal->solde(Entite::Asso, $b->id));
        $m = Mouvement::de(Entite::Asso)->where('lot_id', $lot->id)->where('pg_id', $b->id)->first();
        $this->assertSame(TypeMouvement::BuquageService, $m->type);
        $this->assertSame($this->bb->id, $m->pians_id);
        $this->assertSame($this->harpags->id, $m->operateur_pg_id);
        $this->assertSame("Harpag's (bb) : Cotisation gala (×2)", $m->motif);
        $this->assertSame(StatutListe::Validee, $liste->fresh()->statut);
        $this->assertSame($lot->id, $liste->fresh()->lot_id);
        $this->assertSame([], $this->journal->ecarts(Entite::Asso));
    }

    public function test_la_validation_est_tout_ou_rien(): void
    {
        $riche = $this->pg(5000);
        $sansCompte = Pg::factory()->create();
        $liste = $this->soumettre([$riche->id => 1, $sansCompte->id => 1]);

        try {
            $this->listes->valider($this->harpags, $liste);
            $this->fail('La liste aurait dû être refusée.');
        } catch (OperationRefusee $e) {
            $this->assertStringContainsString('Rien n’a été buqué', $e->getMessage());
        }

        $this->assertSame(5000, $this->journal->solde(Entite::Asso, $riche->id));
        $this->assertSame(StatutListe::EnAttente, $liste->fresh()->statut);
        $this->assertNull($liste->fresh()->lot_id);
        $this->assertSame(0, LotBuquage::count());
    }

    public function test_une_liste_passe_meme_sous_le_decouvert_avec_un_avertissement(): void
    {
        $tropPauvre = $this->pg(0);
        $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $tropPauvre->id, TypeMouvement::Ajustement, -4900, Canal::Tresorerie, autoriserSousLeDecouvert: true));
        $liste = $this->soumettre([$tropPauvre->id => 1]);

        $apercu = $this->listes->apercu($liste);
        $this->assertSame([], $apercu[0]['erreurs']);
        $this->assertStringContainsString('Sous le découvert', $apercu[0]['avertissements'][0]);

        $this->listes->valider($this->harpags, $liste);

        $this->assertLessThan(-5000, $this->journal->solde(Entite::Asso, $tropPauvre->id));
        $this->assertSame([], $this->journal->ecarts(Entite::Asso));
    }

    public function test_un_pg_en_mode_absence_n_arrete_pas_une_liste(): void
    {
        $absent = $this->pg(5000);
        $this->journal->changerModeAbsence(Entite::Asso, $absent->id, true);
        $liste = $this->soumettre([$absent->id => 1]);

        $apercu = $this->listes->apercu($liste);
        $this->assertSame([], $apercu[0]['erreurs']);
        $this->assertContains('Compte en mode absence : débité quand même.', $apercu[0]['avertissements']);

        $this->listes->valider($this->harpags, $liste);

        $this->assertSame(3500, $this->journal->solde(Entite::Asso, $absent->id));
    }

    public function test_un_compte_bloque_demande_un_motif_a_la_validation(): void
    {
        $bloque = $this->pg(0, ['zk_asso' => true]);
        $liste = $this->soumettre([$bloque->id => 1]);

        $apercu = $this->listes->apercu($liste);
        $this->assertStringContainsString('motif', $apercu[0]['erreurs'][0]);

        $this->listes->valider($this->harpags, $liste, 'Récupération du negat’ss');
        $this->assertSame(-1500, $this->journal->solde(Entite::Asso, $bloque->id));
    }

    public function test_les_harpags_corrigent_les_quantites_avant_de_valider(): void
    {
        $a = $this->pg(5000);
        $b = $this->pg(5000);
        $liste = $this->soumettre([$a->id => 1, $b->id => 1]);

        $this->listes->changerQuantite($this->harpags, $liste, $a->id, 3);
        $this->listes->changerQuantite($this->harpags, $liste, $b->id, 0);
        $this->listes->valider($this->harpags, $liste->fresh());

        $this->assertSame(500, $this->journal->solde(Entite::Asso, $a->id));
        $this->assertSame(5000, $this->journal->solde(Entite::Asso, $b->id));
        $this->assertSame('harpags.liste_validee', Historique::latest('id')->first()->action);
    }

    public function test_une_liste_ne_se_decide_qu_une_fois(): void
    {
        $a = $this->pg(5000);
        $liste = $this->soumettre([$a->id => 1]);
        $this->listes->valider($this->harpags, $liste);

        foreach ([
            fn () => $this->listes->valider($this->harpags, $liste->fresh()),
            fn () => $this->listes->refuser($this->harpags, $liste->fresh(), 'non'),
            fn () => $this->listes->retirer($this->serveur, $liste->fresh()),
            fn () => $this->listes->changerQuantite($this->harpags, $liste->fresh(), $a->id, 2),
        ] as $action) {
            try {
                $action();
                $this->fail('Une liste déjà validée ne se rejoue pas.');
            } catch (OperationRefusee) {
                $this->assertSame(3500, $this->journal->solde(Entite::Asso, $a->id));
            }
        }
    }

    public function test_refuser_exige_un_motif_et_ne_debite_rien(): void
    {
        $a = $this->pg(5000);
        $liste = $this->soumettre([$a->id => 1]);

        try {
            $this->listes->refuser($this->harpags, $liste, ' ');
            $this->fail('Un motif est obligatoire.');
        } catch (OperationRefusee) {
        }

        $this->listes->refuser($this->harpags, $liste, 'Montant à revoir');
        $this->assertSame(StatutListe::Refusee, $liste->fresh()->statut);
        $this->assertSame('Montant à revoir', $liste->fresh()->motif_refus);
        $this->assertSame(5000, $this->journal->solde(Entite::Asso, $a->id));
    }

    public function test_le_bar_retire_sa_liste_tant_qu_elle_est_en_attente(): void
    {
        $a = $this->pg(5000);
        $liste = $this->soumettre([$a->id => 1]);

        $this->listes->retirer($this->serveur, $liste);

        $this->assertSame(StatutListe::Retiree, $liste->fresh()->statut);
        $this->expectException(OperationRefusee::class);
        $this->listes->valider($this->harpags, $liste->fresh());
    }

    public function test_une_liste_validee_s_annule_d_un_bloc(): void
    {
        $a = $this->pg(5000);
        $b = $this->pg(5000);
        $liste = $this->soumettre([$a->id => 1, $b->id => 1]);
        $this->listes->valider($this->harpags, $liste);

        $this->assertSame(2, $this->listes->annuler($this->harpags, $liste->fresh()));

        $this->assertSame(5000, $this->journal->solde(Entite::Asso, $a->id));
        $this->assertSame(5000, $this->journal->solde(Entite::Asso, $b->id));
        $this->assertSame(StatutListe::Annulee, $liste->fresh()->statut);
        $this->assertNotNull($liste->fresh()->lot->annule_le);
        $this->assertSame([], $this->journal->ecarts(Entite::Asso));
    }

    public function test_annuler_le_lot_depuis_buquer_pour_un_service_annule_aussi_la_liste(): void
    {
        $a = $this->pg(5000);
        $liste = $this->soumettre([$a->id => 1]);
        MembreRole::where('pg_id', $this->harpags->id)->first()->niveau
            ->update(['permissions' => [Permission::ValiderListesHarpags->value, Permission::BuquerPourUnService->value]]);
        $lot = $this->listes->valider($this->harpags, $liste);

        app(BuquagesDeService::class)->annulerLot($this->harpags, $lot);

        $this->assertSame(5000, $this->journal->solde(Entite::Asso, $a->id));
        $this->assertSame(StatutListe::Annulee, $liste->fresh()->statut);
    }

    public function test_le_motif_ne_se_lit_que_sur_les_comptes_bloques(): void
    {
        $bloque = $this->pg(0, ['zk_asso' => true]);
        $autre = $this->pg(5000);
        $lot = $this->listes->valider($this->harpags, $this->soumettre([$bloque->id => 1, $autre->id => 1]), 'Récupération du negat’ss');

        $motifs = Mouvement::de(Entite::Asso)->where('lot_id', $lot->id)->pluck('motif', 'pg_id');
        $this->assertStringContainsString('Récupération', $motifs[$bloque->id]);
        $this->assertSame("Harpag's (bb) : Cotisation gala", $motifs[$autre->id]);
    }

    public function test_la_meme_liste_renvoyee_apres_une_coupure_ne_part_pas_deux_fois(): void
    {
        $a = $this->pg(5000);
        $b = $this->pg(5000);
        $premiere = $this->soumettre([$a->id => 1, $b->id => 2]);

        try {
            $this->soumettre([$b->id => 2, $a->id => 1]);
            $this->fail('La même liste est déjà en attente.');
        } catch (OperationRefusee $e) {
            $this->assertStringContainsString("n° {$premiere->id}", $e->getMessage());
        }
        $this->soumettre([$a->id => 1]);
        $this->soumettre([$a->id => 1, $b->id => 2], description: 'Acompte gala');
        $this->listes->retirer($this->serveur, $premiere);
        $this->soumettre([$a->id => 1, $b->id => 2]);

        $this->assertSame(4, ListeBuquage::count());
    }

    public function test_une_quantite_videe_ne_sort_pas_le_pg_de_la_liste(): void
    {
        $a = $this->pg(5000);
        $liste = $this->soumettre([$a->id => 2]);
        $this->actingAs($this->harpags)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $this->harpags->id)->value('id')]);

        $ecran = Livewire::actingAs($this->harpags)->test(ListesAValider::class);
        foreach (['', '1,5', '-1'] as $saisie) {
            $ecran->call('changerQuantite', $liste->id, $a->id, $saisie)->assertSee('Écris une quantité entière');
        }
        $this->assertSame(2, $liste->lignes()->value('quantite'));
        $ecran->call('changerQuantite', $liste->id, $a->id, '3')->assertDontSee('Écris une quantité entière');
        $this->assertSame(3, $liste->lignes()->value('quantite'));
    }

    public function test_une_serie_d_une_autre_entite_ne_valide_pas_la_liste(): void
    {
        $a = $this->pg(5000);
        $liste = $this->soumettre([$a->id => 1]);
        $autre = Pg::factory()->create();
        $this->serie($autre, Entite::Mp);

        $this->assertNull($this->listes->roleDeValidation($autre, Entite::Asso));
        $this->expectException(OperationRefusee::class);
        $this->listes->valider($autre, $liste);
    }

    public function test_un_bar_mp_est_valide_par_une_serie_mp_et_debite_le_compte_2(): void
    {
        $barMp = Pians::factory()->mp()->create(['nom' => 'MP']);
        $serveur = Pg::factory()->create();
        $this->donnerRole($serveur, [Permission::SoumettreListeBuquage], $barMp);
        $hmp = Pg::factory()->create();
        $this->serie($hmp, Entite::Mp);
        $pg = $this->pg(0, [], Entite::Mp);
        $this->journal->enregistrer(new NouvelleEcriture(Entite::Mp, $pg->id, TypeMouvement::ApproEspeces, 3000, Canal::Tresorerie));
        $this->journal->ouvrirCompte(Entite::Asso, $pg->id);

        $liste = $this->listes->soumettre($serveur, $barMp, 'Gala MP', 1000, [$pg->id => 1]);
        $this->assertSame(Entite::Mp, $liste->entite);
        $this->listes->valider($hmp, $liste);

        $this->assertSame(2000, $this->journal->solde(Entite::Mp, $pg->id));
        $this->assertSame(0, $this->journal->solde(Entite::Asso, $pg->id));
        $this->listes->annuler($hmp, $liste->fresh());
        $this->assertSame(3000, $this->journal->solde(Entite::Mp, $pg->id));
    }

    public function test_une_liste_mp_passe_aussi_sous_le_decouvert(): void
    {
        $barMp = Pians::factory()->mp()->create(['nom' => 'MP']);
        $serveur = Pg::factory()->create();
        $this->donnerRole($serveur, [Permission::SoumettreListeBuquage], $barMp);
        $hmp = Pg::factory()->create();
        $this->serie($hmp, Entite::Mp);
        $pg = $this->pg(0, [], Entite::Mp);

        // Bien plus que le découvert autorisé.
        $liste = $this->listes->soumettre($serveur, $barMp, 'Gala MP', 10000, [$pg->id => 1]);
        $this->assertSame([], $this->listes->apercu($liste)[0]['erreurs']);
        $this->listes->valider($hmp, $liste);

        $this->assertSame(-10000, $this->journal->solde(Entite::Mp, $pg->id));
    }

    // --- Écrans ----------------------------------------------------------------------

    private function modeService(Pg $pg, int $roleId): void
    {
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->where('role_id', $roleId)->value('id')]);
    }

    public function test_ecran_du_bar_ajouter_par_promo_et_envoyer(): void
    {
        $a = $this->pg(5000, ['promo' => '925', 'tbk' => 'ZZ']);
        $b = $this->pg(5000, ['promo' => '925', 'tbk' => 'ZZ']);
        $this->pg(5000, ['promo' => '924', 'tbk' => 'ZZ']);
        $this->modeService($this->serveur, MembreRole::where('pg_id', $this->serveur->id)->value('role_id'));

        Livewire::test(SoumettreUneListe::class)
            ->set('promo', '925')->set('tbk', 'ZZ')->call('ajouterLeGroupe')
            ->assertCount('lignes', 2)
            ->call('toutesA', 0)->assertSet("lignes.{$a->id}", 0)
            ->call('toutesA', 1)
            ->call('enlever', $b->id)->assertCount('lignes', 1)
            ->set('description', 'Cotisation')->set('montant', '15')
            ->call('soumettre')->assertSet('erreur', null)->assertSet('lignes', []);

        $this->assertSame(1, ListeBuquage::count());
    }

    public function test_ecran_du_bar_sans_filtre_ou_sans_droit(): void
    {
        $this->modeService($this->serveur, MembreRole::where('pg_id', $this->serveur->id)->value('role_id'));
        Livewire::test(SoumettreUneListe::class)->call('ajouterLeGroupe')->assertSet('erreur', 'Choisis une prom’s ou un tabagn’s.');

        $this->actingAs($this->harpags)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $this->harpags->id)->value('id')]);
        Livewire::test(SoumettreUneListe::class)->assertForbidden();
    }

    public function test_ecran_des_harpags_valider_puis_annuler(): void
    {
        $a = $this->pg(5000);
        $liste = $this->soumettre([$a->id => 1]);
        $this->modeService($this->harpags, MembreRole::where('pg_id', $this->harpags->id)->value('role_id'));

        $ecran = Livewire::test(ListesAValider::class)->assertSee('Cotisation gala')
            ->call('changerQuantite', $liste->id, $a->id, '2')
            ->call('valider', $liste->id)->assertSet('erreur', null);
        $this->assertSame(2000, $this->journal->solde(Entite::Asso, $a->id));

        $ecran->call('annuler', $liste->id)->assertSet('erreur', null);
        $this->assertSame(5000, $this->journal->solde(Entite::Asso, $a->id));
    }

    public function test_ecran_des_harpags_refuser_et_erreur_affichee(): void
    {
        $a = $this->pg(5000);
        $liste = $this->soumettre([$a->id => 1]);
        $this->modeService($this->harpags, MembreRole::where('pg_id', $this->harpags->id)->value('role_id'));

        Livewire::test(ListesAValider::class)
            ->call('refuser', $liste->id)->assertNotSet('erreur', null)
            ->set("motifsRefus.{$liste->id}", 'Trop cher')->call('refuser', $liste->id)->assertSet('erreur', null);

        $this->assertSame(StatutListe::Refusee, $liste->fresh()->statut);
    }

    public function test_l_ecran_des_listes_est_interdit_sans_le_droit(): void
    {
        $this->modeService($this->serveur, MembreRole::where('pg_id', $this->serveur->id)->value('role_id'));

        Livewire::test(ListesAValider::class)->assertForbidden();
    }

    public function test_le_tableau_propose_les_bons_outils(): void
    {
        $this->modeService($this->serveur, MembreRole::where('pg_id', $this->serveur->id)->value('role_id'));
        $this->get('/service')->assertOk()->assertSee('Liste de buquage')->assertDontSee('Listes à valider');

        $this->modeService($this->harpags, MembreRole::where('pg_id', $this->harpags->id)->value('role_id'));
        $this->get('/service')->assertOk()->assertSee('Listes à valider');
    }
}
