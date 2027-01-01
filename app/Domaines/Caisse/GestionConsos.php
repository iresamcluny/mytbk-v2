<?php

namespace App\Domaines\Caisse;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\BuquageLigne;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Repro\TarifRepro;
use App\Domaines\Stock\ArticleStock;
use App\Domaines\Stock\Stock;
use App\Domaines\Stock\StockRefuse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Gestion des consos d'un bar (§ 5 bis, étape 6 bis) : chaque zident ajoute,
 * modifie, masque et range ses consos, ses groupes de tuiles et ses groupes
 * de prix. C'est aussi ici qu'on personnalise les tuiles de la caisse :
 * ordre, couleur, image, raccourci F1 à F12, favori, groupe.
 *
 * Les droits (permission « gérer les consos » sur ce bar) sont vérifiés par
 * l'écran avant d'appeler ce service. Chaque changement est noté dans
 * l'historique.
 */
class GestionConsos
{
    /** Les couleurs proposées pour les tuiles. Une autre couleur reste possible. */
    public const COULEURS = [
        '#d84a4a' => 'Rouge',
        '#e8833a' => 'Orange',
        '#e0b22c' => 'Jaune',
        '#4f9d5d' => 'Vert',
        '#2f9c95' => 'Turquoise',
        '#3b7dd8' => 'Bleu',
        '#7d5cc6' => 'Violet',
        '#c4508f' => 'Rose',
        '#8a6a55' => 'Brun',
        '#7a7a7a' => 'Gris',
    ];

    /** @return list<string> F1 à F12 */
    public static function touches(): array
    {
        return array_map(fn ($i) => 'F'.$i, range(1, 12));
    }

    // --- Consos --------------------------------------------------------------

    /**
     * Crée ou modifie une conso. Renvoie la conso et, s'il y a lieu, un
     * message à montrer (par exemple : « F3 était sur Blanche, elle n'a plus
     * de raccourci »).
     *
     * @param  array{nom: string, prix_centimes: int, groupe_id?: ?int, groupe_prix_id?: ?int, degre_dixiemes?: int, volume_cl?: ?int, mots_cles?: ?string, couleur?: ?string, touche?: ?string, favori?: bool}  $donnees
     * @return array{0: Produit, 1: ?string}
     *
     * @throws ConsoRefusee
     */
    public function enregistrer(Pians $bar, Pg $auteur, array $donnees, ?Produit $produit = null): array
    {
        if ($produit && $produit->pians_id !== $bar->id) {
            throw new ConsoRefusee('Cette conso n’est pas de ce bar.');
        }

        $nom = trim((string) ($donnees['nom'] ?? ''));
        if ($nom === '' || mb_strlen($nom) > 60) {
            throw new ConsoRefusee('Donne un nom à la conso (60 caractères au plus).');
        }

        $groupeId = $this->idDuBar(GroupeProduits::class, $donnees['groupe_id'] ?? null, $bar, 'Ce groupe n’est pas de ce bar.');
        $groupePrixId = $this->idDuBar(GroupePrix::class, $donnees['groupe_prix_id'] ?? null, $bar, 'Ce groupe de prix n’est pas de ce bar.');

        $prix = (int) ($donnees['prix_centimes'] ?? 0);
        if ($groupePrixId) {
            $prix = GroupePrix::find($groupePrixId)->prix_centimes;
        }
        $maximum = (int) Reglages::valeur('caisse.montant_max_centimes');
        if ($prix < 0 || $prix > $maximum) {
            throw new ConsoRefusee('Prix impossible.');
        }

        $degre = max(0, (int) ($donnees['degre_dixiemes'] ?? 0));
        $volume = ($donnees['volume_cl'] ?? null) ? (int) $donnees['volume_cl'] : null;
        if ($degre > 0 && ! $volume) {
            // Le degré et le volume alimentent l'alcoolémie (§ 5 bis).
            throw new ConsoRefusee('Pour une conso alcoolisée, le volume est obligatoire.');
        }
        if ($degre > 700) {
            throw new ConsoRefusee('Degré impossible (70 % au plus).');
        }

        $couleur = $donnees['couleur'] ?? null;
        if ($couleur !== null && $couleur !== '' && ! preg_match('/^#[0-9a-fA-F]{6}$/', $couleur)) {
            throw new ConsoRefusee('Couleur impossible.');
        }

        $touche = ($donnees['touche'] ?? null) ?: null;
        if ($touche !== null && ! in_array($touche, self::touches(), true)) {
            throw new ConsoRefusee('Raccourci impossible : F1 à F12.');
        }

        return DB::transaction(function () use ($bar, $auteur, $produit, $nom, $prix, $groupeId, $groupePrixId, $degre, $volume, $couleur, $touche, $donnees) {
            $avertissement = null;

            // Un raccourci ne sert qu'à une conso : on le reprend à l'ancienne.
            if ($touche) {
                $ancienne = Produit::where('pians_id', $bar->id)->where('touche', $touche)
                    ->when($produit, fn ($q) => $q->whereKeyNot($produit->id))->first();
                if ($ancienne) {
                    $ancienne->update(['touche' => null]);
                    $avertissement = "$touche était sur « {$ancienne->nom} », qui n’a plus de raccourci.";
                }
            }

            $valeurs = [
                'nom' => $nom,
                'prix_centimes' => $prix,
                'groupe_id' => $groupeId,
                'groupe_prix_id' => $groupePrixId,
                'degre_dixiemes' => $degre,
                'volume_cl' => $volume,
                'mots_cles' => trim((string) ($donnees['mots_cles'] ?? '')) ?: null,
                'couleur' => $couleur ?: null,
                'touche' => $touche,
                'favori' => (bool) ($donnees['favori'] ?? false),
            ];

            if ($produit) {
                $avant = $produit->only(array_keys($valeurs));
                $produit->update($valeurs);
                $changes = array_keys(array_diff_assoc(array_map('strval', $valeurs), array_map('strval', $avant)));
                Historique::noter('conso.modifiee', $produit, [
                    'champs' => $changes,
                    'prix_avant' => $avant['prix_centimes'],
                    'prix_apres' => $prix,
                ], $auteur->id);
            } else {
                $produit = Produit::create($valeurs + [
                    'pians_id' => $bar->id,
                    'ordre' => (int) Produit::where('pians_id', $bar->id)->max('ordre') + 1,
                ]);
                Historique::noter('conso.creee', $produit, ['prix' => $prix], $auteur->id);
            }

            return [$produit, $avertissement];
        });
    }

