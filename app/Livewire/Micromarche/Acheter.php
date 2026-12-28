<?php

namespace App\Livewire\Micromarche;

use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Caisse\Produit;
use App\Domaines\Micromarche\AchatRefuse;
use App\Domaines\Micromarche\Micromarche;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Le micromarché sur le téléphone du PG (§ 5 ter) : il scanne ses articles,
 * vérifie son panier, achète, puis peut annuler quelques secondes.
 *
 * L'écran n'a aucune logique d'argent : tout passe par
 * App\Domaines\Micromarche\Micromarche (puis le journal comptable). Le panier
 * est gardé côté serveur et verrouillé : le navigateur ne peut ni le modifier
 * ni envoyer un prix, il ne fait que scanner ou toucher une tuile.
 */
#[Title('Micromarché')]
class Acheter extends Component
{
    /** Plus qu'une vingtaine d'un même article : c'est une faute de frappe, pas un achat. */
    private const QUANTITE_MAX = 20;

    /** @var array<int, int> id de l'article => quantité */
    #[Locked]
    public array $panier = [];

    /** Identifie cet achat : un double appui sur « Acheter » ne débite qu'une fois. */
    #[Locked]
    public string $uuid = '';

    /** Le total montré à l'écran, en centimes : on ne débite pas autre chose sans le dire. */
    #[Locked]
    public int $totalAffiche = 0;

    /** Le dernier achat (ticket) : id du mouvement, lignes, total, solde, annulé ou non. */
    #[Locked]
    public ?array $ticket = null;

    /** Ce que l'écran annonce : ['type' => succes|alerte|erreur, 'texte' => …]. */
    public ?array $message = null;

    /** Recherche dans la liste des articles (pour ceux sans code-barres). */
    public string $recherche = '';

    public function mount(): void
    {
        $this->uuid = (string) Str::uuid();
    }

    // --- Remplir le panier -----------------------------------------------------

    /** Un code arrive de la caméra, de la douchette ou du clavier. */
    public function scanner(string $code, Micromarche $micromarche): void
    {
        if (! $bar = $this->bar($micromarche)) {
            return;
        }

        try {
            $produit = $micromarche->parCode($bar, $code);
        } catch (AchatRefuse $e) {
            $this->signaler('erreur', $e->getMessage());

            return;
        }

        $this->ajouterProduit($produit, $micromarche);
    }

    /** Une tuile de la liste (articles sans code-barres, ou scan qui ne marche pas). */
    public function ajouter(int $id, Micromarche $micromarche): void
    {
        if (! $bar = $this->bar($micromarche)) {
            return;
        }

        if ($produit = Produit::enVente($bar)->whereKey($id)->first()) {
            $this->ajouterProduit($produit, $micromarche);
        }
    }

    public function plus(int $id, Micromarche $micromarche): void
    {
        $this->ajouter($id, $micromarche);
    }

    public function moins(int $id): void
    {
        if (! isset($this->panier[$id])) {
            return;
        }

        $this->panier[$id]--;
        if ($this->panier[$id] <= 0) {
            unset($this->panier[$id]);
        }
        $this->message = null;
    }

    public function retirer(int $id): void
    {
        unset($this->panier[$id]);
        $this->message = null;
    }

    public function vider(): void
    {
        $this->panier = [];
        $this->message = null;
    }

    // --- Acheter, puis annuler ------------------------------------------------

    public function acheter(Micromarche $micromarche, Journal $journal): void
    {
        if (! $this->bar($micromarche)) {
            return;
        }

        // Double appui : le premier achat a vidé le panier, le ticket est déjà là.
        if ($this->panier === [] && $this->ticket) {
            return;
        }

        $pg = Auth::user();
        $panier = collect($this->panier)->map(fn ($qte, $id) => ['id' => $id, 'qte' => $qte])->values()->all();

        try {
            $achat = $micromarche->acheter($pg, $panier, $this->uuid, $this->totalAffiche);
        } catch (AchatRefuse $e) {
            $this->signaler('erreur', $e->getMessage());

            return;
        }

        $lignes = $achat->lignes()->get()->map(fn ($l) => [
            'nom' => $l->libelle,
            'quantite' => $l->quantite,
            'total' => $l->quantite * $l->prix_unitaire_centimes,
        ])->all();

        $this->ticket = [
            'id' => $achat->id,
            'lignes' => $lignes,
            'nombre' => array_sum(array_column($lignes, 'quantite')),
            'total' => -$achat->montant_centimes,
            'solde' => $journal->solde($achat->entite, $pg->id),
            'annule' => false,
            'jusqua' => $achat->enregistre_le->timestamp + (int) Reglages::valeur('micromarche.annulation_secondes'),
        ];
        $this->panier = [];
        $this->recherche = '';
        $this->uuid = (string) Str::uuid();
        $this->message = null;
    }

