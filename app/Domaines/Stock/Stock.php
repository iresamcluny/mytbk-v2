<?php

namespace App\Domaines\Stock;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Caisse\Produit;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use Illuminate\Database\Eloquent\Collection as Modeles;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Le stock d'un bar (§ 5 bis) : réception (par scan ou à la main), décompte
 * à la vente, inventaire, casse et pertes, alertes, liste de courses, valeur
 * et marge.
 *
 * Toutes les écritures passent par ce service. Le journal de stock ne se
 * modifie jamais : une erreur se corrige avec annuler(), qui écrit le
 * mouvement inverse.
 */
class Stock
{
    /** Au-delà : un code-barres scanné dans la mauvaise case, pas une quantité. */
    public const QUANTITE_MAX = 100_000;

    // --- Lecture -----------------------------------------------------------

    /** Le stock théorique : la somme des mouvements. */
    public function quantite(ArticleStock $article): int
    {
        return (int) MouvementStock::where('article_id', $article->id)->sum('quantite');
    }

    /**
     * Les stocks de tous les articles d'un bar, en une requête.
     *
     * @return array<int, int> id de l'article => quantité
     */
    public function quantites(Pians $bar): array
    {
        return $this->quantitesDesBars([$bar->id]);
    }

    /**
     * @param  list<int>  $piansIds
     * @return array<int, int> id de l'article => quantité
     */
    private function quantitesDesBars(array $piansIds): array
    {
        return MouvementStock::whereIn('pians_id', $piansIds)
            ->groupBy('article_id')
            ->selectRaw('article_id, SUM(quantite) as total')
            ->pluck('total', 'article_id')
            ->map(fn ($t) => (int) $t)
            ->all();
    }

    /**
     * Prix d'achat moyen d'un article, en centimes (arrondi), d'après toutes
     * ses réceptions encore valables. Null si jamais reçu avec un prix.
     */
    public function prixAchatMoyen(ArticleStock $article): ?int
    {
        return $this->prixAchatMoyens($article->pians_id, [$article->id])[$article->id] ?? null;
    }

    /**
     * @param  int|list<int>  $piansId  un bar, ou plusieurs
     * @return array<int, int> id de l'article => prix d'achat moyen en centimes
     */
    public function prixAchatMoyens(int|array $piansId, ?array $articleIds = null): array
    {
        return array_map(fn (array $a) => (int) round($a['valeur'] / $a['quantite']), $this->achats($piansId, $articleIds));
    }

    /**
     * Ce qui a été payé et reçu pour chaque article. La valeur du
     * stock se calcule sur ces totaux, pas sur le prix moyen arrondi au centime :
     * une feuille à 0,7 centime compterait pour 1.
     *
     * @param  int|list<int>  $piansId
     * @return array<int, array{valeur: int, quantite: int}>
     */
    private function achats(int|array $piansId, ?array $articleIds = null): array
    {
        return MouvementStock::whereIn('pians_id', (array) $piansId)
            ->where('type', TypeMouvementStock::Reception)
            ->whereNotNull('valeur_achat_centimes')
            ->where('quantite', '>', 0)
            ->nonAnnules()
            ->when($articleIds !== null, fn ($q) => $q->whereIn('article_id', $articleIds))
            ->groupBy('article_id')
            ->selectRaw('article_id, SUM(valeur_achat_centimes) as valeur, SUM(quantite) as qte')
            ->get()
            ->mapWithKeys(fn ($l) => [$l->article_id => ['valeur' => (int) $l->valeur, 'quantite' => (int) $l->qte]])
            ->all();
    }

    /**
     * L'état du stock d'un bar : chaque article, sa quantité, son prix
     * d'achat moyen, sa valeur et s'il est sous le seuil.
     *
     * @return Collection<int, array{article: ArticleStock, quantite: int, prixAchat: ?int, valeur: int, alerte: bool}>
     */
    public function etat(Pians $bar): Collection
    {
        return $this->etatDesBars([$bar->id]);
    }

