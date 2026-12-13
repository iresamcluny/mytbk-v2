<?php

namespace Database\Seeders;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Caisse\GestionConsos;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Permission as P;
use App\Domaines\Micromarche\AchatRefuse;
use App\Domaines\Micromarche\Micromarche;
use App\Domaines\Pians\Pians;
use App\Domaines\Stock\ArticleStock;
use App\Domaines\Stock\Saisie;
use App\Domaines\Stock\Stock;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Le micromarché de démonstration (étape 6 ter) : des articles avec code-barres
 * (valides, mais d'une plage interne « 200 » qui ne correspond à aucun vrai
 * produit), des articles sans code-barres, des achats de PG sur quatre
 * semaines, et deux inventaires : un presque juste, le dernier avec des
 * manquants au-dessus du seuil d'alerte.
 *
 * Le gestionnaire se connecte avec micromarche@example.test / password
 * (compte fictif du seeder uniquement).
 */
class MicromarcheSeeder extends Seeder
{
    /**
     * @param  Collection<int, Pg>  $pgs
     */
    public function run(Pians $bar, Pg $admin, Collection $pgs, GestionRoles $roles): void
    {
        $stock = app(Stock::class);
        $consos = app(GestionConsos::class);
        $micromarche = app(Micromarche::class);

        // --- Le gestionnaire du micromarché -------------------------------------
        $gestionnaire = $pgs[40];
        $gestionnaire->update(['email' => 'micromarche@example.test']);
        $roles->creerRole($admin, 'micromarché', [P::GererStock, P::GererProduits, P::VoirStats], $gestionnaire, $bar);

        // --- Articles avec code-barres : [nom, prix, degré (dixièmes), volume cl, unité, paquet, unités du paquet, prix d'achat du paquet, paquets reçus]
        $avecCode = [
            ['Barre de céréales', 100, 0, null, 'barre', 'Boîte de 24', 24, 1680, 3],
            ['Chips nature', 120, 0, null, 'paquet', 'Carton de 20', 20, 1300, 2],
            ['Biscuits au chocolat', 80, 0, null, 'paquet', 'Carton de 30', 30, 1500, 2],
            ['Compote pomme', 100, 0, null, 'gourde', 'Pack de 12', 12, 720, 3],
            ['Jus d’orange 33 cl', 150, 0, 33, 'bouteille', 'Pack de 12', 12, 960, 2],
            ['Eau 50 cl', 70, 0, 50, 'bouteille', 'Pack de 24', 24, 720, 2],
            ['Bière blonde 33 cl', 180, 50, 33, 'bouteille', 'Caisse de 24', 24, 2400, 2],
        ];

        $articles = [];
        $lignesReception = [];
        foreach ($avecCode as $i => [$nom, $prix, $degre, $volume, $unite, $paquet, $unites, $prixPaquet, $nombre]) {
            $article = $stock->enregistrerArticle($bar, $gestionnaire, ['nom' => $nom, 'unite' => $unite, 'seuil_alerte' => 8]);
            $stock->definirCode($article->conditionnements()->first(), $this->ean(sprintf('2000002%05d', $i * 2 + 1)));
            $carton = $stock->ajouterConditionnement($article, $paquet, $unites, $this->ean(sprintf('2000002%05d', $i * 2 + 2)));

            [$produit] = $consos->enregistrer($bar, $gestionnaire, ['nom' => $nom, 'prix_centimes' => $prix, 'degre_dixiemes' => $degre, 'volume_cl' => $volume]);
            $consos->definirComposition($produit, [$article->id => 1], $gestionnaire);

            $articles[] = $article;
            $lignesReception[] = ['conditionnement_id' => $carton->id, 'nombre' => $nombre, 'prix_centimes' => $prixPaquet * $nombre, 'saisie' => 'scan'];
        }

        // --- Articles sans code-barres : on imprime leur code (page « Codes à imprimer »)
        foreach ([['Pomme', 50], ['Banane', 50], ['Cookie maison', 100]] as [$nom, $prix]) {
            $consos->enregistrer($bar, $gestionnaire, ['nom' => $nom, 'prix_centimes' => $prix]);
        }

        // --- La vie du micromarché sur quatre semaines ------------------------------
        $acheteurs = $pgs->skip(50)->take(40)->values();
        $this->journeeDe(28, fn () => $stock->recevoir($bar, $gestionnaire, $lignesReception, 'Grossiste (fictif)', now()->toDateString()));

        for ($jour = 27; $jour >= 0; $jour--) {
            if ($jour === 14) {
                $this->journeeDe($jour, fn () => $this->inventaire($stock, $bar, $gestionnaire, $articles, 0.04));
            }
            if ($jour === 10) {
                $this->journeeDe($jour, fn () => $stock->recevoir($bar, $gestionnaire, $lignesReception, 'Grossiste (fictif)', now()->toDateString()));
            }
            if ($jour === 1) {
                $this->journeeDe($jour, fn () => $this->inventaire($stock, $bar, $gestionnaire, $articles, 0.22));
            }

            $this->journeeDe($jour, function () use ($acheteurs, $bar, $micromarche, $jour) {
                for ($k = 0; $k < ($jour === 0 ? 3 : fake()->numberBetween(1, 4)); $k++) {
                    $produits = $micromarche->produits($bar);
                    $panier = $produits->random(fake()->numberBetween(1, 3))
                        ->map(fn ($p) => ['id' => $p->id, 'qte' => fake()->numberBetween(1, 2)])->values()->all();
                    try {
                        $micromarche->acheter($acheteurs->random(), $panier, (string) Str::uuid());
                    } catch (AchatRefuse) {
                        // Découvert atteint, compte sans alcool… : le micromarché aurait refusé, on passe.
                    }
                }
            });
        }
    }

    /** Exécute $action « ce jour-là », en fin d'après-midi. */
    private function journeeDe(int $joursAvant, callable $action): void
    {
        Carbon::setTestNow(now()->subDays($joursAvant)->setTime(fake()->numberBetween(12, 19), fake()->numberBetween(0, 59)));
        try {
            $action();
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * Un inventaire où une part des articles manque (oublis ou vols) :
     * $part du stock théorique de chaque article, arrondie.
     *
     * @param  list<ArticleStock>  $articles
     */
    private function inventaire(Stock $stock, Pians $bar, Pg $auteur, array $articles, float $part): void
    {
        $comptes = [];
        foreach ($articles as $article) {
            $theorique = $stock->quantite($article);
            $comptes[$article->id] = max(0, $theorique - (int) round($theorique * $part));
        }
        $stock->inventorier($bar, $auteur, $comptes, Saisie::Scan);
    }

    /** Complète 12 chiffres avec la clé de contrôle d'un EAN-13 (la caméra la vérifie). */
    private function ean(string $douze): string
    {
        $somme = 0;
        foreach (str_split($douze) as $i => $chiffre) {
            $somme += (int) $chiffre * ($i % 2 === 0 ? 1 : 3);
        }

        return $douze.((10 - $somme % 10) % 10);
    }
}
