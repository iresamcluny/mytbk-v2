<?php

namespace Database\Seeders;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Caisse\GroupeProduits;
use App\Domaines\Caisse\Produit;
use App\Domaines\Commandes\CommandeRefusee;
use App\Domaines\Commandes\Commandes;
use App\Domaines\Commandes\OptionCommande;
use App\Domaines\Commandes\ServiceCommandes;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Permission as P;
use App\Domaines\Pians\Pians;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Le service burger de démonstration (§ 5) : sa carte, ses options, son rôle
 * (chef² : burgers@example.test / password) et une dizaine de tickets à des
 * étapes différentes, dont deux qui attendent depuis longtemps (orange et
 * rouge à l'écran cuisine). Tout est inventé.
 */
class CommandesSeeder extends Seeder
{
    /** @param  Collection<int, Pg>  $pgs */
    public function run(GestionRoles $roles, Commandes $commandes, Journal $journal, Pg $admin, Collection $pgs): void
    {
        $burgers = Pians::create(['nom' => 'burgers', 'slug' => 'burgers', 'entite' => Entite::Asso, 'a_une_caisse' => false]);
        ServiceCommandes::create(['pians_id' => $burgers->id, 'prefixe' => 'B', 'ouvert' => true]);

        // --- La carte : des consos du pian's, rangées en groupes -----------------
        $ordre = 0;
        foreach ([
            'Burgers' => [['Classique', 600, '#c0601a'], ['Cheese', 650, '#f5b400'], ['Végé', 650, '#7cb342'], ['Double', 800, '#8d3b1c']],
            'Accompagnements' => [['Frites', 200, '#fdd835']],
            'Boissons' => [['Cola', 150, '#b71c1c'], ['Eau', 100, '#90caf9']],
        ] as $groupe => $consos) {
            $g = GroupeProduits::create(['pians_id' => $burgers->id, 'nom' => $groupe, 'ordre' => ++$ordre]);
            foreach ($consos as $i => [$nom, $prix, $couleur]) {
                Produit::create(['pians_id' => $burgers->id, 'groupe_id' => $g->id, 'nom' => $nom, 'prix_centimes' => $prix, 'couleur' => $couleur, 'ordre' => $i, 'favori' => $i === 0 && $groupe === 'Burgers']);
            }
        }

        foreach ([
            ['Retraits', 'Sans oignon', 0], ['Retraits', 'Sans cornichon', 0], ['Retraits', 'Sans sauce', 0],
            ['Suppléments', 'Bacon', 50], ['Suppléments', 'Fromage', 50], ['Suppléments', 'Œuf', 50],
        ] as $i => [$groupe, $nom, $supplement]) {
            OptionCommande::create(['pians_id' => $burgers->id, 'groupe' => $groupe, 'nom' => $nom, 'supplement_centimes' => $supplement, 'ordre' => $i]);
        }

        // --- Le rôle : comptoir et cuisine ---------------------------------------
        $chef = Pg::factory()->sansCharte()->create(['email' => 'burgers@example.test', 'prenom' => 'Basile', 'nom' => 'Burger', 'buque' => 'Bacon']);
        $journal->ouvrirCompte(Entite::Asso, $chef->id);
        $permissions = [P::PrendreCommande, P::Cuisine, P::GererProduits, P::AnnulerHorsDelai, P::VoirStats];
        $role = $roles->creerRole($admin, 'Burgers', $permissions, $chef, $burgers);
        $comptoir = $roles->creerNiveau($admin, $role, 'comptoir', [P::PrendreCommande]);
        $cuisine = $roles->creerNiveau($admin, $role, 'cuisine', [P::Cuisine]);
        $roles->ajouterMembre($admin, $role, $pgs[118], $comptoir);
        $roles->ajouterMembre($admin, $role, $pgs[119], $cuisine);
        $pgs[118]->update(['email' => 'burgers.comptoir@example.test']);
        $pgs[119]->update(['email' => 'burgers.cuisine@example.test']);

        // --- Des tickets à toutes les étapes ---------------------------------------
        $classique = Produit::where('pians_id', $burgers->id)->where('nom', 'Classique')->first();
        $cheese = Produit::where('pians_id', $burgers->id)->where('nom', 'Cheese')->first();
        $vege = Produit::where('pians_id', $burgers->id)->where('nom', 'Végé')->first();
        $frites = Produit::where('pians_id', $burgers->id)->where('nom', 'Frites')->first();
        $options = OptionCommande::where('pians_id', $burgers->id)->pluck('id', 'nom');

        // [minutes d'attente, client, lignes, étapes à franchir (0 = à faire … 3 = retirée)]
        $scenes = [
            [22, 100, [[$classique, 2, ['Sans oignon']], [$frites, 2, []]], 0],
            [11, 101, [[$cheese, 1, ['Bacon', 'Sans cornichon']]], 0],
            [6, 102, [[$vege, 1, []], [$classique, 1, ['Fromage']]], 0],
            [9, 103, [[$classique, 3, []]], 1],
            [7, 104, [[$cheese, 2, ['Sans sauce']], [$frites, 1, []]], 1],
            [5, 105, [[$vege, 2, ['Œuf']]], 2],
            [25, 106, [[$classique, 1, []]], 3],
            [18, 107, [[$cheese, 1, ['Bacon', 'Fromage']]], 3],
        ];

        foreach ($scenes as [$minutes, $indice, $lignes, $etapes]) {
            $client = $pgs[$indice];
            Carbon::setTestNow(now()->subMinutes($minutes));
            try {
                $commande = $commandes->prendre(
                    $burgers,
                    $client,
                    array_map(fn ($l) => ['produit_id' => $l[0]->id, 'qte' => $l[1], 'options' => array_map(fn ($nom) => $options[$nom], $l[2])], $lignes),
                    $chef,
                    (string) Str::uuid(),
                );
                for ($k = 0; $k < $etapes; $k++) {
                    Carbon::setTestNow(now()->addMinutes(2));
                    $commande = $commandes->avancer($commande->fresh(), $chef);
                }
            } catch (CommandeRefusee) {
                // Découvert atteint pour ce faux client : on passe.
            } finally {
                Carbon::setTestNow();
            }
        }
    }
}
