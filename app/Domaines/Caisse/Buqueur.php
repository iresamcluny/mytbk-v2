<?php

namespace App\Domaines\Caisse;

use App\Domaines\Alcoolemie\Alcoolemie;
use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\LigneBuquage;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Rechargement\ClientDePassage;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Sondages\Sondages;
use App\Domaines\Stock\Stock;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

/**
 * Buquer en caisse (§ 3.3, § 5 bis « Panier », § 7.1).
 *
 * Ce service vérifie ce qui est propre à la caisse, puis appelle le journal
 * comptable, qui applique les règles d'argent (découvert, mode absence,
 * entité, double envoi) :
 *
 * - le serveur a la permission « buquer » sur ce bar ;
 * - le compte du client n'est ni désactivé, ni ZK (bloqué) du côté de ce bar (§ 3.8), et
 *   n'est pas bloqué par un sondage obligatoire auquel il n'a pas voté (§ 5 quater) ;
 * - les consos sont celles du bar, et en vente ;
 * - pas d'alcool pour un compte « sans alcool » (§ 2.6), avec un message
 *   discret : « produit refusé pour ce compte » ;
 * - si le réglage `alcoolemie.blocage_auto` est à 1, pas d'alcool quand le
 *   taux estimé après service dépasse le seuil (sinon la caisse alerte
 *   seulement, voir Alcoolemie) ;
 * - le total ne dépasse pas le montant maximum par buquage (réglage).
 *
 * Après le journal, le stock des articles vendus est décompté (Stock).
 *
 * Le même service sert au PC du bar (serveur identifié par son PIN) et au
 * mode service (serveur connecté avec son compte).
 */
class Buqueur
{
    public function __construct(private Journal $journal, private Stock $stock, private Alcoolemie $alcoolemie) {}

    /**
     * @param  list<array{id: int, qte: int}>  $panier
     *
     * @throws BuquageRefuse
     * @throws OperationRefusee (solde insuffisant, mode absence…)
     */
    public function buquer(Pians $bar, Pg $client, array $panier, Pg $serveur, ?Caisse $caisse, string $uuid): Mouvement
    {
        $this->verifierServeur($serveur, $bar);

        if ($caisse && $caisse->pians_id !== $bar->id) {
            throw new BuquageRefuse('Cette caisse n’est pas celle de ce bar.');
        }

        if (! ClientDePassage::est($client)) {
            $this->verifierClient($client, $bar->entite);
        }

        $quantites = $this->regrouper($panier);
        if ($quantites === []) {
            throw new BuquageRefuse('Le panier est vide.');
        }

        $produits = Produit::query()
            ->whereKey(array_keys($quantites))
            ->where('pians_id', $bar->id)
            ->where('actif', true)
            ->get()
            ->keyBy('id');

        if ($produits->count() !== count($quantites)) {
            throw new BuquageRefuse('Une conso du panier n’est plus en vente : vide le panier et recommence.');
        }

        $refuses = $this->produitsRefusesPour($client, $produits);
        if ($refuses->isNotEmpty()) {
            // Discrétion (§ 2.6) : on ne dit pas pourquoi.
            throw new BuquageRefuse('Produit refusé pour ce compte : '.$refuses->pluck('nom')->join(', ').'.');
        }

        $lignes = [];
        foreach ($quantites as $id => $quantite) {
            $lignes[] = $produits[$id]->enLigne($quantite);
        }

        $this->verifierAlcoolemie($client, $lignes);
        $total = array_sum(array_map(fn ($l) => $l->totalCentimes(), $lignes));

        if ($total === 0) {
            throw new BuquageRefuse('Un buquage de 0 € ne s’enregistre pas.');
        }

        $maximum = (int) Reglages::valeur('caisse.montant_max_centimes');
        if ($total > $maximum) {
            throw new BuquageRefuse('Montant trop élevé pour un seul buquage (maximum '.Montant::formater($maximum).').');
        }

        $buquage = $this->journal->enregistrer(new NouvelleEcriture(
            entite: $bar->entite,
            pgId: $client->id,
            type: TypeMouvement::Conso,
            montantCentimes: -$total,
            canal: Canal::Caisse,
            operateurPgId: $serveur->id,
            piansId: $bar->id,
            caisseId: $caisse?->id,
            uuid: $this->identifiantPour($bar, $client, $uuid),
            lignes: $lignes,
        ));

        // Le stock suit la vente (§ 5 bis). Sans effet si ce buquage est un
        // double envoi déjà décompté.
        $this->stock->decompterVente($buquage);

        return $buquage;
    }

