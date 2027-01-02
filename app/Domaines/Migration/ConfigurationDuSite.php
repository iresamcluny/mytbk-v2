<?php

namespace App\Domaines\Migration;

use App\Domaines\Historique\Historique;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Copie la CONFIGURATION d'un site vers un autre (le test vers la prod), après
 * la reprise de l'ancien Buqueur : réglages, pian's, consos et prix, articles de
 * stock, repro, e-boutique, options de commande, amphis, rôles et leurs membres.
 *
 * Jamais de compte, de solde, de mouvement, de stock compté ni de caisse.
 * Les membres d'un rôle sont retrouvés par leur numéro dans l'ancien Buqueur :
 * les comptes créés sur le test (dont les comptes de démo) ne passent pas.
 *
 * On peut relancer l'import : une ligne déjà là (même nom au même endroit) est
 * mise à jour, rien n'est supprimé.
 */
class ConfigurationDuSite
{
    private const VERSION = 1;

    /** Réglages propres à un serveur, à ressaisir : secrets chiffrés et paiement en ligne. */
    private const PREFIXES_A_RESSAISIR = ['helloasso.'];

    /**
     * Tables recopiées, dans l'ordre : [clé naturelle, références (colonne => table), colonnes jamais copiées].
     * Une référence vers « pg » est laissée vide.
     */
    private const TABLES = [
        'pians' => [['slug'], [], []],
        'roles' => [['slug'], ['pians_id' => 'pians'], []],
        'niveaux' => [['role_id', 'nom'], ['role_id' => 'roles'], ['expire_le', 'rappel_le', 'rappel_repetition']],
        'groupes_produits' => [['pians_id', 'parent_id', 'nom'], ['pians_id' => 'pians', 'parent_id' => 'groupes_produits'], []],
        'groupes_prix' => [['pians_id', 'nom'], ['pians_id' => 'pians'], []],
        'articles_stock' => [['pians_id', 'nom'], ['pians_id' => 'pians'], []],
        'conditionnements' => [['article_id', 'nom'], ['pians_id' => 'pians', 'article_id' => 'articles_stock'], []],
        'produits' => [['pians_id', 'groupe_id', 'nom'], ['pians_id' => 'pians', 'groupe_id' => 'groupes_produits', 'groupe_prix_id' => 'groupes_prix', 'fut_article_id' => 'articles_stock'], []],
        'produit_articles' => [['produit_id', 'article_id'], ['produit_id' => 'produits', 'article_id' => 'articles_stock'], []],
        'tarifs_repro' => [['pians_id', 'cle'], ['pians_id' => 'pians', 'produit_id' => 'produits'], []],
        'boutique_articles' => [['pians_id', 'nom'], ['pians_id' => 'pians'], ['stock']],
        'commande_services' => [['pians_id'], ['pians_id' => 'pians'], ['jeton_ecran']],
        'commande_options' => [['pians_id', 'groupe', 'nom'], ['pians_id' => 'pians'], ['en_rupture']],
        'amphis' => [['nom'], ['role_id' => 'roles'], []],
    ];

    /** Tables dont une colonne nomme un fichier à copier avec la ligne. */
    private const IMAGES = ['produits' => 'image', 'boutique_articles' => 'image'];

    /** @return array<string, mixed> */
    public function exporter(): array
    {
        $donnees = ['version' => self::VERSION, 'reglages' => [], 'a_ressaisir' => [], 'tables' => [], 'membres' => [], 'fichiers' => []];

        foreach (DB::table('reglages')->orderBy('cle')->pluck('cle') as $cle) {
            if (! isset(config('mytbk.reglages')[$cle])) {
                continue;
            }
            $ressaisir = Reglages::estEnEcritureSeule($cle)
                || array_filter(self::PREFIXES_A_RESSAISIR, fn (string $p) => str_starts_with($cle, $p));
            if ($ressaisir) {
                $donnees['a_ressaisir'][] = $cle;
            } else {
                $donnees['reglages'][$cle] = Reglages::valeur($cle);
            }
        }

        foreach (self::TABLES as $table => [, , $exclues]) {
            $donnees['tables'][$table] = DB::table($table)->orderBy('id')->get()
                ->map(fn (object $l) => array_diff_key((array) $l, array_flip($exclues)))->all();

            if ($colonne = self::IMAGES[$table] ?? null) {
                foreach ($donnees['tables'][$table] as $ligne) {
                    if (($chemin = $ligne[$colonne]) && Storage::disk('local')->exists($chemin)) {
                        $donnees['fichiers'][$chemin] = base64_encode(Storage::disk('local')->get($chemin));
                    }
                }
            }
        }

        $donnees['membres'] = DB::table('membres_role')->join('pg', 'pg.id', '=', 'membres_role.pg_id')
            ->orderBy('membres_role.id')
            ->get(['role_id', 'niveau_id', 'pg.ancien_id'])
            ->map(fn (object $l) => (array) $l)->all();

        return $donnees;
    }

