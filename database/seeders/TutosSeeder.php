<?php

namespace Database\Seeders;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\Produit;
use App\Domaines\Caisse\RechercheClient;
use App\Domaines\Pians\Pians;
use App\Domaines\Rechargement\ClientDePassage;
use App\Domaines\Rechargement\RechargementEnLigne;
use App\Domaines\Rechargement\StatutRechargementEnLigne;
use App\Domaines\Reglages\Reglages;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Ce qu'il faut en plus des fausses données pour refaire les captures des
 * tutos (docs/guides/refaire-les-tutos.md). À lancer APRÈS migrate:fresh --seed,
 * seulement sur le poste où l'on refait les tutos :
 *   php artisan db:seed --class=TutosSeeder
 *
 * Il n'est pas dans DatabaseSeeder exprès : il « branche » HelloAsso avec des
 * identifiants inventés pour que les pages de rechargement soient ouvertes,
 * ce qu'on ne veut pas sur le site de test.
 */
class TutosSeeder extends Seeder
{
    public function run(Journal $journal): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Les fausses données ne se chargent jamais en prod.');
        }

        // --- Le client des tutos de caisse : on cherche « mar », on sert celui qui a le plus gros solde.
        //     Créés aujourd'hui, ils ne sont bloqués par aucun vieux sondage obligatoire.
        foreach ([
            ['client@example.test', 'Marius', 'Martin', 'Marmotte', '42', 5000],
            ['client2@example.test', 'Marion', 'Marchand', 'Marcassin', '87', 1850],
        ] as [$email, $prenom, $nom, $buque, $fams, $solde]) {
            if (! Pg::where('email', $email)->exists()) {
                $pg = Pg::factory()->create(compact('email', 'prenom', 'nom', 'buque', 'fams') + ['promo' => '224']);
                $journal->ouvrirCompte(Entite::Asso, $pg->id);
                $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, $solde, Canal::Prestataire, effectueLe: now()->subDays(3)));
            }
        }

        // --- Les comptes de démo à adresse fixe ont de quoi payer : leurs soldes sont tirés au hasard par
        //     DatabaseSeeder, et un tuto (envoyer à un PG, acheter au micromarché) ne doit pas en dépendre.
        // (les PG tirés au hasard ont un numéro dans leur adresse : prenom.nom.123@example.test)
        foreach (Pg::all()->reject(fn (Pg $pg) => preg_match('/\d@/', $pg->email) === 1) as $pg) {
            $manque = 3000 - ($journal->solde(Entite::Asso, $pg->id) ?? 0);
            if ($journal->solde(Entite::Asso, $pg->id) !== null && $manque > 0) {
                $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, $manque, Canal::Prestataire, effectueLe: now()->subDays(2)));
            }
        }

        // --- HelloAsso « branché » avec des identifiants inventés, QR code en caisse ouvert.
        Reglages::definir('helloasso.organisation', 'asso-de-demonstration', null);
        Reglages::definir('helloasso.client_id', 'identifiant-de-demonstration', null);
        Reglages::definir('helloasso.client_secret', 'secret-de-demonstration', null);
        Reglages::definir('rechargement.helloasso_actif', 1, null);
        Reglages::definir('rechargement.qr_caisse_actif', 1, null);

        // --- Deux tutos génèrent le PIN du même serveur le même jour : pas de délai entre deux changements.
        Reglages::definir('pin.delai_changement_heures', 0, null);

        // --- Des paiements déjà commencés en caisse, pour montrer le QR code et l'écran « Payé » sans appeler HelloAsso.
        $bar = Pians::where('nom', 'bb')->firstOrFail();
        $serveur = Pg::where('email', 'zident.bb@example.test')->firstOrFail();
        // Le même client que dans les tutos de caisse : le plus gros solde parmi « mar ».
        $client = app(RechercheClient::class)->chercher('mar', $bar)
            ->sortByDesc(fn (Pg $pg) => $journal->solde(Entite::Asso, $pg->id) ?? 0)->first();
        $passage = app(ClientDePassage::class)->pg();
        $produits = Produit::enVente($bar)->get()->take(2)->values();
        $panier = [['id' => $produits[0]->id, 'qte' => 2], ['id' => $produits[1]->id, 'qte' => 1]];
        $total = 2 * $produits[0]->prix_centimes + $produits[1]->prix_centimes;
        $commun = ['demande_par_pg_id' => $serveur->id, 'pians_id' => $bar->id, 'organisation' => 'asso-de-demonstration', 'bac_a_sable' => true];

        foreach ([
            ['00000000-0000-4000-8000-000000000001', $client->id, 2000, RechargementEnLigne::ORIGINE_CAISSE, null, false],
            ['00000000-0000-4000-8000-000000000002', $client->id, 2000, RechargementEnLigne::ORIGINE_CAISSE, null, true],
            ['00000000-0000-4000-8000-000000000003', $passage->id, $total, RechargementEnLigne::ORIGINE_PASSAGE, $panier, false],
            ['00000000-0000-4000-8000-000000000004', $passage->id, $total, RechargementEnLigne::ORIGINE_PASSAGE, $panier, true],
        ] as [$uuid, $pgId, $centimes, $origine, $lignes, $paye]) {
            RechargementEnLigne::updateOrCreate(['uuid' => $uuid], $commun + [
                'pg_id' => $pgId,
                'montant_centimes' => $centimes,
                'origine' => $origine,
                'panier' => $lignes,
                'lien_paiement' => 'https://example.test/paiement-de-demonstration',
                'statut' => $paye ? StatutRechargementEnLigne::Paye : StatutRechargementEnLigne::EnAttente,
                'paye_le' => $paye ? now() : null,
                // « Payé » sans passer par le Journal : rien n'est crédité ni buqué, c'est seulement l'écran de fin.
                'buquage_id' => $paye && $origine === RechargementEnLigne::ORIGINE_PASSAGE ? 1 : null,
            ]);
        }

        // --- Un PG qui peut être anonymisé (soldes à zéro, aucun rôle) : tuto « Traiter une demande d'effacement ».
        if (! Pg::where('email', 'depart@example.test')->exists()) {
            $pg = Pg::factory()->create([
                'prenom' => 'Dominique', 'nom' => 'Depart', 'buque' => 'Pépito', 'fams' => '77',
                'promo' => '223', 'email' => 'depart@example.test',
            ]);
            foreach (Entite::cases() as $entite) {
                $journal->ouvrirCompte($entite, $pg->id);
            }
        }
    }
}