    /**
     * Le même état pour plusieurs bars à la fois, avec le même nombre de
     * requêtes que pour un seul (le bar de chaque ligne : article->pians_id).
     *
     * @param  list<int>  $piansIds
     * @return Collection<int, array{article: ArticleStock, quantite: int, prixAchat: ?int, valeur: int, alerte: bool}>
     */
    public function etatDesBars(array $piansIds): Collection
    {
        $quantites = $this->quantitesDesBars($piansIds);
        $achats = $this->achats($piansIds);

        return ArticleStock::whereIn('pians_id', $piansIds)
            ->where('actif', true)
            ->with('conditionnements')
            ->orderBy('nom')
            ->get()
            ->map(function (ArticleStock $a) use ($quantites, $achats) {
                $quantite = $quantites[$a->id] ?? 0;
                $achat = $achats[$a->id] ?? null;

                return [
                    'article' => $a,
                    'quantite' => $quantite,
                    'prixAchat' => $achat ? $this->valoriser(1, $achat) : null,
                    'valeur' => $achat ? $this->valoriser(max(0, $quantite), $achat) : 0,
                    'alerte' => $a->seuil_alerte > 0 && $quantite <= $a->seuil_alerte,
                ];
            });
    }

    /**
     * Ce que valent N articles au prix d'achat moyen, arrondi une seule fois.
     *
     * @param  array{valeur: int, quantite: int}  $achat
     */
    private function valoriser(int $quantite, array $achat): int
    {
        return (int) round($quantite * $achat['valeur'] / $achat['quantite']);
    }

    /**
     * La liste de courses : les articles au seuil ou en dessous, avec ce
     * qu'il manque pour revenir au double du seuil, arrondi au plus grand
     * conditionnement qui ne dépasse pas ce besoin.
     *
     * $etat : l'état du bar s'il est déjà lu (résultat de etat()).
     *
     * @return Collection<int, array{article: ArticleStock, quantite: int, manque: int, conseil: string}>
     */
    public function listeDeCourses(Pians $bar, ?Collection $etat = null): Collection
    {
        return ($etat ?? $this->etat($bar))
            ->filter(fn ($l) => $l['alerte'])
            ->map(function ($l) {
                $article = $l['article'];
                $manque = max(1, 2 * $article->seuil_alerte - $l['quantite']);
                $conditionnement = $article->conditionnements->where('unites', '<=', $manque)->sortByDesc('unites')->first()
                    ?? $article->conditionnements->sortBy('unites')->first();

                $conseil = $conditionnement && $conditionnement->unites > 1
                    ? (int) ceil($manque / $conditionnement->unites).' × '.$conditionnement->nom
                    : $manque.' '.$article->unite;

                return $l + ['manque' => $manque, 'conseil' => $conseil];
            })
            ->values();
    }

    /**
     * Le coût d'une conso (somme des articles qu'elle consomme, au prix
     * d'achat moyen) et sa marge. Null si un article n'a pas de prix.
     *
     * @return array{cout: int, marge: int}|null
     */
    public function marge(Produit $produit): ?array
    {
        return $this->marges($produit->pians_id, new Modeles([$produit->load('articles')]))[$produit->id];
    }

    /**
     * Le coût et la marge de plusieurs consos d'un même bar, en deux requêtes
     * (voir marge).
     *
     * @param  Modeles<int, Produit>  $produits
     * @return array<int, array{cout: int, marge: int}|null> id de la conso => coût et marge
     */
    public function marges(int $piansId, Modeles $produits): array
    {
        $produits->loadMissing('articles');
        $prix = $this->prixAchatMoyens($piansId);

        $marges = [];
        foreach ($produits as $produit) {
            $sansPrix = $produit->articles->contains(fn (ArticleStock $a) => ! isset($prix[$a->id]));
            if ($produit->articles->isEmpty() || $sansPrix) {
                $marges[$produit->id] = null;

                continue;
            }
            $cout = $produit->articles->sum(fn (ArticleStock $a) => $prix[$a->id] * (int) $a->pivot->quantite);
            $marges[$produit->id] = ['cout' => $cout, 'marge' => $produit->prix_centimes - $cout];
        }

        return $marges;
    }

