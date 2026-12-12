<?php

namespace Database\Seeders;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Caisse\GestionConsos;
use App\Domaines\Caisse\Produit;
use App\Domaines\Pians\Pians;
use App\Domaines\Stock\Stock;
use Illuminate\Database\Seeder;

/**
 * Stock de démonstration (étape 6 bis) : articles, conditionnements,
 * une livraison reçue, et un groupe de prix au zapointe.
 *
 * Les codes-barres commencent par 200 : plage réservée aux codes internes
 * des magasins, ils ne correspondent à aucun vrai produit.
 */
class StockSeeder extends Seeder
{
    /** @param array<string, Pians> $pians */
    public function run(array $pians, Pg $auteur): void
    {
        $stock = app(Stock::class);
        $consos = app(GestionConsos::class);

        // [conso vendue, article, unité, seuil, conditionnement, unités, prix d'achat du conditionnement]
        $articles = [
            ['Brune bouteille', 'Brune 33 cl', 'bouteille', 12, 'Caisse de 24', 24, 2880],
            ['Triple bouteille', 'Triple 33 cl', 'bouteille', 12, 'Caisse de 24', 24, 3360],
            ['IPA bouteille', 'IPA 33 cl', 'bouteille', 12, 'Caisse de 24', 24, 3120],
            ['Blonde sans alcool', 'Blonde sans alcool 33 cl', 'bouteille', 6, 'Pack de 6', 6, 540],
            ['Cola', 'Cola 33 cl', 'canette', 24, 'Pack de 24', 24, 1200],
            ['Limonade', 'Limonade 33 cl', 'bouteille', 12, 'Pack de 12', 12, 780],
            ['Eau pétillante', 'Eau pétillante 50 cl', 'bouteille', 6, 'Pack de 6', 6, 300],
            ['Chips', 'Chips nature', 'paquet', 20, 'Carton de 20', 20, 900],
        ];

        $lignes = [];
        foreach ($articles as $i => [$conso, $nom, $unite, $seuil, $nomCond, $unites, $prix]) {
            $article = $stock->enregistrerArticle($pians['bb'], $auteur, ['nom' => $nom, 'unite' => $unite, 'seuil_alerte' => $seuil]);
            $stock->definirCode($article->conditionnements()->first(), sprintf('2000000%06d', $i * 2 + 1));
            $c = $stock->ajouterConditionnement($article, $nomCond, $unites, sprintf('2000000%06d', $i * 2 + 2));

            $produit = Produit::where('pians_id', $pians['bb']->id)->where('nom', $conso)->firstOrFail();
            $consos->definirComposition($produit, [$article->id => 1], $auteur);

            // Une livraison d'environ 48 articles (un seul carton de chips : à racheter).
            $nombre = $conso === 'Chips' ? 1 : (int) ceil(48 / $unites);
            $lignes[] = ['conditionnement_id' => $c->id, 'nombre' => $nombre, 'prix_centimes' => $prix * $nombre, 'saisie' => 'scan'];
        }

        $stock->recevoir($pians['bb'], $auteur, $lignes, 'Grossiste (fictif)', now()->subDays(21)->toDateString());

        // Foy's : des fûts de plusieurs sortes en même temps. Les pressions et
        // pintes en sortent (volume retiré à chaque vente). Un fût de chaque sorte
        // est en perce, sauf la limonade (à percuter : la caisse le proposera).
        // Le fût de triple n'a presque plus rien (voir DatabaseSeeder).
        $futs = [
            // [article, litres, prix d'un fût (centimes), fûts reçus, en perce ?, consos qui en sortent]
            ['Fût de blonde 30 L', 30, 7500, 3, true, ['Pression du moment', 'Pinte du moment']],
            ['Fût de blanche 30 L', 30, 8100, 2, true, ['Pression blanche', 'Pinte blanche']],
            ['Fût de triple 20 L', 20, 9000, 2, true, ['Pression triple', 'Pinte triple']],
            ['Fût de cidre 20 L', 20, 5200, 2, true, ['Cidre', 'Pinte de cidre']],
            ['Fût de limonade 20 L', 20, 3000, 2, false, ['Limonade pression', 'Limonade pinte']],
        ];
        $lignesFoys = [];
        $aPercuter = [];
        foreach ($futs as $i => [$nom, $litres, $prix, $nombre, $enPerce, $nomsConsos]) {
            $fut = $stock->enregistrerArticle($pians["foy's"], $auteur, ['nom' => $nom, 'unite' => 'fût', 'seuil_alerte' => 1, 'fut_volume_cl' => $litres * 100]);
            $unite = $fut->conditionnements()->first();
            $stock->definirCode($unite, sprintf('2000001%06d', $i + 1));
            $lignesFoys[] = ['conditionnement_id' => $unite->id, 'nombre' => $nombre, 'prix_centimes' => $prix * $nombre, 'saisie' => 'scan'];
            if ($enPerce) {
                $aPercuter[] = $fut;
            }
            foreach ($nomsConsos as $nomConso) {
                $produit = Produit::where('pians_id', $pians["foy's"]->id)->where('nom', $nomConso)->firstOrFail();
                $consos->definirFut($produit, $fut->id, $auteur);
            }
        }
        $stock->recevoir($pians["foy's"], $auteur, $lignesFoys, 'Brasserie (fictive)', now()->subDays(7)->toDateString());
        foreach ($aPercuter as $fut) {
            $stock->percuter($fut, $auteur, 'Tireuse 1');
        }

        // Zapointe : un palier de prix, comme dans l'ancien Buqueur.
        $palier = $consos->creerGroupePrix($pians['zapointe'], $auteur, 'Snacks à 0,80', 80);
        Produit::where('pians_id', $pians['zapointe']->id)->whereIn('nom', ['Barre chocolatée', 'Chips', 'Canette 33 cl'])
            ->update(['groupe_prix_id' => $palier->id]);
    }
}
