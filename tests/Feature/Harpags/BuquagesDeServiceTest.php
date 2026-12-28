<?php

namespace Tests\Feature\Harpags;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use App\Domaines\Harpags\BuquagesDeService;
use App\Domaines\Harpags\LotBuquage;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Rgpd\PurgeDonnees;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Buquer au nom d'un service (§ 4.1) : droits, entités, anti-négatif,
 * comptes bloqués, annulation, import CSV tout ou rien avec lot annulable.
 */
class BuquagesDeServiceTest extends TestCase
{
    use RefreshDatabase;

    private Journal $journal;

    private BuquagesDeService $buquages;

    private Pg $harpags;

    private Role $serie;

    private Pians $cvis;

    protected function setUp(): void
    {
        parent::setUp();
        $this->journal = app(Journal::class);
        $this->buquages = app(BuquagesDeService::class);

        $this->cvis = Pians::factory()->create(['nom' => 'C-vis', 'a_une_caisse' => false]);
        $this->harpags = Pg::factory()->create();
        $this->serie = $this->creerSerie($this->harpags, Entite::Asso);
    }

    private function creerSerie(Pg $pg, Entite $entite): Role
    {
        $role = $this->donnerRole($pg, [Permission::BuquerPourUnService, Permission::VoirNegatss]);
        $role->update(['entite' => $entite]);

        return $role->fresh();
    }

    private function pgAvecSolde(int $centimes, Entite $entite = Entite::Asso, array $attributs = []): Pg
    {
        $pg = Pg::factory()->create($attributs);
        $this->journal->ouvrirCompte($entite, $pg->id);
        if ($centimes > 0) {
            $this->journal->enregistrer(new NouvelleEcriture($entite, $pg->id, TypeMouvement::ApproEspeces, $centimes, Canal::Tresorerie));
        } elseif ($centimes < 0) {
            $this->journal->enregistrer(new NouvelleEcriture($entite, $pg->id, TypeMouvement::Ajustement, $centimes, Canal::Tresorerie, autoriserSousLeDecouvert: true));
        }

        return $pg;
    }

    public function test_un_buquage_debite_le_compte_de_l_entite_au_nom_du_service(): void
    {
        $pg = $this->pgAvecSolde(5000);

        $mouvement = $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $pg, 2500, 'Pull taille M');