    /** Le conditionnement de ce code-barres pour ce bar, ou null (code inconnu). */
    public function parCode(Pians $bar, string $code): ?Conditionnement
    {
        $code = preg_replace('/\D/', '', $code);

        return $code === '' ? null : Conditionnement::where('pians_id', $bar->id)->where('ean', $code)->with('article')->first();
    }

    // --- Écriture -----------------------------------------------------------

    /**
     * Enregistre une livraison : un bon et une ligne par article.
     *
     * @param  list<array{conditionnement_id: int, nombre: int, prix_centimes?: ?int, saisie?: string}>  $lignes
     *                                                                                                            nombre : combien de conditionnements ; prix_centimes : prix payé pour la ligne entière
     *
     * @throws StockRefuse
     */
    public function recevoir(Pians $bar, Pg $auteur, array $lignes, ?string $fournisseur = null, ?string $recuLe = null): BonReception
    {
        $lignes = array_values(array_filter($lignes, fn ($l) => (int) ($l['nombre'] ?? 0) > 0));
        if ($lignes === []) {
            throw new StockRefuse('Le bon est vide : scanne ou ajoute au moins un article.');
        }
        foreach ($lignes as $l) {
            $this->verifierQuantite((int) $l['nombre']);
        }

        $conditionnements = Conditionnement::where('pians_id', $bar->id)
            ->whereKey(array_column($lignes, 'conditionnement_id'))
            ->get()
            ->keyBy('id');

        return DB::transaction(function () use ($bar, $auteur, $lignes, $fournisseur, $recuLe, $conditionnements) {
            $bon = BonReception::create([
                'pians_id' => $bar->id,
                'fournisseur' => trim((string) $fournisseur) ?: null,
                'recu_le' => $recuLe ?: Horloge::aujourdhui(),
                'auteur_pg_id' => $auteur->id,
            ]);

            foreach ($lignes as $ligne) {
                $c = $conditionnements[$ligne['conditionnement_id']] ?? throw new StockRefuse('Un article du bon n’est pas de ce bar.');
                $prix = isset($ligne['prix_centimes']) ? max(0, (int) $ligne['prix_centimes']) : null;

                MouvementStock::create([
                    'pians_id' => $bar->id,
                    'article_id' => $c->article_id,
                    'type' => TypeMouvementStock::Reception,
                    'quantite' => (int) $ligne['nombre'] * $c->unites,
                    'valeur_achat_centimes' => $prix,
                    'saisie' => Saisie::tryFrom($ligne['saisie'] ?? '') ?? Saisie::Main,
                    'bon_id' => $bon->id,
                    'auteur_pg_id' => $auteur->id,
                ]);
            }

            // Un article « plus suivi » qu'on reçoit à nouveau revient dans l'état et l'inventaire.
            foreach (ArticleStock::whereKey($conditionnements->pluck('article_id'))->where('actif', false)->get() as $article) {
                $article->update(['actif' => true]);
                Historique::noter('stock.article_modifie', $article, ['actif' => true], $auteur->id);
            }

            return $bon;
        });
    }

    /** @throws StockRefuse */
    private function verifierQuantite(int $quantite): void
    {
        if ($quantite > self::QUANTITE_MAX) {
            throw new StockRefuse('Quantité trop grande : tu as peut-être scanné un code-barres dans la case du nombre.');
        }
    }

