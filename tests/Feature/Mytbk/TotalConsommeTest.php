<?php

namespace Tests\Feature\Mytbk;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TotalConsomme;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Caisse\Produit;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Total consommé depuis la refonte, en euros et en litres, à l'accueil.
 */
class TotalConsommeTest extends TestCase
{
    use RefreshDatabase;

    public function test_total_en_euros_et_en_litres_sans_les_buquages_annules(): void
    {
        $bar = Pians::factory()->create(['nom' => 'bb']);
        $biere = Produit::factory()->alcoolisee()->create(['pians_id' => $bar->id, 'prix_centimes' => 250, 'volume_cl' => 25]);
        $cafe = Produit::factory()->create(['pians_id' => $bar->id, 'prix_centimes' => 50]);
        $serveur = Pg::factory()->create();
        $this->donnerRole($serveur, [Permission::Buquer], $bar);

        $client = Pg::factory()->create();
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $client->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $client->id, TypeMouvement::RechargeCb, 5000, Canal::Prestataire));

        $buqueur = app(Buqueur::class);
        $buqueur->buquer($bar, $client, [['id' => $biere->id, 'qte' => 2], ['id' => $cafe->id, 'qte' => 1]], $serveur, null, (string) Str::uuid());
        $annule = $buqueur->buquer($bar, $client, [['id' => $biere->id, 'qte' => 4]], $serveur, null, (string) Str::uuid());
        $buqueur->annuler($annule, $serveur);

        // 2 bières à 2,50 € + 1 café à 0,50 € = 5,50 € ; 2 × 25 cl = 0,5 L.
        // Le buquage annulé et la recharge ne comptent pas.
        $this->assertSame(['centimes' => 550, 'centilitres' => 50], app(TotalConsomme::class)->duPg(Entite::Asso, $client->id));

        $this->actingAs($client)->get('/accueil')
            ->assertOk()
            ->assertSee('Consommé depuis la refonte : 5,50')
            ->assertSee('0,5 L');
    }

    public function test_rien_consomme_affiche_zero(): void
    {
        $pg = Pg::factory()->create();
        app(Journal::class)->ouvrirCompte(Entite::Asso, $pg->id);

        $this->assertSame(['centimes' => 0, 'centilitres' => 0], app(TotalConsomme::class)->duPg(Entite::Asso, $pg->id));
        $this->assertSame('12,5 L', str_replace("\u{202F}", ' ', TotalConsomme::formaterLitres(1250)));
    }
}