    /**
     * Met une image sur la tuile (le logo d'une bière), la remplace, ou la
     * retire ($fichier = null). L'image est contrôlée et recompressée par
     * ImagesConso ; l'ancien fichier est effacé.
     *
     * @throws ConsoRefusee
     */
    public function changerImage(Produit $produit, ?UploadedFile $fichier, Pg $auteur): void
    {
        $images = app(ImagesConso::class);
        $ancienne = $produit->image;

        if ($fichier === null && $ancienne === null) {
            return;
        }

        $produit->update(['image' => $fichier ? $images->enregistrer($produit, $fichier) : null]);
        $images->supprimerLeFichier($ancienne);
        Historique::noter($fichier ? 'conso.image' : 'conso.image_retiree', $produit, [], $auteur->id);
    }

    /** Masque une conso : elle disparaît de la caisse, son historique reste. */
    public function masquer(Produit $produit, Pg $auteur): void
    {
        $produit->update(['actif' => false, 'touche' => null]);
        Historique::noter('conso.masquee', $produit, [], $auteur->id);
    }

    public function reafficher(Produit $produit, Pg $auteur): void
    {
        $produit->update(['actif' => true]);
        Historique::noter('conso.reaffichee', $produit, [], $auteur->id);
    }

    /**
     * Change la place d'une tuile dans la caisse : −1 = avant, +1 = après.
     * Les places sont renumérotées 1, 2, 3… à chaque fois.
     */
    /** Monte (sens négatif) ou descend d’une place, au clavier. */
    public function deplacer(Produit $produit, int $sens): void
    {
        $i = array_search($produit->id, $this->duMemeGroupe($produit), true);
        if ($i !== false) {
            $this->placer($produit, $i + ($sens < 0 ? -1 : 1));
        }
    }

