<?php

namespace App\Domaines\Boutique;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\LigneBuquage;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Notifications\Avis;
use App\Domaines\Notifications\TypeNotification;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Modules;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Sondages\Sondages;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * L'e-boutique d'un pian's (celle du C-vis) : un catalogue, des commandes,
 * une livraison plus tard.
 *
 * L'argent passe UNIQUEMENT par le journal comptable :
 *
 * - commander = un buquage (débit) de l'entité du pian's, le stock baisse ;
 * - annuler (avant livraison) = la contre-écriture du buquage, donc un
 *   remboursement, et le stock remonte.
 *
 * Qui peut quoi :
 *
 * - acheter : la permission « acheter à l'e-boutique » (donnée par un rôle) ;
 * - gérer (catalogue, stock, commandes, date et lieu de livraison) : la
 *   permission « gérer l'e-boutique » sur ce pian's, donc le rôle C-vis.
 *
 * Un article à 0 de stock (ou masqué) est invisible des acheteurs.
 */
class Boutique
{
    /** Au-delà : une faute de frappe, pas une commande. */
    public const QUANTITE_MAX = 20;

    /** Au-delà : un code-barres scanné dans la case du stock. */
    public const STOCK_MAX = 100_000;

    public function __construct(private Journal $journal) {}

    // --- Qui, où -------------------------------------------------------------------

    /** Le pian's qui tient l'e-boutique (le premier actif), s'il y en a un et si le module est allumé. */
    public function pians(): ?Pians
    {
        if (! Modules::actif(Modules::BOUTIQUE)) {
            return null;
        }

        return Pians::query()->where('boutique', true)->where('actif', true)->orderBy('id')->first();
    }

    /** Le droit d'acheter (un rôle, ou admin iresam) : celui qui montre l'entrée du menu et la page, quel que soit l'état du compte. */
    public function droitDAcheter(Pg $pg): bool
    {
        return Reglages::valeur('boutique.ouverte_a_tous') === 1
            || $pg->estAdminIresam() || $pg->aLaPermission(Permission::AcheterALaBoutique);
    }

    /** Peut commander maintenant : le droit, et un compte actif, pas ZK du côté de l'e-boutique. */
    public function peutAcheter(Pg $pg): bool
    {
        return $pg->estActifSansZk($this->pians()?->entite) && $this->droitDAcheter($pg);
    }

    public function peutGerer(Pg $pg, Pians $pians): bool
    {
        // Gérer ne dépend ni du solde ni d'un blocage : le C-vis et l'admin doivent pouvoir livrer.
        return $pians->boutique && ($pg->estAdminIresam() || $pg->aLaPermission(Permission::GererBoutique, $pians));
    }

    /** @throws BoutiqueRefusee */
    private function exigerGestion(Pg $auteur, Pians $pians): void
    {
        if (! $this->peutGerer($auteur, $pians)) {
            throw new BoutiqueRefusee('Tu ne gères pas l’e-boutique de '.$pians->nom.'.');
        }
    }

    // --- Catalogue -------------------------------------------------------------------

    /** Ce que voit un acheteur : les articles actifs avec du stock. */
    public function catalogue(Pians $pians): Collection
    {
        return BoutiqueArticle::query()->where('pians_id', $pians->id)->enVente()->orderBy('ordre')->orderBy('nom')->get();
    }

    /** Ce que voit le C-vis : tout, y compris le masqué et le stock à 0. */
    public function catalogueComplet(Pians $pians): Collection
    {
        return BoutiqueArticle::query()->where('pians_id', $pians->id)->orderByDesc('actif')->orderBy('ordre')->orderBy('nom')->get();
    }