        $this->assertSame(TypeMouvement::BuquageService, $mouvement->type);
        $this->assertSame(Canal::Harpags, $mouvement->canal);
        $this->assertSame(-2500, $mouvement->montant_centimes);
        $this->assertSame($this->harpags->id, $mouvement->operateur_pg_id);
        $this->assertSame($this->cvis->id, $mouvement->pians_id);
        $this->assertSame("Harpag's (C-vis) : Pull taille M", $mouvement->motif);
        $this->assertSame(2500, $this->journal->solde(Entite::Asso, $pg->id));
        $this->assertSame([], $this->journal->ecarts(Entite::Asso));
    }

    public function test_une_serie_mp_debite_le_compte_2_et_jamais_le_compte_1(): void
    {
        $bb = Pians::factory()->mp()->create(['nom' => 'bb MP']);
        $serieMp = $this->creerSerie($this->harpags, Entite::Mp);
        $pg = $this->pgAvecSolde(3000, Entite::Asso);
        $this->journal->ouvrirCompte(Entite::Mp, $pg->id);
        $this->journal->enregistrer(new NouvelleEcriture(Entite::Mp, $pg->id, TypeMouvement::ApproEspeces, 3000, Canal::Tresorerie));

        $this->buquages->buquer($this->harpags, $serieMp, $bb, $pg, 1000, 'Gala');

        $this->assertSame(2000, $this->journal->solde(Entite::Mp, $pg->id));
        $this->assertSame(3000, $this->journal->solde(Entite::Asso, $pg->id));
    }

    public function test_un_service_de_l_autre_entite_est_refuse(): void
    {
        $bbMp = Pians::factory()->mp()->create();
        $pg = $this->pgAvecSolde(5000);

        $this->expectException(OperationRefusee::class);
        $this->buquages->buquer($this->harpags, $this->serie, $bbMp, $pg, 100, 'x');
    }

    public function test_sans_la_permission_ou_hors_du_role_c_est_refuse(): void
    {
        $pg = $this->pgAvecSolde(5000);
        $intrus = Pg::factory()->create();
        $this->donnerRole($intrus, [Permission::VoirNegatss]);

        $this->assertFalse($this->buquages->peutBuquer($intrus, $this->serie));

        $this->expectException(OperationRefusee::class);
        $this->buquages->buquer($intrus, $this->serie, $this->cvis, $pg, 100, 'x');
    }

    public function test_un_role_sans_entite_ne_peut_pas_buquer(): void
    {
        $pg = Pg::factory()->create();
        $role = $this->donnerRole($pg, [Permission::BuquerPourUnService]);

        $this->assertFalse($this->buquages->peutBuquer($pg, $role));
    }

    public function test_un_compte_actif_ne_passe_pas_sous_le_decouvert(): void
    {
        $pg = $this->pgAvecSolde(-4000);

        $this->expectException(OperationRefusee::class);
        $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $pg, 2000, 'x');
    }

    public function test_un_compte_bloque_peut_etre_debite_avec_un_motif_meme_sous_le_decouvert(): void
    {
        $pg = $this->pgAvecSolde(-4000, Entite::Asso, ['zk_asso' => true]);

        $mouvement = $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $pg, 2000, 'Cotisation', 'Récupération du negat’ss');

        $this->assertSame(-6000, $this->journal->solde(Entite::Asso, $pg->id));
        $this->assertStringContainsString('Récupération du negat’ss', $mouvement->motif);
    }

    public function test_un_compte_bloque_sans_motif_est_refuse(): void
    {
        $pg = $this->pgAvecSolde(5000, Entite::Asso, ['etat' => EtatCompte::Desactive]);

        $this->expectExceptionMessage('motif');
        $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $pg, 100, 'x');
    }

    public function test_un_compte_archive_est_refuse(): void
    {
        $pg = $this->pgAvecSolde(5000, Entite::Asso, ['etat' => EtatCompte::Archive]);

        $this->expectException(OperationRefusee::class);
        $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $pg, 100, 'x', 'motif');
    }

    public function test_le_mode_absence_ne_bloque_pas_un_buquage_harpags(): void
    {
        $pg = $this->pgAvecSolde(5000);
        $this->journal->changerModeAbsence(Entite::Asso, $pg->id, true);

        $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $pg, 500, 'Cotisation');

        $this->assertSame(4500, $this->journal->solde(Entite::Asso, $pg->id));
    }

    public function test_montant_nul_ou_trop_grand_refuse(): void
    {
        $pg = $this->pgAvecSolde(5000);

        foreach ([0, -100, 20001] as $centimes) {
            try {
                $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $pg, $centimes, 'x');
                $this->fail("$centimes aurait dû être refusé");
            } catch (OperationRefusee) {
                $this->assertSame(5000, $this->journal->solde(Entite::Asso, $pg->id));
            }
        }
    }

    public function test_la_description_est_obligatoire(): void
    {
        $pg = $this->pgAvecSolde(5000);

        $this->expectExceptionMessage('description');
        $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $pg, 100, '  ');
    }

    public function test_un_double_envoi_ne_debite_qu_une_fois(): void
    {
        $pg = $this->pgAvecSolde(5000);
        $uuid = (string) Str::uuid();

        $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $pg, 1000, 'Pull', null, $uuid);
        $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $pg, 1000, 'Pull', null, $uuid);

        $this->assertSame(4000, $this->journal->solde(Entite::Asso, $pg->id));
    }

    public function test_annuler_un_buquage_par_contre_ecriture(): void
    {
        $pg = $this->pgAvecSolde(5000);
        $mouvement = $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $pg, 1000, 'Pull');

        $this->assertCount(1, $this->buquages->derniersBuquages($this->serie));
        $this->buquages->annulerBuquage($this->harpags, $this->serie, $mouvement);

        $this->assertSame(5000, $this->journal->solde(Entite::Asso, $pg->id));
        $this->assertCount(0, $this->buquages->derniersBuquages($this->serie));
        $this->assertSame(2, Mouvement::de(Entite::Asso)->where('pg_id', $pg->id)->where('type', '!=', TypeMouvement::ApproEspeces->value)->count());
        $this->assertSame('harpags.buquage_annule', Historique::latest('id')->first()->action);
    }

    public function test_une_autre_serie_n_annule_pas_mes_buquages(): void
    {
        $pg = $this->pgAvecSolde(5000);
        $mouvement = $this->buquages->buquer($this->harpags, $this->serie, $this->cvis, $pg, 1000, 'Pull');

        $autre = Pg::factory()->create();
        $serieAutre = $this->creerSerie($autre, Entite::Asso);

        $this->expectExceptionMessage('série');
        $this->buquages->annulerBuquage($autre, $serieAutre, $mouvement);
    }

    // --- Import CSV ---------------------------------------------------------------

    private function csv(array $lignes): string
    {
        return "Identifiant;Montant;Description;Motif\r\n".implode("\r\n", $lignes)."\r\n";
    }

    private function pgNomme(string $buque, string $fams, int $solde, Entite $entite = Entite::Asso, array $attributs = []): Pg
    {
        return $this->pgAvecSolde($solde, $entite, ['buque' => $buque, 'fams' => $fams] + $attributs);
    }

    public function test_l_apercu_signale_les_erreurs_et_les_avertissements(): void
    {
        $this->pgNomme('Machin', '92-123', 5000);
        $this->pgNomme('Truc', '93-1', 500);
        $this->pgNomme('Bloque', '94-2', 5000, Entite::Asso, ['zk_asso' => true]);
        $this->pgNomme('Doublon', '95-1', 5000);
        $this->pgNomme('Doublon', '95-1', 5000);

        $apercu = $this->buquages->apercu($this->serie, $this->cvis, $this->csv([
            'Machin 92-123;25,00;Pull;',      // 2 : ok
            'Truc 93-1;10,00;Pull;',          // 3 : avertissement (passe à -5,00 €)
            'Inconnu 1-1;5,00;Pull;',         // 4 : introuvable
            'Machin 92-123;5,00;Pull;',       // 5 : doublon dans le fichier
            'Truc 93-1;abc;Pull;',            // 6 : montant illisible (et doublon)
            'Bloque 94-2;5,00;Pull;',         // 7 : bloqué sans motif
            'Doublon 95-1;5,00;Pull;',        // 8 : plusieurs PG
        ]));

        $statuts = array_map(fn ($l) => $l->statut(), $apercu['lignes']);
        $this->assertSame(['ok', 'avertissement', 'erreur', 'erreur', 'erreur', 'erreur', 'erreur'], $statuts);
        $this->assertSame(5, $apercu['totaux']['erreurs']);
        $this->assertStringContainsString('introuvable', $apercu['lignes'][2]->erreurs[0]);
        $this->assertStringContainsString('Doublon dans le fichier', $apercu['lignes'][3]->erreurs[0]);
        $this->assertStringContainsString('illisible', $apercu['lignes'][4]->erreurs[0]);
        $this->assertStringContainsString('motif', $apercu['lignes'][5]->erreurs[0]);
        $this->assertStringContainsString('Plusieurs', $apercu['lignes'][6]->erreurs[0]);
    }

    public function test_un_pg_se_retrouve_par_le_nom_affiche_et_deux_homonymes_se_departagent(): void
    {
        $a = $this->pgNomme("P'tit Machin", '92', 5000, attributs: ['tbk' => 'Cl', 'promo' => '224']);
        $b = $this->pgNomme("P'tit Machin", '92', 5000, attributs: ['tbk' => 'Cl', 'promo' => '225']);

        $this->assertStringContainsString("P'tit Machin 92 Cl22", $this->buquages->trouverPg('p’tit machin 92')[1]);
        $this->assertSame($a->id, $this->buquages->trouverPg($a->nomAffiche())[0]?->id);
        $this->assertSame($b->id, $this->buquages->trouverPg('P’tit  machin 92 cl225')[0]?->id);
        $this->assertSame($b->id, $this->buquages->trouverPg("P'tit Machin 92 225")[0]?->id);

        $a->update(['etat' => EtatCompte::Archive]);
        $this->assertSame($b->id, $this->buquages->trouverPg("P'tit Machin 92")[0]?->id);
    }

    public function test_les_lignes_vides_d_excel_sont_sautees_et_le_numero_reste_celui_du_tableur(): void
    {
        $this->pgNomme('Machin', '92-123', 5000);

        $apercu = $this->buquages->apercu($this->serie, $this->cvis, $this->csv(['Machin 92-123;10,00;Pull;', ';;;', 'Inconnu 1-1;10,00;Pull;', ';;;', ' ; ;;']));

        $this->assertSame([2, 4], array_column($apercu['lignes'], 'numero'));
        $this->assertSame([1, 1], [$apercu['totaux']['ok'], $apercu['totaux']['erreurs']]);
    }

    public function test_l_apercu_refuse_un_fichier_sans_les_colonnes(): void
    {
        $apercu = $this->buquages->apercu($this->serie, $this->cvis, "nom;prenom\r\nA;B\r\n");

        $this->assertStringContainsString('Colonnes obligatoires', $apercu['erreur_globale']);
    }

    public function test_l_import_est_tout_ou_rien(): void
    {
        $a = $this->pgNomme('Machin', '92-123', 5000);

        try {
            $this->buquages->importer($this->harpags, $this->serie, $this->cvis, $this->csv(['Machin 92-123;10,00;Pull;', 'Inconnu 1-1;5,00;Pull;']), 'liste.csv');
            $this->fail('Le fichier avec une erreur aurait dû être refusé.');
        } catch (OperationRefusee) {
            $this->assertSame(5000, $this->journal->solde(Entite::Asso, $a->id));
            $this->assertSame(0, LotBuquage::count());
        }
    }

    public function test_un_import_debite_tout_le_monde_et_garde_le_fichier(): void
    {
        $a = $this->pgNomme('Machin', '92-123', 5000);
        $b = $this->pgNomme('Truc', '93-1', 5000);
        $contenu = $this->csv(['Machin 92-123;10,00;Pull;', "{$b->id};5,50;Pull;"]);

        $lot = $this->buquages->importer($this->harpags, $this->serie, $this->cvis, $contenu, 'liste.csv');

        $this->assertSame(2, $lot->nombre_lignes);
        $this->assertSame(1550, $lot->total_centimes);
        $this->assertSame($contenu, LotBuquage::find($lot->id)->makeVisible('contenu_fichier')->contenu_fichier);
        $this->assertSame(4000, $this->journal->solde(Entite::Asso, $a->id));
        $this->assertSame(4450, $this->journal->solde(Entite::Asso, $b->id));
        $this->assertSame(2, Mouvement::de(Entite::Asso)->where('lot_id', $lot->id)->count());
        $this->assertSame('harpags.lot_importe', Historique::latest('id')->first()->action);
    }

    public function test_le_meme_fichier_deux_fois_est_detecte(): void
    {
        $this->pgNomme('Machin', '92-123', 5000);
        $contenu = $this->csv(['Machin 92-123;10,00;Pull;']);
        $this->buquages->importer($this->harpags, $this->serie, $this->cvis, $contenu, 'liste.csv');

        $this->assertStringContainsString('déjà été importé', $this->buquages->apercu($this->serie, $this->cvis, $contenu)['erreur_globale']);
        $this->expectException(OperationRefusee::class);
        $this->buquages->importer($this->harpags, $this->serie, $this->cvis, $contenu, 'liste.csv');
    }

    public function test_un_lot_s_annule_d_un_bloc_puis_le_fichier_peut_revenir(): void
    {
        $a = $this->pgNomme('Machin', '92-123', 5000);
        $b = $this->pgNomme('Truc', '93-1', 5000);
        $contenu = $this->csv(['Machin 92-123;10,00;Pull;', 'Truc 93-1;5,00;Pull;']);
        $lot = $this->buquages->importer($this->harpags, $this->serie, $this->cvis, $contenu, 'liste.csv');

        $this->assertSame(2, $this->buquages->annulerLot($this->harpags, $lot));

        $this->assertSame(5000, $this->journal->solde(Entite::Asso, $a->id));
        $this->assertSame(5000, $this->journal->solde(Entite::Asso, $b->id));
        $this->assertNotNull($lot->fresh()->annule_le);
        $this->assertSame([], $this->journal->ecarts(Entite::Asso));

        // Une seconde annulation est refusée, et le même fichier peut être réimporté.
        try {
            $this->buquages->annulerLot($this->harpags, $lot->fresh());
            $this->fail('Un lot déjà annulé ne s’annule pas deux fois.');
        } catch (OperationRefusee) {
            $this->assertNull($this->buquages->apercu($this->serie, $this->cvis, $contenu)['erreur_globale']);
        }
    }

    public function test_un_buquage_d_un_lot_ne_s_annule_pas_seul(): void
    {
        $a = $this->pgNomme('Machin', '92-123', 5000);
        $lot = $this->buquages->importer($this->harpags, $this->serie, $this->cvis, $this->csv(['Machin 92-123;10,00;Pull;']), 'liste.csv');
        $mouvement = Mouvement::de(Entite::Asso)->where('lot_id', $lot->id)->first();

        $this->expectExceptionMessage('lot');
        $this->buquages->annulerBuquage($this->harpags, $this->serie, $mouvement);
    }

    public function test_un_import_mp_se_fait_dans_la_base_mp_et_s_annule_la_aussi(): void
    {
        $bb = Pians::factory()->mp()->create(['nom' => 'bb MP']);
        $serieMp = $this->creerSerie($this->harpags, Entite::Mp);
        $pg = $this->pgNomme('Machin', '92-123', 3000, Entite::Mp);

        $lot = $this->buquages->importer($this->harpags, $serieMp, $bb, $this->csv(['Machin 92-123;10,00;Gala;']), 'mp.csv');
        $this->assertSame(2000, $this->journal->solde(Entite::Mp, $pg->id));

        $this->buquages->annulerLot($this->harpags, $lot);
        $this->assertSame(3000, $this->journal->solde(Entite::Mp, $pg->id));
        $this->assertSame([], $this->journal->ecarts(Entite::Mp));
    }

    public function test_un_lot_ne_s_annule_pas_depuis_une_autre_serie(): void
    {
        $this->pgNomme('Machin', '92-123', 5000);
        $lot = $this->buquages->importer($this->harpags, $this->serie, $this->cvis, $this->csv(['Machin 92-123;10,00;Pull;']), 'liste.csv');
        $autre = Pg::factory()->create();
        $this->creerSerie($autre, Entite::Asso);

        $this->expectException(OperationRefusee::class);
        $this->buquages->annulerLot($autre, $lot);
    }

    // --- Services ---------------------------------------------------------------------

    public function test_la_serie_buque_pour_tous_les_services_en_service_de_son_entite(): void
    {
        $gala = Pians::factory()->create(['nom' => 'Gala']);
        $supprime = Pians::factory()->create(['nom' => 'Ancien bar', 'actif' => false]);
        $bbMp = Pians::factory()->mp()->create(['nom' => 'bb MP']);
        $pg = $this->pgAvecSolde(5000);

        $this->assertSame(['C-vis', 'Gala'], $this->buquages->services($this->serie)->pluck('nom')->all());

        $this->buquages->buquer($this->harpags, $this->serie, $gala, $pg, 1000, 'Billet');
        $this->assertSame(4000, $this->journal->solde(Entite::Asso, $pg->id));

        foreach ([$supprime, $bbMp] as $refuse) {
            try {
                $this->buquages->buquer($this->harpags, $this->serie, $refuse, $pg, 1000, 'Billet');
                $this->fail("{$refuse->nom} aurait dû être refusé.");
            } catch (OperationRefusee) {
                $this->assertSame(4000, $this->journal->solde(Entite::Asso, $pg->id));
            }
        }
    }

    public function test_le_fichier_d_un_vieux_lot_est_vide_par_la_purge_mais_le_lot_reste(): void
    {
        $this->pgNomme('Machin', '92-123', 5000);
        $lot = $this->buquages->importer($this->harpags, $this->serie, $this->cvis, $this->csv(['Machin 92-123;10,00;Pull;']), 'liste.csv');
        DB::table('lots_buquage')->where('id', $lot->id)->update(['created_at' => now()->subDays(91)]);

        app(PurgeDonnees::class)->purger();

        $this->assertSame('', DB::table('lots_buquage')->where('id', $lot->id)->value('contenu_fichier'));
        $this->assertSame('liste.csv', DB::table('lots_buquage')->where('id', $lot->id)->value('nom_fichier'));
        // L'annulation du lot reste possible : elle passe par les mouvements, pas par le fichier.
        $this->assertSame(1, $this->buquages->annulerLot($this->harpags, $lot->fresh()));
    }
}
