<?php

namespace App\Domaines\Micromarche;

use App\Domaines\Alcoolemie\Alcoolemie;
use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\LigneBuquage;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\Solde;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\Produit;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Modules;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Sondages\Sondages;
use App\Domaines\Stock\Stock;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Le micromarché en libre-service (§ 5 ter) : le PG scanne ses articles avec
 * son téléphone et achète sur son propre compte, sans serveur ni PIN.
 *
 * Ce service ne déplace pas d'argent lui-même : il vérifie ce qui est propre
 * au libre-service, puis passe par le journal comptable (centimes entiers,
 * découvert, mode absence, double envoi), comme la caisse :
 *
 * - le micromarché est ouvert (réglage) et c'est bien un pian's en libre-service ;
 * - le compte du PG n'est ni ZK ni désactivé ;
 * - pas d'alcool pour un compte « sans alcool » (§ 2.6) ;
 * - si le réglage `alcoolemie.blocage_auto` est à 1, pas d'alcool au-delà du seuil estimé ;
 * - un plafond par achat et un plafond par jour (réglages).
 *
 * Après le journal, le stock des articles achetés est décompté (Stock). Le
 * stock n'est jamais un obstacle à l'achat : en libre-service, le stock
 * théorique peut être faux, et c'est l'inventaire qui dit l'écart.
 *
 * Le PG annule son achat pendant quelques secondes (réglage). Au-delà, il
 * conteste le buquage depuis « Mes buquages », comme n'importe quel autre.
 */
class Micromarche
{
    /** Les codes des articles sans code-barres (fruits, vrac…) : « MMK-12 ». */
    public const PREFIXE_CODE = 'MMK-';

    public function __construct(private Journal $journal, private Stock $stock, private Alcoolemie $alcoolemie) {}

    // --- Le pian's -----------------------------------------------------------

    /** Le micromarché : le premier pian's actif en libre-service, ou null s'il n'y en a pas. */
    public function bar(): ?Pians
    {
        if (! Modules::actif(Modules::MICROMARCHE)) {
            return null;
        }

        return Pians::where('libre_service', true)->where('actif', true)->orderBy('id')->first();
    }

    public function ouvert(): bool
    {
        return (int) Reglages::valeur('micromarche.ouvert') === 1;
    }

    /** Ce PG peut-il acheter ici ? (un compte dans l'entité du micromarché, ni ZK ni désactivé). */
    public function accessibleA(Pg $pg, Pians $bar): bool
    {
        return $pg->estActifSansZk($bar->entite) && $this->journal->aUnCompte($bar->entite, $pg->id);
    }

    // --- Les articles -----------------------------------------------------------

    /** Les articles à vendre, dans l'ordre d'affichage. @return Collection<int, Produit> */
    public function produits(Pians $bar): Collection
    {
        return Produit::enVente($bar)->get();
    }

    /** Le code imprimé d'un article sans code-barres. */
    public static function codeInterne(Produit $produit): string
    {
        return self::PREFIXE_CODE.$produit->id;
    }

    /**
     * Ce que représente un code scanné : un article du micromarché.
     *
     * - un code interne « MMK-12 » (page des codes imprimés) ;
     * - un code-barres EAN d'un article de stock, vendu à l'unité.
     *
     * @throws AchatRefuse code inconnu, carton, ou article plus en vente
     */
    public function parCode(Pians $bar, string $code): Produit
    {
        $code = trim($code);

        if (preg_match('/^'.self::PREFIXE_CODE.'(\d+)$/i', $code, $m) === 1) {
            return Produit::enVente($bar)->whereKey((int) $m[1])->first()
                ?? throw new AchatRefuse('Cet article n’est plus en vente. Choisis-en un autre dans la liste.');
        }

        $conditionnement = $this->stock->parCode($bar, $code);
        if (! $conditionnement) {
            throw new AchatRefuse('Article inconnu : choisis-le dans la liste, ou préviens le gestionnaire.');
        }

        // La conso qui consomme exactement ce conditionnement (une bouteille pour une bouteille).
        $ids = DB::table('produit_articles')
            ->where('article_id', $conditionnement->article_id)
            ->where('quantite', $conditionnement->unites)
            ->pluck('produit_id');

        $produit = $ids->isEmpty() ? null : Produit::enVente($bar)->whereIn('id', $ids)->first();

        if (! $produit) {
            throw new AchatRefuse($conditionnement->unites > 1
                ? 'Ce code est celui d’un carton, pas d’un article : scanne l’article lui-même.'
                : 'Cet article n’est pas en vente ici : choisis-le dans la liste, ou préviens le gestionnaire.');
        }

        return $produit;
    }