    /**
     * Ajoute ou modifie un article. $donnees : nom, prix_centimes, stock, actif.
     * Sans `stock`, celui de l'article ne bouge pas (il a pu s'en vendre depuis
     * l'ouverture de la page).
     *
     * @param  array{nom: string, prix_centimes: int, stock?: int, actif?: bool}  $donnees
     *
     * @throws BoutiqueRefusee
     */
    public function enregistrerArticle(Pians $pians, Pg $auteur, array $donnees, ?BoutiqueArticle $article = null): BoutiqueArticle
    {
        $this->exigerGestion($auteur, $pians);

        $nom = trim($donnees['nom']);
        if ($nom === '' || mb_strlen($nom) > 80) {
            throw new BoutiqueRefusee('Le nom de l’article tient en 1 à 80 caractères.');
        }
        if ($donnees['prix_centimes'] < 0) {
            throw new BoutiqueRefusee('Un prix ne peut pas être négatif.');
        }
        $stock = $donnees['stock'] ?? $article->stock ?? 0;
        if ($stock > self::STOCK_MAX) {
            throw new BoutiqueRefusee('Un stock va jusqu’à '.self::STOCK_MAX.' : vérifie le nombre saisi.');
        }
        if ($stock < 0) {
            throw new BoutiqueRefusee('Un stock ne peut pas être négatif.');
        }
        if ($article && $article->pians_id !== $pians->id) {
            throw new BoutiqueRefusee('Cet article n’est pas dans ton catalogue.');
        }

        $colonnes = [
            'nom' => $nom,
            'prix_centimes' => $donnees['prix_centimes'],
            'stock' => $stock,
            'actif' => $donnees['actif'] ?? true,
        ];

        if ($article) {
            $article->update($colonnes);
        } else {
            $article = BoutiqueArticle::create($colonnes + ['pians_id' => $pians->id, 'ordre' => (int) BoutiqueArticle::query()->where('pians_id', $pians->id)->max('ordre') + 1]);
        }

        Historique::noter($article->wasRecentlyCreated ? 'boutique.article_ajoute' : 'boutique.article_modifie', $article, [
            'nom' => $nom, 'prix_centimes' => $colonnes['prix_centimes'], 'stock' => $colonnes['stock'], 'actif' => $colonnes['actif'],
        ], $auteur->id);

        return $article;
    }

    /** Change le stock d'un article (réassort, inventaire) : la valeur exacte à avoir. */
    public function fixerLeStock(Pians $pians, Pg $auteur, BoutiqueArticle $article, int $stock): BoutiqueArticle
    {
        $this->exigerGestion($auteur, $pians);
        if ($article->pians_id !== $pians->id || $stock < 0 || $stock > self::STOCK_MAX) {
            throw new BoutiqueRefusee('Stock impossible pour cet article.');
        }

        $avant = $article->stock;
        $article->update(['stock' => $stock]);
        Historique::noter('boutique.stock', $article, ['nom' => $article->nom, 'avant' => $avant, 'apres' => $stock], $auteur->id);

        return $article;
    }

    /** Garde (ou retire, avec null) l'image d'un article ; l'ancien fichier est supprimé. */
    public function changerImage(Pians $pians, Pg $auteur, BoutiqueArticle $article, ?UploadedFile $fichier): BoutiqueArticle
    {
        $this->exigerGestion($auteur, $pians);
        if ($article->pians_id !== $pians->id) {
            throw new BoutiqueRefusee('Cet article n’est pas dans ton catalogue.');
        }

        $images = app(ImagesBoutique::class);
        $ancienne = $article->image;
        $article->update(['image' => $fichier ? $images->enregistrer($article, $fichier) : null]);
        $images->supprimerLeFichier($ancienne);
        Historique::noter('boutique.image', $article, ['nom' => $article->nom, 'retiree' => $fichier === null], $auteur->id);

        return $article;
    }

    // --- Commander -------------------------------------------------------------------

