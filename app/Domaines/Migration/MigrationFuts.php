<?php

namespace App\Domaines\Migration;

use App\Domaines\Caisse\Produit;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Stock\ArticleStock;
use App\Domaines\Stock\Conditionnement;
use App\Domaines\Stock\MouvementStock;
use App\Domaines\Stock\Saisie;
use App\Domaines\Stock\TypeMouvementStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reprise de l'ancienne appli des fûts du foy's (buqueurfoysv5), une seule fois.
 *
 * Ce qui est repris, pour le bar choisi :
 * - chaque type de fût (`fut_liste`) → un article de stock « fût », avec son
 *   volume (lu dans la désignation : « 30 L », « 20L »… sinon le volume par
 *   défaut donné à la commande, sinon laissé vide et signalé) ;
 * - le stock actuel, calculé comme l'ancienne appli (dernier inventaire
 *   + mouvements depuis, moins les percussions depuis) → un mouvement
 *   d'inventaire « stock repris » ;
 * - la couleur : sur la conso du bar qui porte le même nom que le fût (si elle
 *   n'en a pas), avec le lien conso → fût (percussion et pintes).
 *
 * Ce qui n'est PAS repris : l'historique des percussions et des mouvements
 * (le stock part d'un seul mouvement), les types techniques « Vide » et « Rien ».
 */
class MigrationFuts
{
    /** Connexion vers l'ancienne base des fûts, lue seulement. */
    public const CONNEXION = 'buqueur_foys';

    public function reprendre(Pians $bar, ?int $volumeParDefautCl, RapportMigration $rapport, ?int $auteurPgId): void
    {
        $ancienne = DB::connection(self::CONNEXION);
        $schema = Schema::connection(self::CONNEXION);

        if (! $schema->hasTable('fut_liste')) {
            throw new \RuntimeException('La base des fûts du foy’s n’a pas de table fut_liste (connexion « '.self::CONNEXION.' »).');
        }

        $avecActif = $schema->hasColumn('fut_liste', 'actif');
        $avecCouleur = $schema->hasColumn('fut_liste', 'couleur');

        $vus = [];
        foreach ($ancienne->table('fut_liste')->where('id_fut', '>', 0)->orderBy('id_fut')->get() as $fut) {
            if (isset($vus[$fut->id_fut])) {
                continue; // l'ancienne appli prend la première ligne d'un id
            }
            $vus[$fut->id_fut] = true;

            $designation = trim((string) $fut->designation);
            if ($designation === '' || in_array(mb_strtolower($designation), ['vide', 'rien'], true)) {
                $rapport->futsIgnores++;

                continue;
            }

            $nom = mb_substr($designation, 0, 60);
            if (ArticleStock::where('pians_id', $bar->id)->where('nom', $nom)->exists()) {
                $rapport->avertissements[] = 'Fût déjà présent dans le stock du bar, non repris : un type de fût de l’ancienne appli a le même nom qu’un article existant.';

                continue;
            }

            $volume = $this->volumeEnCl($designation) ?? $volumeParDefautCl;
            if ($volume === null) {
                $rapport->futsSansVolume++;
            }

            $article = ArticleStock::create([
                'pians_id' => $bar->id,
                'nom' => $nom,
                'unite' => 'fût',
                'seuil_alerte' => 0,
                'fut_volume_cl' => $volume,
                'actif' => $avecActif ? (int) $fut->actif === 1 : true,
            ]);
            Conditionnement::create(['pians_id' => $bar->id, 'article_id' => $article->id, 'nom' => 'À l’unité', 'unites' => 1]);
            Historique::noter('stock.fut_migre', $article, ['ancien_id' => $fut->id_fut], $auteurPgId);
            $rapport->futsCrees++;

            $stock = $this->stockActuel($ancienne, (int) $fut->id_fut, $rapport);
            if ($stock > 0) {
                MouvementStock::create([
                    'pians_id' => $bar->id,
                    'article_id' => $article->id,
                    'type' => TypeMouvementStock::Inventaire,
                    'quantite' => $stock,
                    'saisie' => Saisie::Main,
                    'motif' => 'Stock repris de l’ancienne appli des fûts',
                    'auteur_pg_id' => $auteurPgId,
                ]);
                $rapport->futsEnStock += $stock;
            }

            $this->reprendreLaCouleur($bar, $article, $avecCouleur ? $fut->couleur : null, $rapport);
        }
    }

    /**
     * Comme l'ancienne appli : stock du dernier inventaire (non annulé) plus
     * les mouvements depuis, moins les percussions depuis. Sans inventaire,
     * l'ancienne appli n'affichait pas de stock : on part de 0.
     */
    private function stockActuel($ancienne, int $idFut, RapportMigration $rapport): int
    {
        $inventaire = $ancienne->table('fut_stock')
            ->where('id_fut', $idFut)->where('type', 'I')
            ->whereRaw("COALESCE(statut, '') NOT LIKE 'Annulée%'")
            ->max('jour');

        if ($inventaire === null) {
            $rapport->futsSansInventaire++;

            return 0;
        }

        $stock = (int) $ancienne->table('fut_stock')
            ->where('id_fut', $idFut)->where('jour', '>=', $inventaire)
            ->whereRaw("COALESCE(statut, '') NOT LIKE 'Annulée%'")
            ->sum('quantite');

        $percussions = $ancienne->table('fut_percussion')
            ->where('quoi', $idFut)->whereNull('statut')->where('quand', '>=', $inventaire)
            ->count();

        $stock -= $percussions;
        if ($stock < 0) {
            $rapport->futsStockNegatif++;

            return 0;
        }

        return $stock;
    }

    /** « Kro 30L », « Blonde 20 l », « Brune 25 litres » → centilitres. */
    private function volumeEnCl(string $designation): ?int
    {
        if (! preg_match('/(\d+(?:[.,]\d+)?)\s*(?:l|litres?)\b/iu', $designation, $m)) {
            return null;
        }

        $cl = (int) round((float) str_replace(',', '.', $m[1]) * 100);

        return $cl >= 1 && $cl <= 20000 ? $cl : null;
    }

    /** La conso du bar qui porte le nom du fût reçoit sa couleur et son lien vers le fût. */
    private function reprendreLaCouleur(Pians $bar, ArticleStock $article, ?string $couleur, RapportMigration $rapport): void
    {
        $couleur = $couleur !== null ? trim($couleur) : null;
        $couleurValide = $couleur !== null && preg_match('/^#[0-9a-fA-F]{6}$/', $couleur) === 1;
        if ($couleur !== null && $couleur !== '' && ! $couleurValide) {
            $rapport->couleursIgnorees++;
        }

        $produits = Produit::where('pians_id', $bar->id)
            ->whereRaw('LOWER(TRIM(nom)) = ?', [mb_strtolower(trim($article->nom))])
            ->get();

        foreach ($produits as $produit) {
            $modifs = [];
            if ($couleurValide && blank($produit->couleur)) {
                $modifs['couleur'] = strtolower($couleur);
                $rapport->couleursReprises++;
            }
            if ($article->fut_volume_cl !== null && $produit->fut_article_id === null) {
                $modifs['fut_article_id'] = $article->id;
                $rapport->consosLieesAuxFuts++;
            }
            if ($modifs !== []) {
                $produit->update($modifs);
            }
        }
    }
}