    /**
     * Met la conso à cette place (0 = en tête) parmi les consos DU MÊME GROUPE
     * (et du même état, en vente ou masquée) : celles que l'écran montre
     * ensemble. Les consos des autres groupes ne bougent pas.
     */
    public function placer(Produit $produit, int $position): void
    {
        $groupe = $this->duMemeGroupe($produit);
        $avant = array_search($produit->id, $groupe, true);
        if ($avant === false) {
            return;
        }

        $position = max(0, min($position, count($groupe) - 1));
        if ($position === $avant) {
            return;
        }

        array_splice($groupe, $avant, 1);
        array_splice($groupe, $position, 0, [$produit->id]);

        // Le nouvel ordre du groupe remplit les places qu'il occupait déjà dans le bar.
        $suivante = 0;
        $liste = [];
        foreach (Produit::where('pians_id', $produit->pians_id)->orderBy('ordre')->orderBy('nom')->pluck('id') as $id) {
            $liste[] = in_array($id, $groupe, true) ? $groupe[$suivante++] : $id;
        }

        DB::transaction(function () use ($liste) {
            foreach ($liste as $place => $id) {
                Produit::whereKey($id)->update(['ordre' => $place + 1]);
            }
        });
    }

    /** @return list<int> les consos du même groupe et du même état, dans l'ordre */
    private function duMemeGroupe(Produit $produit): array
    {
        // (le modèle fraîchement créé n'a pas encore ses valeurs par défaut : on force les types)
        return Produit::where('pians_id', $produit->pians_id)->orderBy('ordre')->orderBy('nom')->get(['id', 'groupe_id', 'actif'])
            ->filter(fn (Produit $p) => (int) $p->groupe_id === (int) $produit->groupe_id && (bool) $p->actif === (bool) ($produit->actif ?? true))
            ->pluck('id')->values()->all();
    }

    /**
     * Ce que la conso consomme dans le stock à chaque vente.
     *
     * @param  array<int, int>  $composition  id de l'article => nombre d'articles (0 = retirer)
     *
     * @throws ConsoRefusee
     */
    public function definirComposition(Produit $produit, array $composition, Pg $auteur): void
    {
        $composition = array_filter(array_map('intval', $composition), fn ($q) => $q > 0);
        $valides = ArticleStock::where('pians_id', $produit->pians_id)->whereKey(array_keys($composition))->pluck('id')->all();

        if (count($valides) !== count($composition)) {
            throw new ConsoRefusee('Un article de stock n’est pas de ce bar.');
        }

        $produit->articles()->sync(array_map(fn ($q) => ['quantite' => min($q, 999)], $composition));
        Historique::noter('conso.composition', $produit, ['articles' => $composition], $auteur->id);
    }

    /**
     * Relie une conso à un article de stock du même nom, créé s'il n'existe
     * pas : une vente en retire un. Sans effet si la conso consomme déjà du
     * stock ou sort d'un fût, ou si l'article de ce nom est un fût (il se
     * décompte à la percussion).
     *
     * @return ?ArticleStock l'article relié, ou null si rien n'a changé
     *
     * @throws ConsoRefusee
     */
    public function suivreEnStock(Produit $produit, Pg $auteur): ?ArticleStock
    {
        if ($produit->fut_article_id !== null || $produit->articles()->exists()) {
            return null;
        }

        $bar = $produit->pians;

        return DB::transaction(function () use ($bar, $produit, $auteur) {
            $article = ArticleStock::where('pians_id', $bar->id)->where('nom', $produit->nom)
                ->orderByDesc('actif')->orderBy('id')->first();

            if ($article?->fut_volume_cl !== null) {
                return null;
            }

            try {
                $article ??= app(Stock::class)->enregistrerArticle($bar, $auteur, ['nom' => $produit->nom]);
            } catch (StockRefuse $e) {
                throw new ConsoRefusee($e->getMessage());
            }

            // Un article « plus suivi » revient : sinon on ne le verrait pas dans le stock.
            if (! $article->actif) {
                $article->update(['actif' => true]);
                Historique::noter('stock.article_modifie', $article, ['actif' => true], $auteur->id);
            }

            $this->definirComposition($produit, [$article->id => 1], $auteur);

            return $article;
        });
    }