    /**
     * Commande des articles et les paie par un buquage.
     *
     * Chaque ligne : ['article_id' => 12, 'qte' => 2]. Le serveur relit les
     * articles, les prix et les stocks : il ne fait confiance à rien. Le même
     * uuid renvoie la commande déjà passée, sans débiter deux fois.
     * $totalAffiche : ce que l'acheteur a vu ; si un prix a changé depuis, on
     * le lui dit au lieu de débiter un autre montant.
     *
     * @param  list<array{article_id: int, qte: int}>  $lignes
     *
     * @throws BoutiqueRefusee
     */
    public function commander(Pg $pg, array $lignes, string $uuid, ?int $totalAffiche = null): BoutiqueCommande
    {
        $pians = $this->pians() ?? throw new BoutiqueRefusee('L’e-boutique n’est pas ouverte.');

        $existante = BoutiqueCommande::query()->where('uuid', $uuid)->first();
        if ($existante) {
            if ($existante->pg_id !== $pg->id) {
                throw new BoutiqueRefusee('Cet identifiant de commande est déjà utilisé.');
            }

            return $existante->load('lignes');
        }

        if (! $this->droitDAcheter($pg)) {
            throw new BoutiqueRefusee('Tu n’as pas accès aux achats de l’e-boutique.');
        }
        if ($pg->etat !== EtatCompte::Actif) {
            throw new BoutiqueRefusee('Ton compte est désactivé : vois le trésorier.');
        }
        if ($pg->estZk($pians->entite)) {
            throw new BoutiqueRefusee('Ton compte '.$pians->entite->libelle().' est ZK (bloqué) : recharge-le, ou vois le trésorier.');
        }

        // Vote obligatoire : un sondage clos sans vote bloque la conso (pas le rechargement).
        $sondages = app(Sondages::class);
        if ($sondage = $sondages->bloquantPour($pg)) {
            throw new BoutiqueRefusee($sondages->messagePourLePg($sondage));
        }

        if (! $this->journal->aUnCompte($pians->entite, $pg->id)) {
            throw new BoutiqueRefusee('Tu n’as pas de compte '.$pians->entite->libelle().' : l’e-boutique ne peut pas te débiter.');
        }

        $quantites = $this->regrouper($lignes);
        if ($quantites === []) {
            throw new BoutiqueRefusee('Ton panier est vide.');
        }

        try {
            return DB::transaction(fn () => $this->creer($pians, $pg, $quantites, $uuid, $totalAffiche));
        } catch (OperationRefusee $e) {
            // Solde insuffisant, mode absence, entité : le journal a refusé, rien n'est enregistré.
            throw new BoutiqueRefusee($e->getMessage(), 0, $e);
        } catch (QueryException $e) {
            // Deux envois du même uuid en même temps : on renvoie la commande du premier.
            $premiere = BoutiqueCommande::query()->where('uuid', $uuid)->first();
            if ($premiere) {
                return $premiere->load('lignes');
            }
            throw $e;
        }
    }

    /** @param  array<int, int>  $quantites id d'article => quantité */
    private function creer(Pians $pians, Pg $pg, array $quantites, string $uuid, ?int $totalAffiche): BoutiqueCommande
    {
        // On verrouille les articles : deux acheteurs du dernier exemplaire ne passent pas tous les deux.
        $articles = BoutiqueArticle::query()->whereKey(array_keys($quantites))->where('pians_id', $pians->id)->lockForUpdate()->get()->keyBy('id');

        $total = 0;
        foreach ($quantites as $id => $quantite) {
            $article = $articles->get($id);
            if (! $article || ! $article->actif || $article->stock < 1) {
                throw new BoutiqueRefusee('Un article de ton panier n’est plus en vente : actualise la page.');
            }
            if ($quantite > $article->stock) {
                throw new BoutiqueRefusee('Il ne reste que '.$article->stock.' × '.$article->nom.'.');
            }
            $total += $quantite * $article->prix_centimes;
        }

        if ($totalAffiche !== null && $total !== $totalAffiche) {
            throw new BoutiqueRefusee('Un prix a changé : le total est maintenant de '.Montant::formater($total).'. Vérifie ton panier, puis commande à nouveau.');
        }
        if ($total <= 0) {
            throw new BoutiqueRefusee('Une commande de 0 € ne s’enregistre pas.');
        }
        $maximum = (int) Reglages::valeur('boutique.montant_max_centimes');
        if ($total > $maximum) {
            throw new BoutiqueRefusee('Commande trop élevée pour une fois (maximum '.Montant::formater($maximum).').');
        }

        $commande = BoutiqueCommande::create([
            'uuid' => $uuid,
            'pians_id' => $pians->id,
            'pg_id' => $pg->id,
            'entite' => $pians->entite,
            'statut' => StatutBoutique::ATraiter,
            'montant_centimes' => $total,
            'passee_le' => now(),
        ]);

        $lignesBuquage = [];
        foreach ($quantites as $id => $quantite) {
            $article = $articles[$id];
            $commande->lignes()->create([
                'article_id' => $article->id,
                'libelle' => $article->nom,
                'quantite' => $quantite,
                'prix_unitaire_centimes' => $article->prix_centimes,
            ]);
            $article->decrement('stock', $quantite);
            $lignesBuquage[] = new LigneBuquage(null, mb_substr($article->nom, 0, 255), $quantite, $article->prix_centimes);
        }

        $buquage = $this->journal->enregistrer(new NouvelleEcriture(
            entite: $pians->entite,
            pgId: $pg->id,
            type: TypeMouvement::Conso,
            montantCentimes: -$total,
            canal: Canal::Mytbk,
            operateurPgId: $pg->id,
            piansId: $pians->id,
            motif: 'E-boutique '.$pians->nom.' : commande n° '.$commande->id,
            uuid: $uuid,
            lignes: $lignesBuquage,
        ));
        $commande->update(['mouvement_id' => $buquage->id]);

        Historique::noter('boutique.commande', $commande, ['montant_centimes' => $total, 'pians_id' => $pians->id], $pg->id);

        return $commande->load('lignes');
    }