    /**
     * L'identifiant sous lequel la vente est enregistrée. Le même identifiant
     * pour le même client : c'est un double envoi, le journal ne débite qu'une
     * fois. Pour un AUTRE client, c'est une autre vente : la caisse a gardé
     * l'identifiant d'une vente dont la réponse s'est perdue, puis le serveur
     * est passé au client suivant. Sans cela ce client ne serait pas débité,
     * et la caisse afficherait « buqué ». L'identifiant de rechange se déduit
     * de l'ancien : renvoyé deux fois, il ne débite toujours qu'une fois.
     */
    private function identifiantPour(Pians $bar, Pg $client, string $uuid): string
    {
        $deja = Mouvement::de($bar->entite)->where('uuid', $uuid)->first();

        if (! $deja || $deja->pg_id === $client->id || ! Str::isUuid($uuid)) {
            return $uuid;
        }

        return Uuid::uuid5($uuid, 'client-'.$client->id)->toString();
    }

    /**
     * Le total d'un panier aux prix du bar, pour demander un paiement avant de
     * buquer (client sans compte).
     *
     * @param  list<array{id: int, qte: int}>  $panier
     *
     * @throws BuquageRefuse
     */
    public function total(Pians $bar, array $panier): int
    {
        $quantites = $this->regrouper($panier);
        if ($quantites === []) {
            throw new BuquageRefuse('Le panier est vide.');
        }

        $produits = Produit::query()->whereKey(array_keys($quantites))->where('pians_id', $bar->id)->where('actif', true)->get();
        if ($produits->count() !== count($quantites)) {
            throw new BuquageRefuse('Une conso du panier n’est plus en vente : vide le panier et recommence.');
        }

        $total = $produits->sum(fn (Produit $p) => $p->enLigne($quantites[$p->id])->totalCentimes());
        $maximum = (int) Reglages::valeur('caisse.montant_max_centimes');
        if ($total > $maximum) {
            throw new BuquageRefuse('Montant trop élevé pour un seul buquage (maximum '.Montant::formater($maximum).').');
        }

        return $total;
    }

    /**
     * Annule un buquage par contre-écriture (§ 3.3) :
     *
     * - le serveur qui a buqué, pendant les premières secondes : sans motif ;
     * - le même serveur, jusqu'à 15 min environ : avec un motif ;
     * - un zident (annuler hors délai) ou le trésorier de l'entité : à tout
     *   moment, avec un motif.
     *
     * Les délais sont des réglages. Chaque annulation est notée dans
     * l'historique, pour le bilan des annulations par serveur.
     *
     * @throws BuquageRefuse
     */
    public function annuler(Mouvement $buquage, Pg $auteur, ?string $motif = null): Mouvement
    {
        if ($buquage->type !== TypeMouvement::Conso || $buquage->canal !== Canal::Caisse) {
            throw new BuquageRefuse('Seul un buquage de caisse s’annule ici.');
        }

        $motif = trim((string) $motif) ?: null;
        $bar = Pians::findOrFail($buquage->pians_id);
        $age = (int) $buquage->enregistre_le->diffInSeconds(now(), true);

        $estLeServeur = $buquage->operateur_pg_id === $auteur->id;
        $peutToujours = $auteur->aLaPermission(Permission::AnnulerHorsDelai, $bar)
            || $auteur->aLaPermission(Permission::Tresorerie, entite: $buquage->entite);

        $sansMotif = $estLeServeur && $age <= (int) Reglages::valeur('caisse.annulation_immediate_secondes');
        $dansLeDelai = $estLeServeur && $age <= (int) Reglages::valeur('caisse.annulation_serveur_minutes') * 60;

        if (! $sansMotif && ! $dansLeDelai && ! $peutToujours) {
            throw new BuquageRefuse($estLeServeur
                ? 'Délai dépassé : demande à un zident ou au trésorier.'
                : 'Seul le serveur qui a buqué, un zident ou le trésorier peut annuler.');
        }

        if (! $sansMotif && $motif === null) {
            throw new BuquageRefuse('Indique un motif pour annuler ce buquage.');
        }

        try {
            $annulation = $this->journal->annuler($buquage, Canal::Caisse, $auteur->id, $motif);
        } catch (OperationRefusee $e) {
            throw new BuquageRefuse($e->getMessage());
        }

        $this->stock->remettreVente($buquage);

        Historique::noter('buquage.annule', Pg::find($buquage->pg_id), [
            'entite' => $buquage->entite->value,
            'mouvement_id' => $buquage->id,
            'serveur_pg_id' => $buquage->operateur_pg_id,
            'montant_centimes' => $buquage->montant_centimes,
            'apres_secondes' => $age,
            'motif' => $motif,
        ], $auteur->id);

        return $annulation;
    }