    /**
     * Les consos en vente qui ne retirent rien du stock : ni article, ni fût.
     * Les lignes du Repro (des photocopies) n'en font pas partie.
     *
     * @return Collection<int, Produit>
     */
    public function sansStock(Pians $bar): Collection
    {
        return Produit::enVente($bar)
            ->whereNull('fut_article_id')
            ->whereDoesntHave('articles')
            ->whereNotIn('id', TarifRepro::where('pians_id', $bar->id)->whereNotNull('produit_id')->select('produit_id'))
            ->get();
    }

    /**
     * Dit de quel fût sort une pression ou une pinte (null = aucun). Chaque
     * vente retirera son volume du fût en perce. @throws ConsoRefusee
     */
    public function definirFut(Produit $produit, ?int $articleId, Pg $auteur): void
    {
        if ($articleId !== null) {
            $fut = ArticleStock::where('pians_id', $produit->pians_id)->whereNotNull('fut_volume_cl')->find($articleId);
            if (! $fut) {
                throw new ConsoRefusee('Ce fût n’existe pas dans ce bar.');
            }
            if (! $produit->volume_cl) {
                throw new ConsoRefusee('Indique le volume de la conso (25, 50 cl…) pour la lier à un fût.');
            }
        }

        $produit->update(['fut_article_id' => $articleId]);
        Historique::noter('conso.fut', $produit, ['fut_article_id' => $articleId], $auteur->id);
    }

    /**
     * Les consos en vente sans aucune vente depuis N jours (réglage) : le
     * zident peut les masquer pour alléger la caisse.
     *
     * @return Collection<int, Produit>
     */
    public function sansVente(Pians $bar): Collection
    {
        $jours = (int) Reglages::valeur('consos.jours_sans_vente');
        $depuis = now()->subDays($jours);

        $vendues = BuquageLigne::de($bar->entite)
            ->join('mouvements', 'mouvements.id', '=', 'buquage_lignes.mouvement_id')
            ->where('mouvements.pians_id', $bar->id)
            ->where('mouvements.enregistre_le', '>=', $depuis)
            ->whereNotNull('buquage_lignes.produit_id')
            ->distinct()
            ->pluck('buquage_lignes.produit_id');

        return Produit::enVente($bar)->where('created_at', '<', $depuis)->whereNotIn('id', $vendues)->get();
    }

    // --- Groupes de tuiles --------------------------------------------------------

    /** @throws ConsoRefusee */
    public function creerGroupe(Pians $bar, Pg $auteur, string $nom, ?int $parentId = null): GroupeProduits
    {
        $nom = $this->nomDeGroupe($nom);
        $parentId = $this->idDuBar(GroupeProduits::class, $parentId, $bar, 'Ce groupe n’est pas de ce bar.');

        if ($parentId && GroupeProduits::find($parentId)->parent_id !== null) {
            throw new ConsoRefusee('Deux niveaux au plus : Bières, puis Blondes.');
        }

        $groupe = GroupeProduits::create([
            'pians_id' => $bar->id,
            'parent_id' => $parentId,
            'nom' => $nom,
            'ordre' => (int) GroupeProduits::where('pians_id', $bar->id)->where('parent_id', $parentId)->max('ordre') + 1,
        ]);
        Historique::noter('groupe_consos.cree', $groupe, ['nom' => $nom], $auteur->id);

        return $groupe;
    }

    /** @throws ConsoRefusee */
    public function renommerGroupe(GroupeProduits $groupe, Pg $auteur, string $nom): void
    {
        $avant = $groupe->nom;
        $groupe->update(['nom' => $this->nomDeGroupe($nom)]);
        Historique::noter('groupe_consos.renomme', $groupe, ['avant' => $avant, 'apres' => $groupe->nom], $auteur->id);
    }