    /**
     * Les ventes (moins les retours) de chaque article depuis qu'il a été
     * compté : elles ne sont pas un écart, l'étagère a changé après le comptage.
     *
     * @param  array<int, int>  $reperes  id de l'article => dernier mouvement de stock au moment du comptage
     * @return array<int, int> id de l'article => quantité vendue (positive)
     */
    public function vendusDepuisLeComptage(Pians $bar, array $reperes): array
    {
        if ($reperes === []) {
            return [];
        }

        $vendus = [];
        $ventes = MouvementStock::where('pians_id', $bar->id)->whereIn('article_id', array_keys($reperes))
            ->whereIn('type', [TypeMouvementStock::Vente, TypeMouvementStock::RetourVente])
            ->where('id', '>', min($reperes))
            ->get(['id', 'article_id', 'quantite']);
        foreach ($ventes as $v) {
            if ($v->id > $reperes[$v->article_id]) {
                $vendus[$v->article_id] = ($vendus[$v->article_id] ?? 0) - $v->quantite;
            }
        }

        return $vendus;
    }

    /** Où en est le journal du stock du bar : à garder quand on compte un article (voir vendusDepuisLeComptage). */
    public function repere(Pians $bar): int
    {
        return (int) MouvementStock::where('pians_id', $bar->id)->max('id');
    }

    /**
     * Inventaire : on compte le stock réel. Pour chaque article compté, un
     * mouvement d'écart (compté − théorique) s'il y en a un.
     *
     * @param  array<int, int|string|null>  $comptes  id de l'article => quantité comptée (vide = pas compté)
     * @param  array<int, int>  $reperes  id de l'article => repère du journal quand il a été compté (voir repere) ; sans repère : compté à l'instant
     * @return Inventaire avec ses écarts
     *
     * @throws StockRefuse
     */
    public function inventorier(Pians $bar, Pg $auteur, array $comptes, Saisie $saisie = Saisie::Main, array $reperes = []): Inventaire
    {
        $comptes = array_filter($comptes, fn ($v) => $v !== null && $v !== '' && is_numeric($v));
        if ($comptes === []) {
            throw new StockRefuse('Compte au moins un article.');
        }
        foreach ($comptes as $compte) {
            $this->verifierQuantite((int) $compte);
        }

        $articles = ArticleStock::where('pians_id', $bar->id)->whereKey(array_keys($comptes))->get();

        return DB::transaction(function () use ($bar, $auteur, $comptes, $articles, $saisie, $reperes) {
            // Deux inventaires du même bar passent l'un après l'autre : le second voit les écarts du premier.
            Pians::whereKey($bar->id)->lockForUpdate()->first();

            $inventaire = Inventaire::create(['pians_id' => $bar->id, 'auteur_pg_id' => $auteur->id]);
            $theoriques = $this->quantites($bar);
            $vendus = $this->vendusDepuisLeComptage($bar, array_intersect_key($reperes, $comptes));

            foreach ($articles as $article) {
                $ecart = max(0, (int) $comptes[$article->id]) - ($theoriques[$article->id] ?? 0) - ($vendus[$article->id] ?? 0);
                if ($ecart !== 0) {
                    MouvementStock::create([
                        'pians_id' => $bar->id,
                        'article_id' => $article->id,
                        'type' => TypeMouvementStock::Inventaire,
                        'quantite' => $ecart,
                        'saisie' => $saisie,
                        'inventaire_id' => $inventaire->id,
                        'auteur_pg_id' => $auteur->id,
                    ]);
                }
            }

            Historique::noter('stock.inventaire', $inventaire, ['articles_comptes' => count($comptes)], $auteur->id);

            return $inventaire;
        });
    }

    /** Casse ou perte, toujours avec un motif. @throws StockRefuse */
    public function perte(ArticleStock $article, int $quantite, string $motif, Pg $auteur): MouvementStock
    {
        $motif = trim($motif);
        if ($quantite <= 0) {
            throw new StockRefuse('Indique combien d’articles sont perdus.');
        }
        $this->verifierQuantite($quantite);
        if ($motif === '') {
            throw new StockRefuse('Indique un motif (casse, périmé, renversé…).');
        }

        return MouvementStock::create([
            'pians_id' => $article->pians_id,
            'article_id' => $article->id,
            'type' => TypeMouvementStock::Perte,
            'quantite' => -$quantite,
            'saisie' => Saisie::Main,
            'motif' => $motif,
            'auteur_pg_id' => $auteur->id,
        ]);
    }

