<?php

namespace App\Livewire\Rechargement;

use App\Domaines\Argent\Montant;
use App\Domaines\Caisse\BuquageRefuse;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Caisse\Produit;
use App\Domaines\Droits\ModeService;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Rechargement\CodeQr;
use App\Domaines\Rechargement\RechargementEnLigne;
use App\Domaines\Rechargement\RechargementRefuse;
use App\Domaines\Rechargement\RechargementsEnLigne;
use App\Domaines\Rechargement\StatutRechargementEnLigne;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Faire payer une conso à quelqu'un qui n'a pas de compte, par QR code
 * HelloAsso (même réglage que le rechargement par QR code en caisse).
 * Le serveur choisit les consos ; le client paie sur son téléphone ; une fois
 * le paiement confirmé, la caisse buque le panier sur le « client de passage »
 * (voir ClientDePassage). Logique : RechargementsEnLigne::demarrerPassage.
 */
#[Title('Payer une conso par QR code')]
class PayerSansCompte extends Component
{
    /** Les consos choisies : identifiant de la conso => quantité. */
    public array $quantites = [];

    public string $filtre = '';

    public ?string $erreur = null;

    /** Le paiement affiché (son uuid). */
    public ?string $paiement = null;

    /** Le bar du rôle choisi en mode service, si ce rôle permet d'y buquer (revérifié à chaque action). */
    private function bar(): Pians
    {
        $appartenance = app(ModeService::class)->actif(Auth::user());
        $bar = $appartenance?->role->pians;

        abort_unless(
            $bar && $bar->actif && in_array(Permission::Buquer->value, $appartenance->niveau->permissions, true),
            403,
            'Passe en mode service avec le rôle d’un bar où tu sers.',
        );

        return $bar;
    }

    private function enCours(): ?RechargementEnLigne
    {
        return $this->paiement
            ? RechargementEnLigne::query()->where('uuid', $this->paiement)->where('demande_par_pg_id', Auth::id())->where('origine', RechargementEnLigne::ORIGINE_PASSAGE)->first()
            : null;
    }

    public function plus(int $id): void
    {
        $this->quantites[$id] = min(99, ($this->quantites[$id] ?? 0) + 1);
    }

    public function moins(int $id): void
    {
        $reste = ($this->quantites[$id] ?? 0) - 1;
        if ($reste > 0) {
            $this->quantites[$id] = $reste;
        } else {
            unset($this->quantites[$id]);
        }
    }

    public function vider(): void
    {
        $this->quantites = [];
    }

    public function afficher(RechargementsEnLigne $rechargements): void
    {
        $bar = $this->bar();
        $this->erreur = null;

        $panier = [];
        foreach ($this->quantites as $id => $qte) {
            $panier[] = ['id' => (int) $id, 'qte' => (int) $qte];
        }

        try {
            $this->paiement = $rechargements->demarrerPassage($bar, $panier, Auth::user())->uuid;
        } catch (RechargementRefuse $e) {
            $this->erreur = $e->getMessage();
        }
    }

    /** Appelé toutes les quelques secondes pendant que le QR code est affiché. */
    public function verifier(RechargementsEnLigne $rechargements): void
    {
        $this->bar();
        $rechargement = $this->enCours();
        if ($rechargement && ($rechargement->statut === StatutRechargementEnLigne::EnAttente || ($rechargement->estPaye() && $rechargement->buquage_id === null))) {
            $rechargements->verifier($rechargement);
        }
    }

    public function abandonner(RechargementsEnLigne $rechargements): void
    {
        $this->bar();
        if ($rechargement = $this->enCours()) {
            $rechargements->abandonner($rechargement, Auth::user());
        }
        $this->reset('paiement');
    }

    public function nouveau(): void
    {
        $this->reset('paiement', 'quantites', 'erreur', 'filtre');
    }

    public function render(RechargementsEnLigne $rechargements)
    {
        $bar = $this->bar();
        $enCours = $this->enCours();
        $produits = Produit::enVente($bar)->get();

        $total = 0;
        $panier = [];
        foreach ($this->quantites as $id => $qte) {
            if ($produit = $produits->firstWhere('id', $id)) {
                $total += $produit->prix_centimes * $qte;
                $panier[] = ['nom' => $produit->nom, 'qte' => $qte];
            }
        }

        $filtre = mb_strtolower(trim($this->filtre));

        return view('ecrans.rechargement.payer-sans-compte', [
            'bar' => $bar,
            'ouvert' => $rechargements->qrEnCaisseOuvert($bar),
            'produits' => $filtre === '' ? $produits : $produits->filter(fn (Produit $p) => str_contains(mb_strtolower($p->nom), $filtre)),
            'total' => $total,
            'nombre' => array_sum($this->quantites),
            'enCours' => $enCours,
            'servi' => $enCours?->panier ? collect($enCours->panier)->map(fn ($l) => $l['qte'].' '.($produits->firstWhere('id', $l['id'])?->nom ?? 'conso'))->join(', ') : null,
            'codeQr' => $enCours?->statut === StatutRechargementEnLigne::EnAttente && $enCours->lien_paiement ? CodeQr::svg($enCours->lien_paiement) : null,
        ]);
    }
}
