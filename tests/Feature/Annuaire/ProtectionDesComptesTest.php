<?php

namespace Tests\Feature\Annuaire;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\GestionComptes;
use App\Domaines\Annuaire\Groupe;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Droits\Permission;
use App\Livewire\Annuaire\FichePg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Gérer les comptes ne permet ni de se débloquer soi-même ni de couper un admin. */
class ProtectionDesComptesTest extends TestCase
{
    use RefreshDatabase;

    private function gestionnaire(array $attributs = []): Pg
    {
        $pg = Pg::factory()->create($attributs);
        $this->donnerRole($pg, [Permission::GererComptes]);

        return $pg;
    }

    private function changer(Pg $cible, EtatCompte $etat)
    {
        return Livewire::test(FichePg::class, ['pg' => $cible])
            ->set('nouvelEtat', $etat->value)
            ->set('motifEtat', 'essai')
            ->call('changerEtat');
    }

    public function test_un_gestionnaire_ne_se_debloque_pas_lui_meme(): void
    {
        $pg = $this->gestionnaire(['zk_asso' => true]);
        $this->actingAs($pg);

        $fiche = Livewire::test(FichePg::class, ['pg' => $pg])->set('motifZk', 'Test')
            ->call('basculerZk', Entite::Asso->value)->assertHasErrors('motifZk');
        $this->assertTrue($pg->refresh()->estZk(Entite::Asso));

        // Se bloquer soi-même reste possible, sur l'autre compte.
        $fiche->call('basculerZk', Entite::Mp->value)->assertHasNoErrors();
        $this->assertTrue($pg->refresh()->estZk(Entite::Mp));
    }

    public function test_un_gestionnaire_ne_desactive_pas_un_admin_iresam(): void
    {
        $admin = $this->adminIresam();
        $this->actingAs($this->gestionnaire());

        $this->changer($admin, EtatCompte::Desactive)->assertHasErrors('motifEtat');

        $this->assertSame(EtatCompte::Actif, $admin->refresh()->etat);
    }

    public function test_un_admin_change_toujours_les_autres_comptes(): void
    {
        $autre = $this->adminIresam();
        $this->actingAs($this->adminIresam());

        $this->changer($autre, EtatCompte::Desactive)->assertHasNoErrors();

        $this->assertSame(EtatCompte::Desactive, $autre->refresh()->etat);
    }

    public function test_un_changement_de_groupe_laisse_les_comptes_proteges(): void
    {
        $admin = $this->adminIresam();
        $moi = $this->gestionnaire();
        $simple = Pg::factory()->create();
        $groupe = Groupe::factory()->create();
        $groupe->membres()->attach([$admin->id, $moi->id, $simple->id]);

        $nombre = app(GestionComptes::class)->changerEtatDuGroupe($groupe, EtatCompte::Desactive, 'départ', $moi->id);

        $this->assertSame(1, $nombre);
        $this->assertSame(EtatCompte::Desactive, $simple->refresh()->etat);
        $this->assertSame(EtatCompte::Actif, $admin->refresh()->etat);
        $this->assertSame(EtatCompte::Actif, $moi->refresh()->etat);
    }
}