    /**
     * Percussion : un fût est mis en perce sur une tireuse. Les pintes ne
     * consomment rien à la vente, c'est donc ici que le fût sort du stock
     * (§ 5 bis). La tireuse est facultative. @throws StockRefuse
     */
    public function percuter(ArticleStock $article, Pg $auteur, ?string $tireuse = null, ?string $motif = null): MouvementStock
    {
        if (! $article->refresh()->actif) {
            throw new StockRefuse('Cet article n’est plus suivi.');
        }
        if ($this->quantite($article) < 1) {
            throw new StockRefuse("Il n’y a plus de « {$article->nom} » en stock : fais d’abord la réception ou l’inventaire.");
        }

        $mouvement = MouvementStock::create([
            'pians_id' => $article->pians_id,
            'article_id' => $article->id,
            'type' => TypeMouvementStock::Percussion,
            'quantite' => -1,
            'saisie' => Saisie::Main,
            'motif' => ($tireuse = trim((string) $tireuse)) !== '' ? 'Tireuse : '.mb_substr($tireuse, 0, 60) : ($motif ?: null),
            'auteur_pg_id' => $auteur->id,
        ]);

        Historique::noter('stock.fut_percute', $article, ['tireuse' => $tireuse ?: null], $auteur->id);

        return $mouvement;
    }

    /**
     * Déclare vide le fût en perce (il l'est en vrai avant que l'écran le
     * dise, ou il est fini). Option : percuter tout de suite le suivant.
     * Le fût n'est pas décompté une seconde fois (il l'a été à sa percussion) ;
     * ce qui restait en théorie devient l'écart des stats. @throws StockRefuse
     */
    public function viderFut(ArticleStock $article, Pg $auteur, bool $percuterLeSuivant = false): MouvementStock
    {
        if ($article->fut_volume_cl === null || ! app(Futs::class)->enPerce($article)) {
            throw new StockRefuse("Aucun fût de « {$article->nom} » n’est en perce.");
        }

        return DB::transaction(function () use ($article, $auteur, $percuterLeSuivant) {
            $mouvement = MouvementStock::create([
                'pians_id' => $article->pians_id,
                'article_id' => $article->id,
                'type' => TypeMouvementStock::FutVide,
                'quantite' => 0,
                'saisie' => Saisie::Main,
                'motif' => 'Fût déclaré vide',
                'auteur_pg_id' => $auteur->id,
            ]);
            Historique::noter('stock.fut_vide', $article, ['percute_le_suivant' => $percuterLeSuivant], $auteur->id);

            if ($percuterLeSuivant) {
                $this->percuter($article, $auteur, null, 'Fût suivant percuté');
            }

            return $mouvement;
        });
    }

    /**
     * Corrige une erreur de saisie (mauvaise quantité reçue, mauvais
     * article…) par le mouvement inverse. Les ventes se corrigent en
     * annulant le buquage, pas ici. @throws StockRefuse
     */
    public function annuler(MouvementStock $mouvement, Pg $auteur, ?string $motif = null): MouvementStock
    {
        if (in_array($mouvement->type, [TypeMouvementStock::Vente, TypeMouvementStock::RetourVente, TypeMouvementStock::Annulation], true)) {
            throw new StockRefuse('Une vente se corrige en annulant le buquage, depuis la caisse.');
        }
        if ($mouvement->estAnnule()) {
            throw new StockRefuse('Ce mouvement est déjà annulé.');
        }

        $annulation = MouvementStock::create([
            'pians_id' => $mouvement->pians_id,
            'article_id' => $mouvement->article_id,
            'type' => TypeMouvementStock::Annulation,
            'quantite' => -$mouvement->quantite,
            'saisie' => Saisie::Main,
            'annule_mouvement_stock_id' => $mouvement->id,
            'motif' => trim((string) $motif) ?: null,
            'auteur_pg_id' => $auteur->id,
        ]);

        Historique::noter('stock.mouvement_annule', $mouvement->article, [
            'mouvement_stock_id' => $mouvement->id,
            'type' => $mouvement->type->value,
            'quantite' => $mouvement->quantite,
        ], $auteur->id);

        return $annulation;
    }

