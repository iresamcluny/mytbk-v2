<?php

namespace Tests\Feature\Argent;

use App\Domaines\Annuaire\BlocageNegatss;
use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\BuquagesLibres;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Reglages\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Buquage libre des trésoriers (§ 4.1) : montant et description libres, motif
 * obligatoire, compte de l'entité du rôle, annulation par contre-écriture.
 */
class BuquagesLibresTest extends TestCase
{
    use RefreshDatabase;

    private Pg $client;

    private BuquagesLibres $libres;

    protected function setUp(): void
    {
        parent::setUp();
        $this->libres = app(BuquagesLibres::class);
        $this->client = Pg::factory()->create();
        foreach (Entite::cases() as $entite) {
            app(Journal::class)->ouvrirCompte($entite, $this->client->id);
            app(Journal::class)->enregistrer(new NouvelleEcriture($entite, $this->client->id, TypeMouvement::ApproEspeces, 5000, Canal::Tresorerie));
        }
    }

    /** Un trésorier dont le rôle est lié à une entité (ou à aucune). */
    private function tresorier(?Entite $entite = Entite::Asso, array $permissions = [Permission::BuquageLibre]): Pg
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, $permissions)->update(['entite' => $entite]);

        return $pg;
    }

    private function solde(Entite $entite = Entite::Asso): int
    {
        return app(Journal::class)->solde($entite, $this->client->id);
    }

    private function refuse(string $message, callable $action): void
    {
        try {
            $action();
            $this->fail('Le buquage libre aurait dû être refusé.');
        } catch (OperationRefusee $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    public function test_debiter_au_nom_du_tresorier_avec_description_et_motif(): void
    {
        $auteur = $this->tresorier();

        $m = $this->libres->buquer($auteur, $this->client, Entite::Asso, BuquagesLibres::DEBIT, 2500, '  Pull   taille M ', 'Commande du gala');

        $this->assertSame(TypeMouvement::BuquageLibre, $m->type);
        $this->assertSame(Canal::Tresorerie, $m->canal);
        $this->assertSame(-2500, $m->montant_centimes);
        $this->assertSame($auteur->id, $m->operateur_pg_id);
        $this->assertNull($m->pians_id);
        $this->assertSame('Pull taille M (motif : Commande du gala)', $m->motif);
        $this->assertSame(2500, $this->solde());

        $note = Historique::where('action', 'argent.buquage_libre')->sole();
        $this->assertSame($auteur->id, $note->auteur_pg_id);
        $this->assertSame('Commande du gala', $note->details['motif']);
    }

    public function test_crediter_pour_rendre_de_l_argent(): void
    {
        $m = $this->libres->buquer($this->tresorier(), $this->client, Entite::Asso, BuquagesLibres::CREDIT, 300, 'Trop-perçu', 'Erreur de prix au bar');

        $this->assertSame(300, $m->montant_centimes);
        $this->assertSame(5300, $this->solde());
    }

    public function test_sans_la_permission_refuse_meme_avec_la_tresorerie(): void
    {
        $auteur = $this->tresorier(Entite::Asso, [Permission::Tresorerie, Permission::RechargerALAncienne]);

        $this->refuse('pas le droit', fn () => $this->libres->buquer($auteur, $this->client, Entite::Asso, BuquagesLibres::DEBIT, 100, 'x', 'y'));
        $this->assertSame(5000, $this->solde());
    }

    public function test_seulement_le_compte_de_l_entite_du_role(): void
    {
        $asso = $this->tresorier(Entite::Asso);
        $this->refuse('compte MP', fn () => $this->libres->buquer($asso, $this->client, Entite::Mp, BuquagesLibres::DEBIT, 100, 'x', 'y'));
        $this->assertSame(5000, $this->solde(Entite::Mp));

        $mp = $this->tresorier(Entite::Mp);
        $this->libres->buquer($mp, $this->client, Entite::Mp, BuquagesLibres::DEBIT, 100, 'Badge', 'Perdu');
        $this->assertSame(4900, $this->solde(Entite::Mp));
        $this->assertSame(5000, $this->solde());
    }

    public function test_la_permission_ne_se_delegue_pas(): void
    {
        $this->assertFalse(Permission::BuquageLibre->delegable());
        $this->assertSame('Argent', Permission::BuquageLibre->section());
    }

    public function test_jamais_sur_son_propre_compte(): void
    {
        $auteur = $this->tresorier();
        app(Journal::class)->ouvrirCompte(Entite::Asso, $auteur->id);

        $this->refuse('propre compte', fn () => $this->libres->buquer($auteur, $auteur, Entite::Asso, BuquagesLibres::CREDIT, 1000, 'Cadeau', 'Moi'));
        $this->assertSame(0, app(Journal::class)->solde(Entite::Asso, $auteur->id));
    }

    public function test_description_motif_montant_et_sens_controles(): void
    {
        $auteur = $this->tresorier();
        Reglages::definir('argent.buquage_libre_max_centimes', 2000, null);

        $this->refuse('description est obligatoire', fn () => $this->libres->buquer($auteur, $this->client, Entite::Asso, BuquagesLibres::DEBIT, 100, '  ', 'y'));
        $this->refuse('motif est obligatoire', fn () => $this->libres->buquer($auteur, $this->client, Entite::Asso, BuquagesLibres::DEBIT, 100, 'x', ' '));
        $this->refuse('trop longue', fn () => $this->libres->buquer($auteur, $this->client, Entite::Asso, BuquagesLibres::DEBIT, 100, str_repeat('a', 121), 'y'));
        $this->refuse('supérieur à 0', fn () => $this->libres->buquer($auteur, $this->client, Entite::Asso, BuquagesLibres::DEBIT, 0, 'x', 'y'));
        $this->refuse('supérieur à 0', fn () => $this->libres->buquer($auteur, $this->client, Entite::Asso, BuquagesLibres::DEBIT, -500, 'x', 'y'));
        $this->refuse('maximum', fn () => $this->libres->buquer($auteur, $this->client, Entite::Asso, BuquagesLibres::CREDIT, 2001, 'x', 'y'));
        $this->refuse('Débiter', fn () => $this->libres->buquer($auteur, $this->client, Entite::Asso, 'autre', 100, 'x', 'y'));

        $this->assertSame(5000, $this->solde());
        $this->assertSame(0, Mouvement::de(Entite::Asso)->where('type', TypeMouvement::BuquageLibre->value)->count());
    }

    public function test_un_compte_archive_se_solde_vers_zero_sans_etre_reactive(): void
    {
        $auteur = $this->tresorier();
        $this->client->update(['etat' => EtatCompte::Archive]);
        $debiter = fn (int $c, ?string $uuid = null) => $this->libres->buquer($auteur, $this->client, Entite::Asso, BuquagesLibres::DEBIT, $c, 'Solde rendu', 'Départ', $uuid);

        $this->refuse('Compte archivé', fn () => $debiter(5001));
        $uuid = (string) Str::uuid();
        $m = $debiter(5000, $uuid);
        $this->assertSame($m->id, $debiter(5000, $uuid)->id);
        $this->assertSame(0, $this->solde());
        $this->refuse('Compte archivé', fn () => $debiter(1));
        $this->assertSame(EtatCompte::Archive, $this->client->fresh()->etat);

        $this->client->forceFill(['anonymise_le' => now()])->save();
        $this->refuse('anonymisé', fn () => $debiter(1));
    }

    public function test_decouvert_mode_absence_et_compte_archive_respectes(): void
    {
        $auteur = $this->tresorier();

        $this->expectExceptionOnce(fn () => $this->libres->buquer($auteur, $this->client, Entite::Asso, BuquagesLibres::DEBIT, 15000, 'x', 'y'));
        $this->assertSame(5000, $this->solde());

        app(Journal::class)->changerModeAbsence(Entite::Asso, $this->client->id, true);
        $this->refuse('mode absence', fn () => $this->libres->buquer($auteur, $this->client, Entite::Asso, BuquagesLibres::DEBIT, 100, 'x', 'y'));
        // Créditer reste possible en mode absence.
        $this->libres->buquer($auteur, $this->client, Entite::Asso, BuquagesLibres::CREDIT, 100, 'x', 'y');
        $this->assertSame(5100, $this->solde());

        $this->client->update(['etat' => EtatCompte::Archive]);
        $this->refuse('Compte archivé', fn () => $this->libres->buquer($auteur, $this->client, Entite::Asso, BuquagesLibres::CREDIT, 100, 'x', 'y'));
    }

    private function expectExceptionOnce(callable $action): void
    {
        try {
            $action();
            $this->fail('Le débit sous le découvert aurait dû être refusé.');
        } catch (OperationRefusee) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_un_double_clic_ne_debite_qu_une_fois(): void
    {
        $auteur = $this->tresorier();
        $uuid = (string) Str::uuid();

        $this->libres->buquer($auteur, $this->client, Entite::Asso, BuquagesLibres::DEBIT, 500, 'x', 'y', $uuid);
        $this->libres->buquer($auteur, $this->client, Entite::Asso, BuquagesLibres::DEBIT, 500, 'x', 'y', $uuid);

        $this->assertSame(4500, $this->solde());
        $this->assertSame(1, Historique::where('action', 'argent.buquage_libre')->count());
    }

    public function test_annuler_par_contre_ecriture_avec_un_motif(): void
    {
        $auteur = $this->tresorier();
        $autre = $this->tresorier();
        $m = $this->libres->buquer($auteur, $this->client, Entite::Asso, BuquagesLibres::DEBIT, 2500, 'Pull', 'Gala');

        $this->refuse('pourquoi', fn () => $this->libres->annuler($autre, $m, '  '));

        $annulation = $this->libres->annuler($autre, $m, 'Mauvaise personne');
        $this->assertSame(TypeMouvement::Annulation, $annulation->type);
        $this->assertSame($m->id, $annulation->annule_mouvement_id);
        $this->assertSame($autre->id, $annulation->operateur_pg_id);
        $this->assertSame(5000, $this->solde());
        $this->assertSame(-2500, $m->fresh()->montant_centimes, 'La ligne d’origine ne bouge jamais.');
        $this->assertSame(1, Historique::where('action', 'argent.buquage_libre_annule')->count());

        $this->refuse('déjà été annulé', fn () => $this->libres->annuler($auteur, $m, 'Encore'));
        $this->assertSame([], $this->libres->derniers(Entite::Asso)->all());
    }

    public function test_annuler_exige_la_permission_sur_ce_compte_et_un_buquage_libre(): void
    {
        $m = $this->libres->buquer($this->tresorier(), $this->client, Entite::Asso, BuquagesLibres::DEBIT, 100, 'x', 'y');

        $this->refuse('pas le droit', fn () => $this->libres->annuler($this->tresorier(Entite::Mp), $m, 'z'));
        $this->refuse('pas le droit', fn () => $this->libres->annuler($this->tresorier(Entite::Asso, [Permission::Tresorerie]), $m, 'z'));

        $appro = Mouvement::de(Entite::Asso)->where('type', TypeMouvement::ApproEspeces->value)->first();
        $this->refuse('pas un buquage libre', fn () => $this->libres->annuler($this->tresorier(), $appro, 'z'));
        $this->assertSame(4900, $this->solde());
    }

    public function test_un_credit_leve_le_blocage_automatique_des_negatss(): void
    {
        $auteur = $this->tresorier();
        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $this->client->id, TypeMouvement::Ajustement, -6000, Canal::Tresorerie));
        $this->client->update(['zk_asso' => true, 'motif_zk_asso' => BlocageNegatss::MOTIF]);

        $this->libres->buquer($auteur, $this->client, Entite::Asso, BuquagesLibres::CREDIT, 1000, 'Trop-perçu', 'Erreur de prix');

        $this->assertFalse($this->client->fresh()->estZk(Entite::Asso));
    }
}
