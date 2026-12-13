<?php

namespace Tests\Feature\Commandes;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\Produit;
use App\Domaines\Commandes\Commandes;
use App\Domaines\Commandes\OptionCommande;
use App\Domaines\Commandes\ServiceCommandes;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Rgpd\DonneesPersonnelles;
use App\Domaines\Rgpd\ExportDonnees;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Les commandes sont des données sur une personne (règle 11 d'AGENTS.md) :
 * elles sont dans l'export, et le motif libre d'une annulation est effacé à
 * l'anonymisation.
 */
class CommandesRgpdTest extends TestCase
{
    use RefreshDatabase;

    public function test_l_export_contient_les_commandes_du_pg_et_seulement_les_siennes(): void
    {
        [$burgers, $comptoir, $client, $autre] = $this->scene();
        $produit = Produit::where('pians_id', $burgers->id)->firstOrFail();
        $option = OptionCommande::where('pians_id', $burgers->id)->firstOrFail();
        $commandes = app(Commandes::class);
        $commandes->prendre($burgers, $client, [['produit_id' => $produit->id, 'qte' => 2, 'options' => [$option->id]]], $comptoir, (string) Str::uuid());
        $commandes->prendre($burgers, $autre, [['produit_id' => $produit->id, 'qte' => 1]], $comptoir, (string) Str::uuid());

        $export = app(ExportDonnees::class)->pour($client)['commandes'];

        $this->assertCount(1, $export);
        $this->assertSame('B-001', $export[0]['ticket']);
        $this->assertSame('burgers', $export[0]['service']);
        $this->assertEquals(13, $export[0]['montant_euros']);
        $this->assertSame([['quantite' => 2, 'conso' => 'Burger', 'options' => 'Sans oignon']], $export[0]['lignes']);
        $this->assertSame('À faire', $export[0]['statut']);
    }

    public function test_l_anonymisation_efface_le_motif_libre_d_une_annulation(): void
    {
        [$burgers, $comptoir, $client] = $this->scene();
        $responsable = Pg::factory()->create();
        $this->donnerRole($responsable, [Permission::AnnulerHorsDelai, Permission::Cuisine], $burgers);
        $produit = Produit::where('pians_id', $burgers->id)->firstOrFail();
        $commandes = app(Commandes::class);

        $commande = $commandes->prendre($burgers, $client, [['produit_id' => $produit->id, 'qte' => 1]], $comptoir, (string) Str::uuid());
        $commandes->avancer($commande, $responsable);
        $commande = $commandes->annuler($commande->fresh(), $responsable, null, 'Machin est parti fâché');

        // Le compte est remboursé ; on le vide pour qu'il soit anonymisable (solde à zéro).
        $journal = app(Journal::class);
        $this->assertSame(2000, $journal->solde(Entite::Asso, $client->id));
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $client->id, TypeMouvement::Ajustement, -2000, Canal::Tresorerie));
        app(DonneesPersonnelles::class)->anonymiser($client, $this->adminIresam()->id);

        $commande->refresh();
        $this->assertSame('Effacé (compte anonymisé)', $commande->motif_annulation);
        $this->assertSame('B-001', $commande->ticket);
        $this->assertSame(600, $commande->montant_centimes);
    }

    /** @return array{0: Pians, 1: Pg, 2: Pg, 3: Pg} */
    private function scene(): array
    {
        $burgers = Pians::factory()->create(['nom' => 'burgers', 'a_une_caisse' => false]);
        ServiceCommandes::factory()->create(['pians_id' => $burgers->id]);
        Produit::factory()->create(['pians_id' => $burgers->id, 'nom' => 'Burger', 'prix_centimes' => 600]);
        OptionCommande::factory()->create(['pians_id' => $burgers->id, 'nom' => 'Sans oignon', 'supplement_centimes' => 50]);

        $comptoir = Pg::factory()->create();
        $this->donnerRole($comptoir, [Permission::PrendreCommande], $burgers);

        $journal = app(Journal::class);
        $clients = [];
        foreach ([1, 2] as $_) {
            $pg = Pg::factory()->create();
            $journal->ouvrirCompte(Entite::Asso, $pg->id);
            $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, 2000, Canal::Prestataire));
            $clients[] = $pg;
        }

        return [$burgers, $comptoir, $clients[0], $clients[1]];
    }
}