    /**
     * Les articles en vente qu'un scan de code-barres ne retrouvera pas : ceux
     * dont aucun article de stock n'a de code-barres à l'unité. Ce sont eux
     * qui ont besoin d'un code imprimé (fruits, vrac, fait maison).
     *
     * @return Collection<int, Produit>
     */
    public function produitsSansCodeBarres(Pians $bar): Collection
    {
        $avecCode = DB::table('produit_articles as pa')
            ->join('conditionnements as c', fn ($j) => $j->on('c.article_id', '=', 'pa.article_id')->on('c.unites', '=', 'pa.quantite'))
            ->whereNotNull('c.ean')
            ->pluck('pa.produit_id')
            ->all();

        return $this->produits($bar)->reject(fn (Produit $p) => in_array($p->id, $avecCode, true))->values();
    }

    /**
     * Ce qui s'est vendu depuis une date (achats annulés exclus) : nombre
     * d'achats, de PG différents et montant en centimes.
     *
     * @return array{achats: int, acheteurs: int, centimes: int}
     */
    public function ventes(Pians $bar, CarbonInterface $depuis): array
    {
        $annules = Mouvement::de($bar->entite)->whereNotNull('annule_mouvement_id')->select('annule_mouvement_id');

        $total = Mouvement::de($bar->entite)
            ->where('pians_id', $bar->id)
            ->where('canal', Canal::Micromarche->value)
            ->where('type', TypeMouvement::Conso->value)
            ->where('effectue_le', '>=', $depuis)
            ->whereNotIn('id', $annules)
            ->toBase()
            ->selectRaw('COUNT(*) as achats, COUNT(DISTINCT pg_id) as acheteurs, COALESCE(SUM(montant_centimes), 0) as centimes')
            ->first();

        return [
            'achats' => (int) $total->achats,
            'acheteurs' => (int) $total->acheteurs,
            'centimes' => -(int) $total->centimes,
        ];
    }

    /** @return array<string, array{achats: int, acheteurs: int, centimes: int}> aujourd'hui, 7 jours, 30 jours */
    public function ventesRecentes(Pians $bar): array
    {
        return [
            'Aujourd’hui' => $this->ventes($bar, Horloge::debutDuJour(Horloge::aujourdhui())),
            '7 derniers jours' => $this->ventes($bar, Horloge::debutDuJour(Horloge::local(now())->subDays(6))),
            '30 derniers jours' => $this->ventes($bar, Horloge::debutDuJour(Horloge::local(now())->subDays(29))),
        ];
    }

    // --- Acheter ----------------------------------------------------------------

    /**
     * Ce que ce PG a déjà acheté aujourd'hui au micromarché, en centimes
     * positifs, achats annulés exclus.
     */
    public function acheteAujourdhui(Pians $bar, Pg $pg): int
    {
        $annules = Mouvement::de($bar->entite)->whereNotNull('annule_mouvement_id')->select('annule_mouvement_id');

        return -(int) Mouvement::de($bar->entite)
            ->where('pg_id', $pg->id)
            ->where('canal', Canal::Micromarche->value)
            ->where('type', TypeMouvement::Conso->value)
            ->where('effectue_le', '>=', Horloge::debutDuJour(Horloge::aujourdhui()))
            ->whereNotIn('id', $annules)
            ->sum('montant_centimes');
    }

    /** Le reste que ce PG peut acheter aujourd'hui, en centimes. */
    public function resteDuJour(Pians $bar, Pg $pg): int
    {
        return max(0, (int) Reglages::valeur('micromarche.plafond_jour_centimes') - $this->acheteAujourdhui($bar, $pg));
    }