    /**
     * Annule tout un bon de réception (mauvais bon, livraison saisie deux
     * fois) : chaque ligne encore valable reçoit son mouvement inverse.
     *
     * @return int le nombre de lignes annulées
     */
    public function annulerBon(BonReception $bon, Pg $auteur): int
    {
        return $this->annulerTout($bon->lignes()->get(), $auteur, 'Bon de réception n° '.$bon->id.' annulé');
    }

    /** Annule un inventaire validé par erreur. @return int lignes annulées */
    public function annulerInventaire(Inventaire $inventaire, Pg $auteur): int
    {
        return $this->annulerTout($inventaire->ecarts()->get(), $auteur, 'Inventaire n° '.$inventaire->id.' annulé');
    }

    /** @param Collection<int, MouvementStock> $mouvements */
    private function annulerTout(Collection $mouvements, Pg $auteur, string $motif): int
    {
        return DB::transaction(function () use ($mouvements, $auteur, $motif) {
            $n = 0;
            foreach ($mouvements as $m) {
                if (! $m->estAnnule()) {
                    $this->annuler($m, $auteur, $motif);
                    $n++;
                }
            }

            return $n;
        });
    }

    // --- Articles et conditionnements ------------------------------------------------

    /**
     * Crée ou modifie un article de stock.
     *
     * @param  array{nom: string, unite?: ?string, seuil_alerte?: int, fut_volume_cl?: ?int}  $donnees
     *
     * @throws StockRefuse
     */
    public function enregistrerArticle(Pians $bar, Pg $auteur, array $donnees, ?ArticleStock $article = null): ArticleStock
    {
        $nom = trim((string) ($donnees['nom'] ?? ''));
        if ($nom === '' || mb_strlen($nom) > 60) {
            throw new StockRefuse('Donne un nom à l’article (60 caractères au plus).');
        }

        $this->verifierQuantite((int) ($donnees['seuil_alerte'] ?? 0));

        $valeurs = [
            'nom' => $nom,
            'unite' => trim((string) ($donnees['unite'] ?? '')) ?: 'unité',
            'seuil_alerte' => max(0, (int) ($donnees['seuil_alerte'] ?? 0)),
        ];

        if (array_key_exists('fut_volume_cl', $donnees)) {
            $volume = $donnees['fut_volume_cl'];
            if ($volume !== null && ($volume < 1 || $volume > 20000)) {
                throw new StockRefuse('Le volume d’un fût va de 0,01 L à 200 L.');
            }
            $valeurs['fut_volume_cl'] = $volume;
        }

        if ($article) {
            if ($article->pians_id !== $bar->id) {
                throw new StockRefuse('Cet article n’est pas de ce bar.');
            }
            $article->update($valeurs);
            Historique::noter('stock.article_modifie', $article, $valeurs, $auteur->id);

            return $article;
        }

        $article = ArticleStock::create($valeurs + ['pians_id' => $bar->id]);
        Conditionnement::create(['pians_id' => $bar->id, 'article_id' => $article->id, 'nom' => 'À l’unité', 'unites' => 1]);
        Historique::noter('stock.article_cree', $article, $valeurs, $auteur->id);

        return $article;
    }