    /**
     * @param  array<string, mixed>  $donnees  ce que exporter() a rendu
     * @param  bool  $essai  vrai = tout est annulé à la fin
     * @return array{creees: array<string, int>, mises_a_jour: array<string, int>, reglages: int, membres: int, membres_sans_compte: int, a_ressaisir: list<string>}
     */
    public function importer(array $donnees, bool $essai): array
    {
        if (($donnees['version'] ?? null) !== self::VERSION) {
            throw new RuntimeException('Ce fichier n’est pas une configuration exportée par cette version du site.');
        }
        if (! DB::table('pg')->whereNotNull('ancien_id')->exists()) {
            throw new RuntimeException('Reprends d’abord l’ancien Buqueur (mytbk:migrer-buqueur) : sans les PG, les rôles resteraient vides.');
        }

        $rapport = ['creees' => [], 'mises_a_jour' => [], 'reglages' => 0, 'membres' => 0, 'membres_sans_compte' => 0, 'a_ressaisir' => $donnees['a_ressaisir']];

        DB::beginTransaction();
        try {
            $ids = [];
            foreach (self::TABLES as $table => [$cle, $references]) {
                $rapport['creees'][$table] = $rapport['mises_a_jour'][$table] = 0;

                foreach ($donnees['tables'][$table] ?? [] as $ligne) {
                    $ancienId = $ligne['id'];
                    unset($ligne['id']);

                    foreach ($references as $colonne => $cible) {
                        if (($ligne[$colonne] ?? null) !== null) {
                            $ligne[$colonne] = $ids[$cible][$ligne[$colonne]]
                                ?? throw new RuntimeException("Fichier incohérent : $table renvoie à une ligne de $cible absente.");
                        }
                    }

                    $existant = $this->trouver($table, $cle, $ligne);
                    if ($existant !== null) {
                        // Le numéro de l'ancien Buqueur vient de la reprise : on le garde.
                        unset($ligne['ancien_id'], $ligne['created_at']);
                        DB::table($table)->where('id', $existant)->update($ligne);
                        $ids[$table][$ancienId] = $existant;
                        $rapport['mises_a_jour'][$table]++;
                    } else {
                        $ids[$table][$ancienId] = DB::table($table)->insertGetId($ligne);
                        $rapport['creees'][$table]++;
                    }
                }
            }

            $pg = DB::table('pg')->whereNotNull('ancien_id')->pluck('id', 'ancien_id');
            foreach ($donnees['membres'] as $membre) {
                $pgId = $membre['ancien_id'] === null ? null : ($pg[$membre['ancien_id']] ?? null);
                if ($pgId === null) {
                    $rapport['membres_sans_compte']++;

                    continue;
                }
                DB::table('membres_role')->updateOrInsert(
                    ['role_id' => $ids['roles'][$membre['role_id']], 'pg_id' => $pgId],
                    ['niveau_id' => $ids['niveaux'][$membre['niveau_id']], 'updated_at' => now(), 'created_at' => now()],
                );
                $rapport['membres']++;
            }

            foreach ($donnees['reglages'] as $cle => $valeur) {
                Reglages::definir($cle, $valeur, null);
                $rapport['reglages']++;
            }

            Historique::noter('migration.configuration', null, ['reglages' => $rapport['reglages'], 'membres' => $rapport['membres']]);
        } catch (\Throwable $erreur) {
            DB::rollBack();
            throw $erreur;
        }

        if ($essai) {
            DB::rollBack();

            return $rapport;
        }

        DB::commit();
        foreach ($donnees['fichiers'] as $chemin => $contenu) {
            // Seuls les dossiers d'images du site : le fichier importé ne choisit pas où écrire.
            if (preg_match('#^(consos|boutique)/[0-9]+/[0-9a-f\-]+\.(webp|png)$#', $chemin)) {
                Storage::disk('local')->put($chemin, base64_decode($contenu));
            }
        }

        return $rapport;
    }

    /**
     * La ligne déjà là qui correspond. Un pian's se reconnaît d'abord à son
     * numéro dans l'ancien Buqueur (son nom a pu changer sur le test).
     *
     * @param  list<string>  $cle
     * @param  array<string, mixed>  $ligne
     */
    private function trouver(string $table, array $cle, array $ligne): ?int
    {
        if ($table === 'pians' && $ligne['ancien_id'] !== null) {
            $id = DB::table($table)->where('ancien_id', $ligne['ancien_id'])->value('id');
            if ($id !== null) {
                return (int) $id;
            }
        }

        $requete = DB::table($table);
        foreach ($cle as $colonne) {
            $requete->where($colonne, $ligne[$colonne]);
        }
        $id = $requete->value('id');

        return $id === null ? null : (int) $id;
    }
}
