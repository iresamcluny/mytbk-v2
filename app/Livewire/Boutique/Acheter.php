<?php

namespace App\Livewire\Boutique;

use App\Domaines\Argent\Journal;
use App\Domaines\Boutique\Boutique;
use App\Domaines\Boutique\BoutiqueRefusee;
use App\Domaines\Boutique\StatutBoutique;
use App\Domaines\Droits\Permission;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * L'e-boutique du C-vis côté acheteur : des grandes tuiles (image, nom, prix),
 * un panier, une commande payée tout de suite, puis le suivi (date estimée et
 * lieu de livraison indiqués par le C-vis). Pas de page produit.
 *
 * Aucune logique ici : tout passe par App\Domaines\Boutique\Boutique, qui
 * relit les prix et les stocks et passe par le journal comptable. Le panier
 * est verrouillé : le navigateur n'envoie jamais un prix.
 */
#[Title('E-boutique du C-vis')]
class Acheter extends Component
{
    /** @var array<int, int> id de l'article => quantité */
    #[Locked]
    public array $panier = [];

    /** Identifie cette commande : un double appui sur « Commander » ne débite qu'une fois. */
    #[Locked]
    public string $uuid = '';

    /** Le total montré à l'écran, en centimes : on ne débite pas autre chose sans le dire. */
    #[Locked]
    public int $totalAffiche = 0;

    /** ['type' => succes|erreur, 'texte' => …] */
    public ?array $message = null;

    public function mount(Boutique $boutique): void
    {
        abort_unless($boutique->droitDAcheter(Auth::user()), 403, 'Il te faut la permission « '.Permission::AcheterALaBoutique->libelle().' », donnée par un rôle : demande-la à un admin.');
        $this->uuid = (string) Str::uuid();
    }

    public function ajouter(int $id, Boutique $boutique): void
    {
        $this->message = null;
        $article = $this->articleEnVente($id, $boutique);
        if (! $article) {
            $this->message = ['type' => 'erreur', 'texte' => 'Cet article n’est plus en vente.'];
            unset($this->panier[$id]);

            return;
        }

        $voulu = ($this->panier[$id] ?? 0) + 1;
        if ($voulu > min($article->stock, Boutique::QUANTITE_MAX)) {
            $this->message = ['type' => 'erreur', 'texte' => $article->stock < Boutique::QUANTITE_MAX ? 'Il n’en reste que '.$article->stock.'.' : 'Pas plus de '.Boutique::QUANTITE_MAX.' d’un même article.'];

            return;
        }
        $this->panier[$id] = $voulu;
    }

    public function retirer(int $id): void
    {
        $this->message = null;
        if (! isset($this->panier[$id])) {
            return;
        }
        if (--$this->panier[$id] < 1) {
            unset($this->panier[$id]);
        }
    }

    public function vider(): void
    {
        $this->panier = [];
        $this->message = null;
    }

    public function commander(Boutique $boutique): void
    {
        $lignes = collect($this->panier)->map(fn (int $qte, int $id) => ['article_id' => $id, 'qte' => $qte])->values()->all();

        try {
            $boutique->commander(Auth::user(), $lignes, $this->uuid, $this->totalAffiche);
        } catch (BoutiqueRefusee $e) {
            $this->message = ['type' => 'erreur', 'texte' => $e->getMessage()];

            return;
        }

        $this->panier = [];
        $this->uuid = (string) Str::uuid();
        $this->message = ['type' => 'succes', 'texte' => 'Commande passée et payée. Le C-vis t’indiquera la date et le lieu de livraison.'];
    }

    public function annuler(int $id, Boutique $boutique): void
    {
        $commande = $boutique->dePg(Auth::user())->firstWhere('id', $id);
        abort_unless($commande, 404);

        try {
            $boutique->annuler($commande, Auth::user());
        } catch (BoutiqueRefusee $e) {
            $this->message = ['type' => 'erreur', 'texte' => $e->getMessage()];

            return;
        }
        $this->message = ['type' => 'succes', 'texte' => 'Commande annulée, tu es remboursé.'];
    }

    private function articleEnVente(int $id, Boutique $boutique)
    {
        $pians = $boutique->pians();

        return $pians ? $boutique->catalogue($pians)->firstWhere('id', $id) : null;
    }

    public function render(Boutique $boutique, Journal $journal)
    {
        $pg = Auth::user();
        $pians = $boutique->pians();
        $articles = $pians ? $boutique->catalogue($pians)->keyBy('id') : collect();

        // Un article qui n'est plus en vente sort du panier tout seul.
        $this->panier = array_intersect_key($this->panier, $articles->all());
        $lignes = collect($this->panier)->map(fn (int $qte, int $id) => ['article' => $articles[$id], 'qte' => $qte])->values();

        $this->totalAffiche = $lignes->sum(fn ($l) => $l['qte'] * $l['article']->prix_centimes);

        return view('ecrans.boutique.acheter', [
            'pians' => $pians,
            'accessible' => $boutique->peutAcheter($pg),
            'pg' => $pg,
            'articles' => $articles->values(),
            'lignes' => $lignes,
            'total' => $this->totalAffiche,
            'solde' => $pians ? $journal->solde($pians->entite, $pg->id) : null,
            'commandes' => $boutique->dePg($pg),
            'enCours' => StatutBoutique::enCours(),
        ]);
    }
}