    public function deplacerGroupe(GroupeProduits $groupe, int $sens): void
    {
        $liste = GroupeProduits::where('pians_id', $groupe->pians_id)->where('parent_id', $groupe->parent_id)
            ->orderBy('ordre')->orderBy('id')->pluck('id')->all();
        $i = array_search($groupe->id, $liste, true);
        $j = $i + ($sens < 0 ? -1 : 1);

        if ($i === false || ! isset($liste[$j])) {
            return;
        }

        [$liste[$i], $liste[$j]] = [$liste[$j], $liste[$i]];
        foreach ($liste as $place => $id) {
            GroupeProduits::whereKey($id)->update(['ordre' => $place + 1]);
        }
    }

    /** Seul un groupe vide se supprime. @throws ConsoRefusee */
    public function supprimerGroupe(GroupeProduits $groupe, Pg $auteur): void
    {
        if ($groupe->sousGroupes()->exists() || Produit::where('groupe_id', $groupe->id)->exists()) {
            throw new ConsoRefusee('Ce groupe n’est pas vide : déplace d’abord ses consos et ses sous-groupes.');
        }

        Historique::noter('groupe_consos.supprime', $groupe, ['nom' => $groupe->nom], $auteur->id);
        $groupe->delete();
    }

    // --- Groupes de prix ------------------------------------------------------------

    /** @throws ConsoRefusee */
    public function creerGroupePrix(Pians $bar, Pg $auteur, string $nom, int $prixCentimes): GroupePrix
    {
        $groupe = GroupePrix::create([
            'pians_id' => $bar->id,
            'nom' => $this->nomDeGroupe($nom),
            'prix_centimes' => $this->prixValide($prixCentimes),
        ]);
        Historique::noter('groupe_prix.cree', $groupe, ['prix' => $groupe->prix_centimes], $auteur->id);

        return $groupe;
    }

    /**
     * Change le prix d'un palier : toutes ses consos suivent. Les buquages
     * passés gardent leur prix (recopié dans chaque ligne).
     *
     * @return int le nombre de consos dont le prix a changé
     *
     * @throws ConsoRefusee
     */
    public function changerPrixDuGroupe(GroupePrix $groupe, int $prixCentimes, Pg $auteur): int
    {
        $prix = $this->prixValide($prixCentimes);
        $avant = $groupe->prix_centimes;

        return DB::transaction(function () use ($groupe, $prix, $avant, $auteur) {
            $groupe->update(['prix_centimes' => $prix]);
            $nombre = Produit::where('groupe_prix_id', $groupe->id)->update(['prix_centimes' => $prix]);
            Historique::noter('groupe_prix.prix_change', $groupe, ['avant' => $avant, 'apres' => $prix, 'consos' => $nombre], $auteur->id);

            return $nombre;
        });
    }

    /** Les consos du groupe gardent leur prix actuel, mais ne suivent plus. */
    public function supprimerGroupePrix(GroupePrix $groupe, Pg $auteur): void
    {
        DB::transaction(function () use ($groupe, $auteur) {
            Produit::where('groupe_prix_id', $groupe->id)->update(['groupe_prix_id' => null]);
            Historique::noter('groupe_prix.supprime', $groupe, ['nom' => $groupe->nom], $auteur->id);
            $groupe->delete();
        });
    }

    // --- Outils ----------------------------------------------------------------------

    /**
     * @param  class-string<Model>  $modele
     *
     * @throws ConsoRefusee
     */
    private function idDuBar(string $modele, mixed $id, Pians $bar, string $erreur): ?int
    {
        if (! $id) {
            return null;
        }

        if (! $modele::whereKey((int) $id)->where('pians_id', $bar->id)->exists()) {
            throw new ConsoRefusee($erreur);
        }

        return (int) $id;
    }

    /** @throws ConsoRefusee */
    private function nomDeGroupe(string $nom): string
    {
        $nom = trim($nom);
        if ($nom === '' || mb_strlen($nom) > 40) {
            throw new ConsoRefusee('Donne un nom (40 caractères au plus).');
        }

        return $nom;
    }

    /** @throws ConsoRefusee */
    private function prixValide(int $prix): int
    {
        if ($prix < 0 || $prix > (int) Reglages::valeur('caisse.montant_max_centimes')) {
            throw new ConsoRefusee('Prix impossible.');
        }

        return $prix;
    }
}