    /**
     * Les articles que ce PG ne peut pas prendre (alcool pour un compte
     * « sans alcool », § 2.6). Message discret : on ne dit pas pourquoi.
     *
     * @param  Collection<int, Produit>  $produits
     * @return Collection<int, Produit>
     */
    public function refusesPour(Pg $pg, Collection $produits): Collection
    {
        return $pg->avec_alcool ? collect() : $produits->filter(fn (Produit $p) => $p->estAlcoolisee())->values();
    }

    /**
     * Achète le panier. Le même $uuid ne compte qu'une fois (double appui,
     * réseau qui hésite) : il renvoie l'achat déjà enregistré.
     *
     * @param  list<array{id: int, qte: int}>  $panier
     * @param  ?int  $totalAffiche  ce que le PG a vu, en centimes : si un prix a changé depuis, on le lui dit au lieu de débiter autre chose
     *
     * @throws AchatRefuse
     */
    public function acheter(Pg $pg, array $panier, string $uuid, ?int $totalAffiche = null): Mouvement
    {
        $bar = $this->bar();
        if (! $bar) {
            throw new AchatRefuse('Le micromarché n’est pas encore ouvert sur le site.');
        }

        // Double envoi : on ne revérifie rien, l'achat est déjà fait.
        $existant = Mouvement::de($bar->entite)->where('uuid', $uuid)->where('pg_id', $pg->id)->first();
        if ($existant) {
            return $existant;
        }

        if (! $this->ouvert()) {
            throw new AchatRefuse('Le micromarché est fermé pour le moment. Reviens plus tard.');
        }

        if ($pg->etat !== EtatCompte::Actif) {
            throw new AchatRefuse('Ton compte est désactivé : vois le trésorier.');
        }
        if ($pg->estZk($bar->entite)) {
            throw new AchatRefuse('Ton compte '.$bar->entite->libelle().' est ZK (bloqué) : recharge-le, ou vois le trésorier.');
        }

        // Vote obligatoire (§ 5 quater) : un sondage clos auquel il n'a pas voté bloque sa conso (pas son rechargement).
        $sondages = app(Sondages::class);
        if ($sondage = $sondages->bloquantPour($pg)) {
            throw new AchatRefuse($sondages->messagePourLePg($sondage));
        }

        if (! $this->journal->aUnCompte($bar->entite, $pg->id)) {
            throw new AchatRefuse('Tu n’as pas de compte '.$bar->entite->libelle().' : le micromarché ne peut pas te débiter.');
        }

        $quantites = $this->regrouper($panier);
        if ($quantites === []) {
            throw new AchatRefuse('Ton panier est vide : scanne un article.');
        }

        $produits = Produit::query()->whereKey(array_keys($quantites))->where('pians_id', $bar->id)->where('actif', true)->get()->keyBy('id');
        if ($produits->count() !== count($quantites)) {
            throw new AchatRefuse('Un article de ton panier n’est plus en vente : vide le panier et recommence.');
        }

        $refuses = $this->refusesPour($pg, $produits);
        if ($refuses->isNotEmpty()) {
            throw new AchatRefuse('Article refusé pour ce compte : '.$refuses->pluck('nom')->join(', ').'.');
        }

        $lignes = [];
        foreach ($quantites as $id => $quantite) {
            $lignes[] = $produits[$id]->enLigne($quantite);
        }
        $this->verifierAlcoolemie($pg, $lignes);

        $total = array_sum(array_map(fn (LigneBuquage $l) => $l->totalCentimes(), $lignes));
        if ($totalAffiche !== null && $total !== $totalAffiche) {
            throw new AchatRefuse('Un prix a changé : le total est maintenant de '.Montant::formater($total).'. Vérifie ton panier, puis achète à nouveau.');
        }
        if ($total <= 0) {
            throw new AchatRefuse('Un achat de 0 € ne s’enregistre pas.');
        }

        $plafondAchat = (int) Reglages::valeur('micromarche.plafond_achat_centimes');
        if ($total > $plafondAchat) {
            throw new AchatRefuse('Achat trop élevé pour une fois (maximum '.Montant::formater($plafondAchat).') : retire des articles, ou passe par une caisse.');
        }

        // Le compte est verrouillé avant de lire le total du jour : deux achats
        // envoyés en même temps passent l'un après l'autre, et le second voit
        // le premier.
        $achat = DB::connection($bar->entite->connexion())->transaction(function () use ($bar, $pg, $total, $quantites, $uuid, $lignes) {
            Solde::de($bar->entite)->whereKey($pg->id)->lockForUpdate()->first();

            // Le même achat envoyé deux fois : on rend le premier.
            if ($premier = Mouvement::de($bar->entite)->where('uuid', $uuid)->where('pg_id', $pg->id)->first()) {
                return $premier;
            }

            $reste = $this->resteDuJour($bar, $pg);
            if ($total > $reste) {
                throw new AchatRefuse('Tu as atteint ton plafond du jour au micromarché (il te reste '.Montant::formater($reste).'). Reviens demain, ou passe par une caisse.');
            }

            $nombre = array_sum($quantites);
            try {
                return $this->journal->enregistrer(new NouvelleEcriture(
                    entite: $bar->entite,
                    pgId: $pg->id,
                    type: TypeMouvement::Conso,
                    montantCentimes: -$total,
                    canal: Canal::Micromarche,
                    operateurPgId: $pg->id,
                    piansId: $bar->id,
                    motif: 'Micromarché : '.$nombre.($nombre > 1 ? ' articles' : ' article'),
                    uuid: $uuid,
                    lignes: $lignes,
                ));
            } catch (OperationRefusee $e) {
                throw new AchatRefuse($e->getMessage());
            }
        });

        $this->stock->decompterVente($achat);

        return $achat;
    }