    /** @throws BuquageRefuse si ce PG ne peut pas buquer pour ce bar */
    public function verifierServeur(Pg $serveur, Pians $bar): void
    {
        if ($bar->actif === false) {
            throw new BuquageRefuse("{$bar->nom} a été supprimé : on n’y buque plus.");
        }

        if (! $serveur->estActifSansZk($bar->entite) || ! $serveur->aLaPermission(Permission::Buquer, $bar)) {
            throw new BuquageRefuse("Tu n’es pas serveur de {$bar->nom}.");
        }
    }

    /** @throws BuquageRefuse si ce PG ne peut pas être buqué en caisse sur ce compte (§ 3.8) */
    public function verifierClient(Pg $client, Entite $entite): void
    {
        if ($client->etat !== EtatCompte::Actif) {
            throw new BuquageRefuse('Compte désactivé : voir le trésorier.');
        }
        if ($client->estZk($entite)) {
            throw new BuquageRefuse('Compte ZK : voir le trésorier.');
        }

        // Vote obligatoire (§ 5 quater) : un sondage clos auquel il n'a pas voté le bloque, et le serveur doit pouvoir lui dire pourquoi.
        $sondages = app(Sondages::class);
        if ($sondage = $sondages->bloquantPour($client)) {
            throw new BuquageRefuse($sondages->messageDeBlocage($sondage));
        }
    }

    /**
     * Les consos que ce client ne peut pas prendre (alcool pour un compte
     * « sans alcool », § 2.6).
     *
     * @param  Collection<int, Produit>  $produits
     * @return Collection<int, Produit>
     */
    public function produitsRefusesPour(Pg $client, Collection $produits): Collection
    {
        if ($client->avec_alcool) {
            return collect();
        }

        return $produits->filter(fn (Produit $p) => $p->estAlcoolisee())->values();
    }

    /**
     * Blocage automatique au seuil d'alcoolémie (réglage, coupé par défaut).
     *
     * @param  list<LigneBuquage>  $lignes
     *
     * @throws BuquageRefuse
     */
    private function verifierAlcoolemie(Pg $client, array $lignes): void
    {
        if (! Alcoolemie::actif() || (int) Reglages::valeur('alcoolemie.blocage_auto') !== 1) {
            return;
        }

        $statut = $this->alcoolemie->statut($client, array_map(fn (LigneBuquage $l) => [
            'degre_dixiemes' => $l->degreDixiemes,
            'volume_cl' => $l->volumeCl,
            'quantite' => $l->quantite,
        ], $lignes));

        if ($statut->picSiServi !== null && $statut->seuilDepasse()) {
            throw new BuquageRefuse('Seuil d’alcoolémie estimé dépassé après ce service ('.number_format($statut->picSiServi, 2, ',', '').' g/L, seuil '.number_format($statut->seuil, 2, ',', '').' g/L).');
        }
    }

    /**
     * « 2 Kro + 1 Kro » devient « 3 Kro ». Les quantités nulles ou fausses
     * sont ignorées.
     *
     * @param  list<array{id: int, qte: int}>  $panier
     * @return array<int, int> id de la conso => quantité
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
