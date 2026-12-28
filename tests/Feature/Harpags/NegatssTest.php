<?php

namespace Tests\Feature\Harpags;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Harpags\Negatss;
use App\Domaines\Historique\Historique;
use App\Livewire\Harpags\Negatss as EcranNegatss;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Les negat'ss de l'entité : liste, filtres, tri, export CSV (§ 4).
 */
class NegatssTest extends TestCase
{
    use RefreshDatabase;

    private function pg(int $solde, array $attributs = [], Entite $entite = Entite::Asso): Pg
    {
        $pg = Pg::factory()->create($attributs);
        $journal = app(Journal::class);
        $journal->ouvrirCompte($entite, $pg->id);
        if ($solde !== 0) {
            $journal->enregistrer(new NouvelleEcriture($entite, $pg->id, $solde > 0 ? TypeMouvement::ApproEspeces : TypeMouvement::Ajustement, $solde, Canal::Tresorerie, autoriserSousLeDecouvert: true));
        }

        return $pg;
    }

    public function test_la_liste_ne_contient_que_les_comptes_negatifs_de_l_entite(): void
    {
        $gros = $this->pg(-3000, ['buque' => 'Gros']);
        $petit = $this->pg(-500, ['buque' => 'Petit']);
        $this->pg(1000, ['buque' => 'Positif']);
        $this->pg(0, ['buque' => 'Zero']);
        $this->pg(-9900, ['buque' => 'Mp seulement'], Entite::Mp);

        $liste = app(Negatss::class)->liste(Entite::Asso);

        $this->assertSame([$gros->id, $petit->id], $liste->map(fn ($l) => $l['pg']->id)->all());
        $this->assertSame(-3500, app(Negatss::class)->total($liste));
        $this->assertSame([-9900], app(Negatss::class)->liste(Entite::Mp)->pluck('solde')->all());
    }

    public function test_recherche_filtres_et_tri(): void
    {
        $a = $this->pg(-100, ['buque' => 'Zèbre', 'promo' => '224', 'tbk' => 'Cl']);
        $b = $this->pg(-900, ['buque' => 'Abeille', 'promo' => '225', 'tbk' => 'Bo']);
        $negatss = app(Negatss::class);

        $this->assertSame([$b->id], $negatss->liste(Entite::Asso, 'Abeille')->map(fn ($l) => $l['pg']->id)->all());
        $this->assertSame([$a->id], $negatss->liste(Entite::Asso, null, '224')->map(fn ($l) => $l['pg']->id)->all());
        $this->assertSame([$b->id], $negatss->liste(Entite::Asso, null, null, 'Bo')->map(fn ($l) => $l['pg']->id)->all());
        $this->assertSame([$b->id, $a->id], $negatss->liste(Entite::Asso, null, null, null, 'solde')->map(fn ($l) => $l['pg']->id)->all());
        $this->assertSame([$a->id, $b->id], $negatss->liste(Entite::Asso, null, null, null, 'promo')->map(fn ($l) => $l['pg']->id)->all());
        $this->assertSame(['224', '225'], $negatss->filtres(Entite::Asso)['promos']);
    }

    public function test_l_export_csv_est_lisible_par_excel_et_protege_les_formules(): void
    {
        $this->pg(-1250, ['buque' => '=cmd', 'fams' => '12', 'promo' => '225', 'tbk' => 'Cl']);
        $negatss = app(Negatss::class);

        $csv = $negatss->exporterCsv($negatss->liste(Entite::Asso), Entite::Asso);

        $this->assertStringStartsWith("\u{FEFF}Buque;", $csv);
        $this->assertStringContainsString('"\'=cmd";"12";"225";"Cl";"Actif";-12,50', $csv);
    }

    public function test_l_ecran_exige_le_mode_service_avec_la_permission(): void
    {
        $pg = Pg::factory()->create();
        $this->actingAs($pg);
        Livewire::test(EcranNegatss::class)->assertForbidden();

        $role = $this->donnerRole($pg, [Permission::VoirNegatss]);
        $role->update(['entite' => Entite::Asso]);
        $this->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);

        $this->pg(-700, ['buque' => 'Visible']);
        Livewire::test(EcranNegatss::class)->assertOk()->assertSee('Visible')->assertSee('−7,00 €');
    }

    public function test_un_role_sans_entite_ne_voit_pas_les_negatss(): void
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::VoirNegatss]);
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);

        Livewire::test(EcranNegatss::class)->assertForbidden();
    }

    public function test_l_export_est_note_dans_l_historique(): void
    {
        $pg = Pg::factory()->create();
        $role = $this->donnerRole($pg, [Permission::VoirNegatss]);
        $role->update(['entite' => Entite::Asso]);
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);
        $this->pg(-700);

        Livewire::test(EcranNegatss::class)->call('exporter')->assertFileDownloaded();

        $this->assertSame('harpags.negatss_exportes', Historique::latest('id')->first()->action);
    }
}