    /**
     * Le PG annule son achat d'un appui, pendant les premières secondes
     * (réglage). Contre-écriture, jamais une modification.
     *
     * @throws AchatRefuse
     */
    public function annuler(Mouvement $achat, Pg $pg): Mouvement
    {
        if ($achat->type !== TypeMouvement::Conso || $achat->canal !== Canal::Micromarche || $achat->pg_id !== $pg->id) {
            throw new AchatRefuse('Tu ne peux annuler ici que tes propres achats du micromarché.');
        }

        $age = (int) $achat->enregistre_le->diffInSeconds(now(), true);
        if ($age > (int) Reglages::valeur('micromarche.annulation_secondes')) {
            throw new AchatRefuse('Trop tard pour annuler d’un appui : conteste cet achat depuis « Mes buquages ».');
        }

        try {
            $annulation = $this->journal->annuler($achat, Canal::Micromarche, $pg->id, 'Annulé par le PG');
        } catch (OperationRefusee $e) {
            throw new AchatRefuse($e->getMessage());
        }

        $this->stock->remettreVente($achat);

        Historique::noter('micromarche.achat_annule', $pg, [
            'mouvement_id' => $achat->id,
            'montant_centimes' => $achat->montant_centimes,
            'apres_secondes' => $age,
        ], $pg->id);

        return $annulation;
    }

    /**
     * Blocage automatique au seuil d'alcoolémie (réglage, coupé par défaut),
     * le même qu'en caisse.
     *
     * @param  list<LigneBuquage>  $lignes
     *
     * @throws AchatRefuse
     */
    private function verifierAlcoolemie(Pg $pg, array $lignes): void
    {
        if (! Alcoolemie::actif() || (int) Reglages::valeur('alcoolemie.blocage_auto') !== 1) {
            return;
        }

        $statut = $this->alcoolemie->statut($pg, array_map(fn (LigneBuquage $l) => [
            'degre_dixiemes' => $l->degreDixiemes,
            'volume_cl' => $l->volumeCl,
            'quantite' => $l->quantite,
        ], $lignes));

        if ($statut->picSiServi !== null && $statut->seuilDepasse()) {
            throw new AchatRefuse('Seuil d’alcoolémie estimé dépassé avec cet achat : retire l’alcool de ton panier.');
        }
    }

    /**
     * « 2 + 1 du même article » devient 3. Les quantités nulles ou fausses
     * sont ignorées.
     *
     * @param  list<array{id: int, qte: int}>  $panier
     * @return array<int, int> id de l'article => quantité
     */
    private function regrouper(array $panier): array
    {
        $quantites = [];
        foreach ($panier as $ligne) {
            $id = (int) ($ligne['id'] ?? 0);
            $qte = (int) ($ligne['qte'] ?? 0);
            if ($id > 0 && $qte > 0) {
                $quantites[$id] = ($quantites[$id] ?? 0) + $qte;
            }
        }

        return $quantites;
    }
}