    /**
     * @param  list<array{article_id: int, qte: int}>  $lignes
     * @return array<int, int>
     *
     * @throws BoutiqueRefusee
     */
    private function regrouper(array $lignes): array
    {
        $quantites = [];
        foreach ($lignes as $l) {
            $id = (int) ($l['article_id'] ?? 0);
            $qte = (int) ($l['qte'] ?? 0);
            if ($id < 1 || $qte < 1) {
                continue;
            }
            $quantites[$id] = ($quantites[$id] ?? 0) + $qte;
            if ($quantites[$id] > self::QUANTITE_MAX) {
                throw new BoutiqueRefusee('Pas plus de '.self::QUANTITE_MAX.' fois le même article.');
            }
        }

        return $quantites;
    }

    // --- Suivre et livrer --------------------------------------------------------------

    /** Indique (ou change) la date estimée et le lieu de livraison. L'acheteur est prévenu. */
    public function planifier(BoutiqueCommande $commande, Pg $auteur, Carbon|string $date, string $lieu): BoutiqueCommande
    {
        $this->exigerGestion($auteur, $commande->pians);
        $lieu = trim($lieu);
        if ($lieu === '' || mb_strlen($lieu) > 120) {
            throw new BoutiqueRefusee('Indique le lieu de livraison (120 caractères au plus).');
        }
        $jour = Carbon::parse($date)->startOfDay();

        return DB::transaction(function () use ($commande, $auteur, $jour, $lieu) {
            $courante = BoutiqueCommande::query()->whereKey($commande->id)->lockForUpdate()->firstOrFail();
            if (! in_array($courante->statut, StatutBoutique::enCours(), true)) {
                throw new BoutiqueRefusee('Cette commande est déjà '.mb_strtolower($courante->statut->libelle()).'.');
            }

            $courante->update(['statut' => StatutBoutique::Planifiee, 'livraison_estimee_le' => $jour, 'lieu_livraison' => $lieu]);
            Historique::noter('boutique.planifiee', $courante, ['lieu' => $lieu, 'le' => $jour->toDateString()], $auteur->id);
            $courante->client?->notify(new Avis(
                TypeNotification::Commande,
                'Livraison prévue',
                'Ta commande de l’e-boutique : livraison estimée le '.$jour->format('d/m/Y').', '.$lieu.'.',
                route('boutique'),
            ));

            return $courante;
        });
    }

    /** Marque la commande livrée. L'acheteur est prévenu. */
    public function livrer(BoutiqueCommande $commande, Pg $auteur): BoutiqueCommande
    {
        $this->exigerGestion($auteur, $commande->pians);

        return DB::transaction(function () use ($commande, $auteur) {
            $courante = BoutiqueCommande::query()->whereKey($commande->id)->lockForUpdate()->firstOrFail();
            if (! in_array($courante->statut, StatutBoutique::enCours(), true)) {
                throw new BoutiqueRefusee('Cette commande est déjà '.mb_strtolower($courante->statut->libelle()).'.');
            }

            $courante->update(['statut' => StatutBoutique::Livree, 'livree_le' => now()]);
            Historique::noter('boutique.livree', $courante, [], $auteur->id);
            $courante->client?->notify(new Avis(TypeNotification::Commande, 'Commande livrée', 'Ta commande de l’e-boutique est livrée.', route('boutique')));

            return $courante;
        });
    }

