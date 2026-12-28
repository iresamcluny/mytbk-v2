<?php

namespace Tests\Feature\Annuaire;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\Repertoire;
use App\Domaines\Annuaire\Telephone;
use App\Domaines\Droits\Role;
use App\Domaines\Rgpd\DonneesPersonnelles;
use App\Domaines\Rgpd\ExportDonnees;
use App\Livewire\Annuaire\Annuaire;
use App\Livewire\Mytbk\MonCompte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AnnuaireTest extends TestCase
{
    use RefreshDatabase;

    /** Un rôle sans aucun droit, avec deux grades. */
    private function roleSansDroit(): Role
    {
        $role = Role::factory()->create(['nom' => 'Fanfare', 'permissions_autorisees' => []]);
        $chef = $role->niveaux()->create(['nom' => 'chef²', 'rang' => 1, 'est_chef' => true, 'permissions' => []]);
        $membre = $role->niveaux()->create(['nom' => 'boulss', 'rang' => 2, 'est_chef' => false, 'permissions' => []]);

        $vieux = Pg::factory()->create(['prenom' => 'Ancien', 'nom' => 'Dupont', 'promo' => '223', 'telephone' => '06 11 22 33 44']);
        $jeune = Pg::factory()->create(['prenom' => 'Jeune', 'nom' => 'Martin', 'promo' => '225', 'telephone' => '06 55 66 77 88', 'telephone_masque' => true]);
        $role->membres()->create(['pg_id' => $vieux->id, 'niveau_id' => $membre->id]);
        $role->membres()->create(['pg_id' => $jeune->id, 'niveau_id' => $chef->id]);

        return $role;
    }

    public function test_un_role_sans_droit_apparait_avec_ses_membres_classes_par_grade_puis_prom(): void
    {
        $this->roleSansDroit();
        $voit = Pg::factory()->create();

        $roles = app(Repertoire::class)->roles(Repertoire::PAR_GRADE, [Role::firstWhere('nom', 'Fanfare')->id]);
        $this->assertSame(['Martin', 'Dupont'], $roles->first()->membres->pluck('pg.nom')->all());

        $this->actingAs($voit)->get(route('annuaire'))->assertOk()->assertSee('Fanfare');
    }

    public function test_le_tri_par_prom_met_la_plus_recente_d_abord_meme_contre_le_grade(): void
    {
        $role = Role::factory()->create(['nom' => 'Club']);
        $haut = $role->niveaux()->create(['nom' => 'chef²', 'rang' => 1, 'est_chef' => true, 'permissions' => []]);
        $bas = $role->niveaux()->create(['nom' => 'membre', 'rang' => 2, 'est_chef' => false, 'permissions' => []]);
        $a = Pg::factory()->create(['nom' => 'Aaa', 'promo' => '223']);
        $b = Pg::factory()->create(['nom' => 'Bbb', 'promo' => '225']);
        $role->membres()->create(['pg_id' => $a->id, 'niveau_id' => $haut->id]);
        $role->membres()->create(['pg_id' => $b->id, 'niveau_id' => $bas->id]);

        $this->assertSame(['Aaa', 'Bbb'], app(Repertoire::class)->resultats('Club', Repertoire::PAR_GRADE)->first()['objet']->membres->pluck('pg.nom')->all());
        $this->assertSame(['Bbb', 'Aaa'], app(Repertoire::class)->resultats('Club', Repertoire::PAR_PROMO)->first()['objet']->membres->pluck('pg.nom')->all());
    }

    public function test_le_telephone_masque_n_apparait_pas_mais_les_autres_oui(): void
    {
        $role = $this->roleSansDroit();

        Livewire::actingAs(Pg::factory()->create())
            ->test(Annuaire::class)
            ->call('deplier', $role->id)
            ->assertSee('06 11 22 33 44')
            ->assertDontSee('06 55 66 77 88');
    }

    public function test_les_membres_n_arrivent_que_quand_on_deplie_le_role(): void
    {
        $role = $this->roleSansDroit();
        $parti = Pg::factory()->create(['anonymise_le' => now()]);
        $role->membres()->create(['pg_id' => $parti->id, 'niveau_id' => $role->niveaux()->first()->id]);

        Livewire::actingAs(Pg::factory()->create())->test(Annuaire::class)
            ->assertSee('Fanfare')
            ->assertSee('2 membres')
            ->assertDontSeeHtml('data-test="membre"')
            ->assertDontSee('Personne dans ce rôle')
            ->call('deplier', $role->id)
            ->assertSee('2 membres')
            ->assertSeeHtml('data-test="membre"')
            ->assertDontSee('Chargement des membres');
    }

    public function test_la_recherche_trouve_une_personne_et_ses_roles(): void
    {
        $this->roleSansDroit();

        Livewire::actingAs(Pg::factory()->create())
            ->test(Annuaire::class)
            ->set('recherche', 'Dupont')
            ->assertSeeInOrder(['Ancien', 'Dupont', 'Fanfare, boulss']);
    }

    public function test_tout_pg_voit_les_vcards_en_premier_avant_la_recherche(): void
    {
        $pg = Pg::factory()->create(['promo' => '225']); // sans aucun rôle

        $this->actingAs($pg)->get(route('annuaire'))->assertOk()
            ->assertSee('Annuaire & Vcard')
            ->assertSeeInOrder(['Ajouter des Vcards à mes contacts', 'name="promos[]" value="225"', 'data-test="ajouter-vcard"', 'data-test="recherche-annuaire"'], false)
            ->assertSee('action="'.route('qveur.vcard').'"', false);
    }

    public function test_l_annuaire_demande_d_etre_connecte(): void
    {
        $this->get(route('annuaire'))->assertRedirect(route('login'));
    }

    public function test_un_pg_anonymise_n_apparait_plus(): void
    {
        $role = $this->roleSansDroit();
        $pg = Pg::factory()->create(['telephone' => '06 99 99 99 99']);
        $niveau = $role->niveaux()->first();
        $pg->forceFill(['anonymise_le' => now()])->save();
        $role->membres()->create(['pg_id' => $pg->id, 'niveau_id' => $niveau->id]);

        $this->assertCount(2, app(Repertoire::class)->resultats('Fanfare')->first()['objet']->membres);
        $this->assertNull(app(Telephone::class)->visible($pg));
    }

    public function test_le_pg_enregistre_masque_et_efface_son_numero(): void
    {
        $pg = Pg::factory()->create();

        Livewire::actingAs($pg)->test(MonCompte::class)
            ->set('telephone', '+33 6 12 34 56 78')
            ->set('telephoneMasque', true)
            ->call('enregistrerTelephone')
            ->assertSet('erreurTelephone', null);

        $pg->refresh();
        $this->assertSame('+33 6 12 34 56 78', $pg->telephone);
        $this->assertTrue($pg->telephone_masque);
        $this->assertNull(app(Telephone::class)->visible($pg));
        // Le numéro lui-même n'est jamais dans l'historique.
        $this->assertDatabaseHas('historique', ['action' => 'annuaire.telephone_modifie', 'details' => null]);

        Livewire::actingAs($pg)->test(MonCompte::class)->call('effacerTelephone');
        $pg->refresh();
        $this->assertNull($pg->telephone);
        $this->assertFalse($pg->telephone_masque);
    }

    public function test_un_numero_invalide_est_refuse(): void
    {
        $pg = Pg::factory()->create();

        Livewire::actingAs($pg)->test(MonCompte::class)
            ->set('telephone', 'pas un numéro')
            ->call('enregistrerTelephone')
            ->assertSee('Ce numéro n’est pas valide');

        $this->assertNull($pg->fresh()->telephone);
    }

    public function test_le_telephone_est_dans_l_export_et_efface_a_l_anonymisation(): void
    {
        $pg = Pg::factory()->create(['telephone' => '06 12 34 56 78', 'telephone_masque' => true]);
        $donnees = app(ExportDonnees::class)->pour($pg);
        $this->assertSame('06 12 34 56 78', $donnees['compte']['telephone']);
        $this->assertTrue($donnees['compte']['telephone_masque_dans_l_annuaire']);

        app(DonneesPersonnelles::class)->anonymiser($pg, $this->adminIresam()->id);
        $pg->refresh();
        $this->assertNull($pg->telephone);
        $this->assertFalse($pg->telephone_masque);
    }

    public function test_fo_montre_d_abord_le_role_qui_commence_par_fo(): void
    {
        Role::factory()->create(['nom' => 'Bar des profs']);
        Role::factory()->create(['nom' => 'Foy’s']);
        Role::factory()->create(['nom' => 'Fanfare']);
        Pg::factory()->create(['buque' => 'Biscotte', 'nom' => 'Lefort']);

        $resultats = app(Repertoire::class)->resultats('fo');

        $this->assertSame('Foy’s', $resultats->first()['objet']->nom);
        // Un nom qui contient « fo » seulement (Bar des profs, Lefort) passe après.
        $this->assertSame('role', $resultats->first()['type']);
        $this->assertNotContains('Fanfare', $resultats->pluck('objet.nom')->all());
    }

    public function test_35_montre_la_personne_de_fams_35_avec_ses_roles_et_son_numero(): void
    {
        $role = Role::factory()->create(['nom' => 'Club']);
        $niveau = $role->niveaux()->create(['nom' => 'chef²', 'rang' => 1, 'est_chef' => true, 'permissions' => []]);
        $trente_cinq = Pg::factory()->create(['fams' => '35', 'buque' => 'Pinpin', 'telephone' => '06 11 22 33 44']);
        Pg::factory()->create(['fams' => '135', 'buque' => 'Autre']);
        $role->membres()->create(['pg_id' => $trente_cinq->id, 'niveau_id' => $niveau->id]);

        $resultats = app(Repertoire::class)->resultats('35');
        $this->assertSame($trente_cinq->id, $resultats->first()['objet']->id);

        Livewire::actingAs(Pg::factory()->create(['fams' => '1']))->test(Annuaire::class)
            ->set('recherche', '35')
            ->assertSee('Pinpin')
            ->assertSee('06 11 22 33 44')
            ->assertSee('Club, chef²');
    }

    public function test_la_recherche_trouve_par_buque_nom_et_ignore_accents_et_apostrophes(): void
    {
        Role::factory()->create(['nom' => 'Foy’s']);
        $pg = Pg::factory()->create(['buque' => 'Zébulon', 'nom' => 'Dupont', 'prenom' => 'Éloïse']);

        $this->assertSame($pg->id, app(Repertoire::class)->resultats('zebu')->first()['objet']->id);
        $this->assertSame($pg->id, app(Repertoire::class)->resultats('dupo')->first()['objet']->id);
        $this->assertSame('Foy’s', app(Repertoire::class)->resultats('foys')->first()['objet']->nom);
    }

    public function test_le_tri_des_personnes_trouvees_par_grade_ou_par_prom(): void
    {
        $role = Role::factory()->create(['nom' => 'Club']);
        $haut = $role->niveaux()->create(['nom' => 'chef²', 'rang' => 1, 'est_chef' => true, 'permissions' => []]);
        $bas = $role->niveaux()->create(['nom' => 'membre', 'rang' => 2, 'est_chef' => false, 'permissions' => []]);
        $vieux = Pg::factory()->create(['buque' => 'Truc A', 'promo' => '223']);
        $jeune = Pg::factory()->create(['buque' => 'Truc B', 'promo' => '225']);
        $role->membres()->create(['pg_id' => $vieux->id, 'niveau_id' => $haut->id]);
        $role->membres()->create(['pg_id' => $jeune->id, 'niveau_id' => $bas->id]);

        $ids = fn (string $tri) => app(Repertoire::class)->resultats('truc', $tri)->pluck('objet.id')->all();

        $this->assertSame([$vieux->id, $jeune->id], $ids(Repertoire::PAR_GRADE));
        $this->assertSame([$jeune->id, $vieux->id], $ids(Repertoire::PAR_PROMO));
    }

    public function test_l_email_n_est_pas_cherchable(): void
    {
        Pg::factory()->create(['email' => 'secret.adresse@example.test', 'buque' => 'Quelquun']);

        $this->assertCount(0, app(Repertoire::class)->resultats('secret.adresse'));
    }

    public function test_ce_que_la_recherche_trouve_est_surligne_sans_laisser_passer_de_html(): void
    {
        $role = Role::factory()->create(['nom' => 'Foy’s']);
        Pg::factory()->create(['buque' => 'Zébulon <b>', 'nom' => 'Lefort', 'fams' => '12']);

        $page = Livewire::actingAs(Pg::factory()->create(['fams' => '1']))->test(Annuaire::class)->set('recherche', 'zébu');
        $page->assertSeeHtml('<mark class="surligne">Zébu</mark>lon &lt;b&gt;');

        Livewire::actingAs(Pg::factory()->create(['fams' => '2']))->test(Annuaire::class)
            ->set('recherche', 'foys')
            ->assertSeeHtml('<mark class="surligne">Foy’s</mark>');
        $this->assertNotNull($role);
    }

    public function test_le_chef_a_une_pastille_d_accent_et_chaque_numero_un_bouton_d_appel(): void
    {
        $role = $this->roleSansDroit();

        $html = Livewire::actingAs(Pg::factory()->create())->test(Annuaire::class)
            ->call('deplier', $role->id)
            ->assertSeeHtml('href="tel:0611223344"')
            ->assertSeeHtml('aria-label="Appeler')
            ->html();

        $this->assertMatchesRegularExpression('/data-chef\s+data-test="grade">chef²</', $html);
        $this->assertDoesNotMatchRegularExpression('/data-chef\s+data-test="grade">boulss</', $html);
    }

    public function test_un_role_deplie_range_ses_membres_par_grade_ou_par_prom(): void
    {
        $role = $this->roleSansDroit();
        $niveau = $role->niveaux()->where('nom', 'boulss')->first();
        $role->membres()->create(['pg_id' => Pg::factory()->create(['nom' => 'Durand', 'promo' => '225'])->id, 'niveau_id' => $niveau->id]);
        $repertoire = app(Repertoire::class);

        $parGrade = $repertoire->groupes($repertoire->roles(Repertoire::PAR_GRADE, [$role->id])->first(), Repertoire::PAR_GRADE);
        $this->assertSame(['chef²', 'boulss'], $parGrade->pluck('titre')->all());
        $this->assertSame([true, false], $parGrade->pluck('chef')->all());
        $this->assertSame(['Durand', 'Dupont'], $parGrade[1]['membres']->pluck('pg.nom')->all());

        $parPromo = $repertoire->groupes($repertoire->roles(Repertoire::PAR_PROMO, [$role->id])->first(), Repertoire::PAR_PROMO);
        $this->assertSame(['Prom’s 225', 'Prom’s 223'], $parPromo->pluck('titre')->all());
        $this->assertSame([2, 1], $parPromo->map(fn (array $g) => $g['membres']->count())->all());
    }

    public function test_le_role_deplie_a_un_titre_par_groupe_et_un_bouton_pour_tout_replier(): void
    {
        $role = $this->roleSansDroit();

        $page = Livewire::actingAs(Pg::factory()->create())->test(Annuaire::class)
            ->call('deplier', $role->id)
            ->assertSeeHtml('data-test="tout-replier"')
            ->assertSeeHtml('annuaire-role-titre');
        // Par grade : le grade est le titre du groupe, une seule fois, pas une pastille par personne.
        $this->assertSame(2, substr_count($page->html(), 'data-test="groupe"'));
        $this->assertSame(2, substr_count($page->html(), 'data-test="grade"'));

        // Par prom's : le titre est la prom's, et chaque personne garde son grade en pastille.
        $page->set('tri', Repertoire::PAR_PROMO);
        $this->assertMatchesRegularExpression('/Prom’s 225.*Martin.*Prom’s 223.*Dupont/s', $page->html());
        $this->assertSame(2, substr_count($page->html(), 'data-test="groupe-promo"'));
        $this->assertSame(2, substr_count($page->html(), 'data-test="grade"'));
    }

    public function test_le_tri_suit_la_recherche(): void
    {
        Livewire::actingAs(Pg::factory()->create())->test(Annuaire::class)
            ->assertSet('tri', Repertoire::PAR_GRADE)
            ->set('recherche', 'fan')
            ->assertSet('tri', Repertoire::PERTINENCE)
            ->set('tri', Repertoire::PAR_PROMO)
            ->set('recherche', 'fanf')
            ->assertSet('tri', Repertoire::PAR_PROMO)
            ->set('recherche', '')
            ->assertSet('tri', Repertoire::PAR_PROMO);
    }
}