    /** @throws StockRefuse */
    public function ajouterConditionnement(ArticleStock $article, string $nom, int $unites, ?string $ean): Conditionnement
    {
        $nom = trim($nom);
        $ean = $ean !== null ? (preg_replace('/\D/', '', $ean) ?: null) : null;

        if ($nom === '' || $unites < 1 || $unites > 1000) {
            throw new StockRefuse('Donne un nom (pack de 6, caisse de 24…) et un nombre d’articles entre 1 et 1000.');
        }
        $this->verifierCode($ean);
        if ($ean && ($deja = $this->parCode($article->pians, $ean))) {
            throw new StockRefuse("Ce code-barres est déjà celui de « {$deja->article->nom} » ({$deja->nom}).");
        }

        return Conditionnement::create([
            'pians_id' => $article->pians_id,
            'article_id' => $article->id,
            'nom' => $nom,
            'unites' => $unites,
            'ean' => $ean,
        ]);
    }

    /** La colonne tient 20 chiffres ; un code plus long (étiquette de palette) n'identifie pas un article. @throws StockRefuse */
    private function verifierCode(?string $ean): void
    {
        if (strlen((string) $ean) > 20) {
            throw new StockRefuse('Ce code est trop long pour un code-barres d’article (20 chiffres au plus) : scanne celui de l’article ou de la caisse.');
        }
    }

    /** Donne un code-barres à un conditionnement existant (souvent « à l'unité »). @throws StockRefuse */
    public function definirCode(Conditionnement $conditionnement, ?string $ean): void
    {
        $ean = $ean !== null ? (preg_replace('/\D/', '', $ean) ?: null) : null;
        $this->verifierCode($ean);
        $deja = $ean ? $this->parCode($conditionnement->article->pians, $ean) : null;

        if ($deja && $deja->id !== $conditionnement->id) {
            throw new StockRefuse("Ce code-barres est déjà celui de « {$deja->article->nom} » ({$deja->nom}).");
        }

        $conditionnement->update(['ean' => $ean]);
    }

    // --- Lien avec la caisse ----------------------------------------------------

    /**
     * Décompte les articles d'un buquage. Appelé par la caisse juste après
     * le journal comptable ; sans effet si c'est déjà fait (double envoi).
     */
    public function decompterVente(Mouvement $buquage): void
    {
        $quantites = [];
        $lignes = $buquage->lignes()->whereNotNull('produit_id')->get();
        $compositions = DB::table('produit_articles')->whereIn('produit_id', $lignes->pluck('produit_id'))->get()->groupBy('produit_id');

        foreach ($lignes as $ligne) {
            foreach ($compositions[$ligne->produit_id] ?? [] as $c) {
                $quantites[$c->article_id] = ($quantites[$c->article_id] ?? 0) + $ligne->quantite * $c->quantite;
            }
        }

        foreach ($quantites as $articleId => $quantite) {
            $this->ecrireLigneDeVente($buquage, $articleId, TypeMouvementStock::Vente, -$quantite);
        }
    }

    /**
     * Remet en stock ce que ce buquage en avait sorti, d'après ses propres
     * mouvements : la composition de la conso a pu changer depuis la vente.
     */
    public function remettreVente(Mouvement $buquage): void
    {
        $ventes = MouvementStock::where('entite', $buquage->entite->value)->where('buquage_id', $buquage->id)
            ->where('type', TypeMouvementStock::Vente)->get();

        foreach ($ventes as $vente) {
            $this->ecrireLigneDeVente($buquage, $vente->article_id, TypeMouvementStock::RetourVente, -$vente->quantite);
        }
    }

    private function ecrireLigneDeVente(Mouvement $buquage, int $articleId, TypeMouvementStock $type, int $quantite): void
    {
        MouvementStock::firstOrCreate([
            'entite' => $buquage->entite->value,
            'buquage_id' => $buquage->id,
            'article_id' => $articleId,
            'type' => $type,
        ], [
            'pians_id' => $buquage->pians_id,
            'quantite' => $quantite,
            'saisie' => Saisie::Auto,
            'auteur_pg_id' => $buquage->operateur_pg_id,
        ]);
    }
}
