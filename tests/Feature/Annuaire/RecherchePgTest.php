<?php

namespace Tests\Feature\Annuaire;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\RecherchePg;
use App\Domaines\Annuaire\Repertoire;
use App\Domaines\Reglages\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La recherche commune à toutes les barres de recherche : un numéro de
 * fam's exact sort seul, sans les 193 ni les 930.
 */
class RecherchePgTest extends TestCase
{
    use RefreshDatabase;

    private function pg(string $fams, string $promo = '224', array $autres = []): Pg
    {
        return Pg::factory()->create($autres + ['fams' => $fams, 'promo' => $promo, 'tbk' => 'Cl', 'buque' => 'Buque'.$fams.'-'.$promo, 'email' => "pg{$fams}-{$promo}@example.test"]);
    }

    /** @return list<int> */
    private function ids(string $texte): array
    {
        return Pg::query()->recherche($texte)->orderBy('id')->pluck('id')->all();
    }

    public function test_une_seule_fams_93_sort_seule(): void
    {
        $quatreVingtTreize = $this->pg('93');
        $this->pg('193');
        $this->pg('930');
        $this->pg('12', '93');

        $this->assertSame([$quatreVingtTreize->id], $this->ids('93'));
    }

    public function test_la_meme_fams_dans_plusieurs_proms_sort_pour_chaque_proms(): void
    {
        $a = $this->pg('93', '223');
        $b = $this->pg('93', '224');
        $this->pg('193', '224');

        // La prom's la plus récente d'abord.
        $this->assertSame([$b->id, $a->id], $this->ids('93'));
    }

    public function test_une_fams_double_sort_avec_chacun_de_ses_numeros(): void
    {
        $double = $this->pg('35-36');
        $avecEspaces = $this->pg('36 - 37');
        $this->pg('135');
        $this->pg('136');

        $this->assertSame([$double->id], $this->ids('35'));
        $this->assertSame([$double->id, $avecEspaces->id], $this->ids('36'));
        $this->assertSame([$double->id], $this->ids('35-36'));
    }

    public function test_sans_fams_exacte_on_retrouve_les_numeros_qui_la_contiennent(): void
    {
        $centQuatreVingtTreize = $this->pg('193');
        $neufCentTrente = $this->pg('930');

        $this->assertSame([$centQuatreVingtTreize->id, $neufCentTrente->id], $this->ids('93'));
    }

    public function test_la_fams_exacte_se_cherche_dans_la_liste_deja_filtree(): void
    {
        $this->pg('93', '224', ['etat' => EtatCompte::Desactive]);
        $centQuatreVingtTreize = $this->pg('193');

        $actifs = Pg::query()->where('etat', EtatCompte::Actif)->recherche('93')->pluck('id')->all();

        $this->assertSame([$centQuatreVingtTreize->id], $actifs);
    }

    public function test_fams_et_proms_ensemble(): void
    {
        $this->pg('93', '223');
        $bon = $this->pg('93', '224');
        $this->pg('193', '224');

        $this->assertSame([$bon->id], $this->ids('93 224'));
        $this->assertSame([$bon->id], $this->ids('93 Cl224'));
    }

    public function test_un_texte_cherche_toujours_dans_la_buque_et_le_nom(): void
    {
        $pg = $this->pg('12', '224', ['buque' => 'Zébulon', 'nom' => 'Dupont']);

        $this->assertSame([$pg->id], $this->ids('Dupont'));
        $this->assertSame([$pg->id], $this->ids('zébu'));
    }

    public function test_un_seul_chiffre_suffit_pour_chercher_une_fams(): void
    {
        $this->assertTrue(RecherchePg::assezLongue('7'));
        $this->assertTrue(RecherchePg::assezLongue('ab'));
        $this->assertFalse(RecherchePg::assezLongue('a'));
        $this->assertFalse(RecherchePg::assezLongue(' '));
    }

    public function test_l_annuaire_suit_la_meme_regle(): void
    {
        $double = $this->pg('92-93');
        $this->pg('193');

        $personnes = app(Repertoire::class)->resultats('93')->where('type', 'personne')->pluck('objet.id')->all();

        $this->assertSame([$double->id], $personnes);
    }

    public function test_un_numero_montre_cluny_d_abord_de_la_proms_la_plus_recente_a_la_plus_ancienne(): void
    {
        $autreRecent = $this->pg('93', '225', ['tbk' => 'Me']);
        $clunyAncien = $this->pg('93', '223');
        $autreAncien = $this->pg('93', '222', ['tbk' => 'An']);
        $clunyRecent = $this->pg('93', '224');

        $this->assertSame(
            [$clunyRecent->id, $clunyAncien->id, $autreRecent->id, $autreAncien->id],
            Pg::query()->recherche('93')->orderBy('buque')->pluck('id')->all(),
        );
        $this->assertSame(
            [$clunyRecent->id, $clunyAncien->id, $autreRecent->id, $autreAncien->id],
            app(Repertoire::class)->resultats('93')->where('type', 'personne')->pluck('objet.id')->values()->all(),
        );
    }

    public function test_un_nom_montre_aussi_cluny_d_abord_meme_avant_une_buque_exacte(): void
    {
        $autre = $this->pg('10', '225', ['tbk' => 'Me', 'buque' => 'Zed']);
        $cluny = $this->pg('11', '222', ['buque' => 'Zedou']);

        $this->assertSame([$cluny->id, $autre->id], Pg::query()->recherche('zed')->pluck('id')->all());
        $this->assertSame(
            [$cluny->id, $autre->id],
            app(Repertoire::class)->resultats('zed')->where('type', 'personne')->pluck('objet.id')->values()->all(),
        );
    }

    public function test_le_tabagns_montre_en_premier_est_un_reglage(): void
    {
        $cluny = $this->pg('93', '224');
        $metz = $this->pg('93', '223', ['tbk' => 'Me']);
        Reglages::definir('annuaire.tbk_en_premier', 'Me', null);

        $this->assertSame([$metz->id, $cluny->id], Pg::query()->recherche('93')->pluck('id')->all());
    }

    public function test_les_morceaux_a_surligner_suivent_la_meme_regle_que_la_recherche(): void
    {
        $this->assertSame([['Foy’s', true], [' ', false], ['Zébu', true], ['lon', false]], RecherchePg::morceaux('Foy’s Zébulon', 'foys zebu'));
        $this->assertSame([['35-', false], ['36', true]], RecherchePg::morceaux('35-36', '36'));
        $this->assertSame([['Dupont', false]], RecherchePg::morceaux('Dupont', ''));
        $this->assertSame([], RecherchePg::morceaux(null, 'a'));
    }

    /** Le clavier d'un téléphone écrit « ’ », l'import d'un fichier « ' » : c'est la même apostrophe. */
    public function test_les_deux_apostrophes_se_valent(): void
    {
        $droite = $this->pg('92', '224', ['buque' => "L'Ami"]);
        $courbe = $this->pg('93', '223', ['buque' => 'L’Amiral']);

        foreach (["l'ami", 'l’ami'] as $texte) {
            $this->assertSame([$droite->id, $courbe->id], Pg::query()->recherche($texte)->pluck('id')->all());
        }
        $this->assertSame([$droite->id], Pg::query()->recherche('l’ami 92')->pluck('id')->all());
    }
}
