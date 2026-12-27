<?php

namespace Database\Seeders;

use App\Domaines\Annuaire\Groupe;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\TypeGroupe;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\BuquageRefuse;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Caisse\Produit;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Permission as P;
use App\Domaines\Harpags\BuquagesDeService;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Fausses données crédibles pour le dev (§ 12.1) : bars, rôles, PG, historique.
 * Lancer : php artisan migrate:fresh --seed
 *
 * Connexion : admin@example.test / password (admin iresam),
 *             zident.bb@example.test / password (chef² du bb),
 *             amphis@example.test / password (chef² des gestionnaires d'amphi).
 */
class DatabaseSeeder extends Seeder
{
    public function run(Journal $journal, GestionRoles $roles): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Les fausses données ne se chargent jamais en prod.');
        }

        // --- Bars et services --------------------------------------------
        $pians = [];
        foreach ([
            ['bb', Entite::Asso, true],
            ["foy's", Entite::Asso, true],
            ['zapointe', Entite::Asso, true],
            ['C-vis', Entite::Asso, false],
            ['micromarché', Entite::Asso, false],
            ['MP', Entite::Mp, false],
        ] as [$nom, $entite, $caisse]) {
            $pians[$nom] = Pians::create([
                'nom' => $nom,
                'slug' => Str::slug($nom),
                'entite' => $entite,
                'a_une_caisse' => $caisse,
                'libre_service' => $nom === 'micromarché',
                'boutique' => $nom === 'C-vis',
                'repro' => $nom === 'zapointe',
            ]);
            if ($caisse) {
                $pians[$nom]->caisses()->create(['nom' => "Caisse $nom 1"]);
            }
        }

        // --- Admin iresam ------------------------------------------------
        Artisan::call('mytbk:creer-admin-iresam', ['email' => 'admin@example.test']);
        $admin = Pg::where('email', 'admin@example.test')->firstOrFail();
        $admin->update(['password' => 'password', 'buque' => 'Admin', 'fams' => '0']);
        $journal->ouvrirCompte(Entite::Asso, $admin->id);
        $journal->ouvrirCompte(Entite::Mp, $admin->id);

        // --- Groupes et PG -----------------------------------------------
        $groupes = collect([223, 224, 225])->mapWithKeys(fn ($p) => [$p => Groupe::create(['nom' => "Promo $p", 'type' => TypeGroupe::Promo])]);

        // sansCharte() : les faux comptes voient la charte à leur première connexion, comme les vrais.
        $pgs = Pg::factory()->sansCharte()->count(150)->create();
        foreach ($pgs as $i => $pg) {
            $groupes[(int) $pg->promo]->membres()->attach($pg->id);
            $journal->ouvrirCompte(Entite::Asso, $pg->id);
            if ($i % 3 === 0) {
                $journal->ouvrirCompte(Entite::Mp, $pg->id);
            }
        }

        $zidentBb = Pg::factory()->sansCharte()->create(['email' => 'zident.bb@example.test', 'prenom' => 'Zoé', 'nom' => 'Zident', 'buque' => 'Zizou']);
        $journal->ouvrirCompte(Entite::Asso, $zidentBb->id);

        // --- Rôles (les anciens comptes pian's deviennent des rôles) ------
        $barPerms = [P::Buquer, P::AnnulerHorsDelai, P::GererProduits, P::GererStock, P::VoirStats, P::GererServeurs, P::Cuisine];

        $bb = $roles->creerRole($admin, 'bb', $barPerms, $zidentBb, $pians['bb']);
        $zident = $roles->creerNiveau($admin, $bb, 'zident', $barPerms);
        $motivss = $roles->creerNiveau($admin, $bb, "motiv'ss", [P::Buquer]);
        foreach ($pgs->take(8) as $pg) {
            $roles->ajouterMembre($admin, $bb, $pg, $motivss);
        }
        $roles->ajouterMembre($admin, $bb, $pgs[8], $zident);

        $serveurParBar = ['bb' => $zidentBb];
        foreach (["foy's", 'zapointe'] as $nom) {
            $serveurParBar[$nom] = $pgs[10 + strlen($nom)];
            $role = $roles->creerRole($admin, $nom, $barPerms, $serveurParBar[$nom], $pians[$nom]);
            $roles->creerNiveau($admin, $role, "motiv'ss", [P::Buquer]);
        }

        // Les chefs² de ces rôles ont une adresse fixe (mot de passe « password »),
        // pour se connecter sans chercher un nom au hasard après chaque rechargement.
        $serveurParBar["foy's"]->update(['email' => 'foys@example.test']);
        $pgs[20]->update(['email' => 'harpags.ha@example.test']);
        $pgs[21]->update(['email' => 'tresorier.asso@example.test']);
        $pgs[22]->update(['email' => 'tresorier.mp@example.test']);
        $pgs[23]->update(['email' => 'mp@example.test']);

        $harpagsHa = $roles->creerRole($admin, "Harpag's HA", [P::ValiderListesHarpags, P::BuquerPourUnService, P::VoirNegatss, P::VerifierJustificatifs, P::ExporterCompta, P::DeclarerDepenseCb, P::GererCarteBleue], $pgs[20], entite: Entite::Asso);
        $roles->creerRole($admin, 'Trésorier Asso', [P::Tresorerie], $pgs[21], entite: Entite::Asso);
        $roles->creerRole($admin, 'Trésorier MP', [P::Tresorerie, P::PurgeCompte2], $pgs[22], entite: Entite::Mp);
        $mp = $roles->creerRole($admin, 'MP', [P::ApproLiquideMp], $pgs[23], $pians['MP']);
        $roles->creerNiveau($admin, $mp, 'membre', [P::ApproLiquideMp]);

        // --- Consos des bars (fausses, mais crédibles) -----------------------
        $this->call(ProduitsSeeder::class, parameters: ['pians' => $pians]);
        $this->call(StockSeeder::class, parameters: ['pians' => $pians, 'auteur' => $zidentBb]);

        // --- Historique d'argent crédible ----------------------------------
        $buqueur = app(Buqueur::class);
        $barsAvecConsos = [$pians['bb'], $pians["foy's"], $pians['zapointe']];
        foreach ($pgs as $i => $pg) {
            $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, fake()->randomElement([1000, 2000, 3000]), Canal::Prestataire, effectueLe: now()->subDays(20)));

            for ($k = 0; $k < fake()->numberBetween(0, 12); $k++) {
                $bar = fake()->randomElement($barsAvecConsos);
                $consos = Produit::enVente($bar)->get()->when(! $pg->avec_alcool, fn ($c) => $c->reject->estAlcoolisee());
                $panier = $consos->random(min($consos->count(), fake()->numberBetween(1, 2)))
                    ->map(fn (Produit $p) => ['id' => $p->id, 'qte' => fake()->numberBetween(1, 2)])->values()->all();

                // On buque « dans le passé » : une soirée des 20 derniers jours.
                Carbon::setTestNow(now()->subDays(fake()->numberBetween(1, 20))->setTime(fake()->numberBetween(18, 23), fake()->numberBetween(0, 59)));
                try {
                    $buqueur->buquer($bar, $pg, $panier, $serveurParBar[$bar->nom], null, (string) Str::uuid());
                } catch (OperationRefusee|BuquageRefuse) {
                    // Découvert atteint : la caisse aurait refusé, on passe.
                } finally {
                    Carbon::setTestNow();
                }
            }

            if ($i % 3 === 0) {
                $journal->enregistrer(new NouvelleEcriture(Entite::Mp, $pg->id, TypeMouvement::ApproEspeces, 2000, Canal::Caisse, operateurPgId: $pgs[23]->id, piansId: $pians['MP']->id));
            }
        }

        // Foy's : le fût de triple est presque fini (il reste 2 L sur 20 L) : 36 pintes
        // servies par 12 PG, maintenant, donc après la percussion du seeder de stock.
        $triple = Produit::where('pians_id', $pians["foy's"]->id)->where('nom', 'Pinte triple')->firstOrFail();
        foreach ($pgs->filter(fn ($pg) => $pg->avec_alcool)->skip(30)->take(12) as $pg) {
            $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, 2000, Canal::Prestataire));
            try {
                $buqueur->buquer($pians["foy's"], $pg, [['id' => $triple->id, 'qte' => 3]], $serveurParBar["foy's"], null, (string) Str::uuid());
            } catch (OperationRefusee|BuquageRefuse) {
                // Refusé (compte bloqué, sans alcool…) : le fût aura un peu plus de reste.
            }
        }

        // Buquages « pour un service » faits par le harpag's de l'asso (ce que montrent
        // l'écran Exports compta et les listes des bars), dont une annulation.
        $buquagesDeService = app(BuquagesDeService::class);
        foreach ([$pians['bb'], $pians["foy's"], $pians['zapointe']] as $service) {
            $buquagesDeService->autoriserService($admin, $harpagsHa, $service);
        }
        $services = [[$pians['bb'], 'Fûts du gala'], [$pians["foy's"], 'Vaisselle'], [$pians['zapointe'], 'Pulls de la promo']];
        $dernier = null;
        for ($k = 0; $k < 12; $k++) {
            [$service, $description] = $services[$k % 3];
            Carbon::setTestNow(now()->subDays($k + 1)->setTime(14, 0));
            try {
                $dernier = $buquagesDeService->buquer($pgs[20], $harpagsHa, $service, $pgs[$k], fake()->randomElement([500, 1250, 2000]), $description, null, (string) Str::uuid());
            } catch (OperationRefusee) {
                // Découvert atteint : on passe.
            } finally {
                Carbon::setTestNow();
            }
        }
        if ($dernier !== null) {
            $buquagesDeService->annulerBuquage($pgs[20], $harpagsHa, $dernier);
        }

        // Le micromarché : articles, achats de PG, deux inventaires (voir MicromarcheSeeder).
        $this->call(MicromarcheSeeder::class, parameters: ['bar' => $pians['micromarché'], 'admin' => $admin, 'pgs' => $pgs]);

        // L'e-boutique du C-vis : catalogue et rôle (cvis@example.test).
        $this->call(BoutiqueSeeder::class, parameters: ['pians' => $pians['C-vis'], 'admin' => $admin, 'pgs' => $pgs]);

        // Le service burger : carte, options, rôle (burgers@example.test) et tickets à toutes les étapes.
        $this->call(CommandesSeeder::class, parameters: ['admin' => $admin, 'pgs' => $pgs]);

        // Amphis de démo : un gestionnaire (amphis@example.test), des plages demain et après-demain.
        $this->call(AmphisSeeder::class, parameters: ['admin' => $admin, 'pgs' => $pgs]);

        // Annuaire de démo : rôles sans droit (Fanfare, Club ski…), numéros fictifs, fam's 93 dans deux prom's.
        $this->call(AnnuaireSeeder::class, parameters: ['admin' => $admin, 'pgs' => $pgs]);

        // Exances de démo : exance 0 dans 40 jours (on fête donc les fam's 40).
        Reglages::definir('exances.date', now()->addDays(40)->toDateString(), $admin->id);

        // Le compte admin de démo a les deux comptes, pour voir les deux soldes.
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $admin->id, TypeMouvement::RechargeCb, 2000, Canal::Prestataire));
        $journal->enregistrer(new NouvelleEcriture(Entite::Mp, $admin->id, TypeMouvement::ApproEspeces, 1500, Canal::Caisse, operateurPgId: $pgs[23]->id, piansId: $pians['MP']->id));

        // Un PG de démo en mode absence sur son compte MP.
        $journal->changerModeAbsence(Entite::Mp, $pgs[3]->id, true);

        // Sondages de démo (voir SondagesSeeder).
        $this->call(SondagesSeeder::class, parameters: ['admin' => $admin, 'pgs' => $pgs]);

        // Annonces de démo (voir AnnoncesSeeder).
        $this->call(AnnoncesSeeder::class, parameters: ['admin' => $admin, 'pgs' => $pgs]);
    }
}