    public function annulerAchat(Micromarche $micromarche, Journal $journal): void
    {
        $bar = $this->bar($micromarche);
        if (! $bar || ! $this->ticket || $this->ticket['annule']) {
            return;
        }

        $pg = Auth::user();

        try {
            $micromarche->annuler(Mouvement::de($bar->entite)->findOrFail($this->ticket['id']), $pg);
        } catch (AchatRefuse $e) {
            $this->signaler('erreur', $e->getMessage());

            return;
        }

        $this->ticket = array_merge($this->ticket, ['annule' => true, 'solde' => $journal->solde($bar->entite, $pg->id)]);
        $this->signaler('succes', 'Achat annulé : ton compte est recrédité.');
    }

    public function nouvelAchat(): void
    {
        $this->ticket = null;
        $this->message = null;
    }

    // --- Affichage -------------------------------------------------------------

    public function render(Micromarche $micromarche, Journal $journal)
    {
        $bar = $micromarche->bar();
        $pg = Auth::user();

        if (! $bar) {
            return view('ecrans.micromarche.acheter', ['bar' => null]);
        }

        $accessible = $micromarche->accessibleA($pg, $bar);
        $solde = $journal->solde($bar->entite, $pg->id);

        $produits = $micromarche->produits($bar);
        $refuses = $micromarche->refusesPour($pg, $produits)->pluck('id')->all();

        // Un article qui n'est plus en vente sort du panier tout seul : invisible, il bloquait l'achat.
        $this->panier = array_intersect_key($this->panier, $produits->keyBy('id')->all());

        $lignes = [];
        $total = 0;
        foreach ($produits->whereIn('id', array_keys($this->panier)) as $p) {
            $quantite = $this->panier[$p->id];
            $lignes[] = ['produit' => $p, 'quantite' => $quantite, 'total' => $quantite * $p->prix_centimes];
            $total += $quantite * $p->prix_centimes;
        }

        $this->totalAffiche = $total;

        $recherche = Str::lower(trim($this->recherche));
        $tuiles = $recherche === ''
            ? $produits
            : $produits->filter(fn (Produit $p) => str_contains(Str::lower($p->nom.' '.$p->mots_cles), $recherche))->values();

        return view('ecrans.micromarche.acheter', [
            'bar' => $bar,
            'ouvert' => $micromarche->ouvert(),
            'accessible' => $accessible,
            'solde' => $solde,
            'soldeApres' => $solde === null ? null : $solde - $total,
            'resteDuJour' => $micromarche->resteDuJour($bar, $pg),
            'lignes' => $lignes,
            'total' => $total,
            'tuiles' => $tuiles,
            'refuses' => $refuses,
            'secondesPourAnnuler' => $this->ticket && ! $this->ticket['annule'] ? max(0, $this->ticket['jusqua'] - now()->timestamp) : 0,
        ]);
    }

    // --- Détails ---------------------------------------------------------------

    /** Le micromarché, ou rien (et un message) s'il n'existe pas ou si ce PG ne peut pas y acheter. */
    private function bar(Micromarche $micromarche): ?Pians
    {
        $bar = $micromarche->bar();

        if (! $bar || ! $micromarche->accessibleA(Auth::user(), $bar)) {
            $this->signaler('erreur', 'Tu ne peux pas acheter ici avec ce compte.');

            return null;
        }

        return $bar;
    }

    private function ajouterProduit(Produit $produit, Micromarche $micromarche): void
    {
        if ($micromarche->refusesPour(Auth::user(), collect([$produit]))->isNotEmpty()) {
            // Discrétion (§ 2.6) : on ne dit pas pourquoi.
            $this->signaler('erreur', 'Article refusé pour ce compte : '.$produit->nom.'.');

            return;
        }

        if (($this->panier[$produit->id] ?? 0) >= self::QUANTITE_MAX) {
            $this->signaler('alerte', 'Déjà '.self::QUANTITE_MAX.' fois '.$produit->nom.' : c’est le maximum.');

            return;
        }

        $this->panier[$produit->id] = ($this->panier[$produit->id] ?? 0) + 1;
        $this->ticket = null;
        $this->signaler('succes', 'Dans le panier : '.$produit->nom.'.');
    }

    private function signaler(string $type, string $texte): void
    {
        $this->message = ['type' => $type, 'texte' => $texte];
    }
}