    /**
     * Annule une commande pas encore livrée : remboursement par contre-écriture,
     * stock remis. L'acheteur peut annuler la sienne tant qu'elle est « en
     * attente » ; le C-vis annule tant qu'elle n'est pas livrée (avec un motif).
     */
    public function annuler(BoutiqueCommande $commande, Pg $auteur, ?string $motif = null): BoutiqueCommande
    {
        $motif = trim((string) $motif) ?: null;
        $estGestionnaire = $this->peutGerer($auteur, $commande->pians);
        $estAcheteur = $commande->pg_id === $auteur->id;

        return DB::transaction(function () use ($commande, $auteur, $motif, $estGestionnaire, $estAcheteur) {
            $courante = BoutiqueCommande::query()->whereKey($commande->id)->lockForUpdate()->firstOrFail();

            if (! in_array($courante->statut, StatutBoutique::enCours(), true)) {
                throw new BoutiqueRefusee('Cette commande est déjà '.mb_strtolower($courante->statut->libelle()).' : elle ne peut plus être annulée ici.');
            }
            if ($estGestionnaire) {
                if ($motif === null && ! $estAcheteur) {
                    throw new BoutiqueRefusee('Indique un motif pour annuler la commande d’un PG.');
                }
            } elseif (! ($estAcheteur && $courante->statut === StatutBoutique::ATraiter)) {
                throw new BoutiqueRefusee('Tu ne peux annuler ta commande que tant que le C-vis ne l’a pas prise en charge.');
            }

            $buquage = $courante->buquage() ?? throw new BoutiqueRefusee('Le buquage de cette commande est introuvable : préviens le trésorier.');
            try {
                $remboursement = $this->journal->annuler($buquage, Canal::Mytbk, $auteur->id, $motif ?? 'Commande e-boutique n° '.$courante->id.' annulée');
            } catch (OperationRefusee $e) {
                throw new BoutiqueRefusee($e->getMessage(), 0, $e);
            }

            foreach ($courante->lignes as $ligne) {
                if ($ligne->article_id) {
                    BoutiqueArticle::query()->whereKey($ligne->article_id)->increment('stock', $ligne->quantite);
                }
            }

            $courante->update([
                'statut' => StatutBoutique::Annulee,
                'remboursement_id' => $remboursement->id,
                'annulee_le' => now(),
                'annulee_par_pg_id' => $auteur->id,
                'motif_annulation' => $motif,
            ]);
            Historique::noter('boutique.annulee', $courante, ['montant_centimes' => $courante->montant_centimes, 'motif' => $motif], $auteur->id);

            if (! $estAcheteur) {
                $courante->client?->notify(new Avis(TypeNotification::Commande, 'Commande annulée', 'Ta commande de l’e-boutique est annulée et remboursée'.($motif ? ' : '.$motif : '.'), route('boutique')));
            }

            return $courante;
        });
    }

    // --- Listes -------------------------------------------------------------------------

    /** Les commandes à suivre par le C-vis : les plus anciennes d'abord. */
    public function aSuivre(Pians $pians): Collection
    {
        return BoutiqueCommande::with(['lignes', 'client'])->where('pians_id', $pians->id)
            ->whereIn('statut', array_map(fn ($s) => $s->value, StatutBoutique::enCours()))
            ->orderBy('passee_le')->get();
    }

    /** Les dernières commandes terminées (livrées ou annulées). */
    public function terminees(Pians $pians, int $limite = 30): Collection
    {
        return BoutiqueCommande::with(['lignes', 'client'])->where('pians_id', $pians->id)
            ->whereIn('statut', [StatutBoutique::Livree->value, StatutBoutique::Annulee->value])
            ->orderByDesc('passee_le')->limit($limite)->get();
    }

    public function dePg(Pg $pg, int $limite = 30): Collection
    {
        return BoutiqueCommande::with('lignes')->where('pg_id', $pg->id)->orderByDesc('passee_le')->limit($limite)->get();
    }
}
