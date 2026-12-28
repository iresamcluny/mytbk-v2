<?php

namespace App\Livewire\Boutique;

use App\Domaines\Boutique\Boutique;
use App\Domaines\Boutique\BoutiqueArticle;
use App\Domaines\Boutique\BoutiqueRefusee;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Le catalogue de l'e-boutique, pour le C-vis : nom, prix, stock, image,
 * masqué ou non. Un article à 0 de stock (ou masqué) n'est plus visible des
 * acheteurs. Aucune logique ici : tout est dans App\Domaines\Boutique\Boutique.
 */
#[Title('Catalogue de l’e-boutique')]
class Catalogue extends Component
{
    use PiansDeLaBoutique, WithFileUploads;

    /** Nouvel article. */
    public string $nom = '';

    public string $prix = '';

    public string $stock = '0';

    public $nouvelleImage = null;

    /** Articles modifiables : id => ['nom' => , 'prix' => '2,50', 'stock' => 3, 'actif' => true]. */
    public array $edition = [];

    /** Le stock montré à l'ouverture, par article : s'il n'a pas été retapé, on n'y touche pas. */
    #[Locked]
    public array $stocksAffiches = [];

    /** Image choisie par ligne : id => fichier. */
    public array $images = [];

    public ?array $message = null;

    public function ajouter(Boutique $boutique): void
    {
        $pians = $this->pians();
        $this->message = null;

        $centimes = $this->enCentimes($this->prix);
        if ($centimes === null) {
            $this->message = ['type' => 'erreur', 'texte' => 'Indique un prix en euros, par exemple 12,50.'];

            return;
        }

        try {
            // Tout ou rien : une image refusée ne laisse pas un article sans image, donc en double au second essai.
            DB::transaction(function () use ($boutique, $pians, $centimes) {
                $article = $boutique->enregistrerArticle($pians, Auth::user(), ['nom' => $this->nom, 'prix_centimes' => $centimes, 'stock' => max(0, (int) $this->stock)]);
                if ($this->nouvelleImage) {
                    $boutique->changerImage($pians, Auth::user(), $article, $this->nouvelleImage);
                }
            });
        } catch (BoutiqueRefusee $e) {
            $this->message = ['type' => 'erreur', 'texte' => $e->getMessage()];

            return;
        }

        $this->reset('nom', 'prix', 'stock', 'nouvelleImage');
        $this->message = ['type' => 'succes', 'texte' => 'Article ajouté.'];
    }

    public function enregistrer(int $id, Boutique $boutique): void
    {
        $pians = $this->pians();
        $this->message = null;
        $article = BoutiqueArticle::query()->where('pians_id', $pians->id)->findOrFail($id);
        $saisie = $this->edition[$id] ?? null;
        if (! $saisie) {
            return;
        }

        $centimes = $this->enCentimes((string) ($saisie['prix'] ?? ''));
        if ($centimes === null) {
            $this->message = ['type' => 'erreur', 'texte' => 'Indique un prix en euros, par exemple 12,50.'];

            return;
        }

        $stock = max(0, (int) ($saisie['stock'] ?? 0));
        $stockRetape = $stock !== ($this->stocksAffiches[$id] ?? null);

        try {
            $boutique->enregistrerArticle($pians, Auth::user(), [
                'nom' => (string) ($saisie['nom'] ?? ''),
                'prix_centimes' => $centimes,
                'actif' => (bool) ($saisie['actif'] ?? false),
            ] + ($stockRetape ? ['stock' => $stock] : []), $article);
            unset($this->edition[$id]);
            if (! empty($this->images[$id])) {
                $boutique->changerImage($pians, Auth::user(), $article, $this->images[$id]);
                unset($this->images[$id]);
            }
        } catch (BoutiqueRefusee $e) {
            $this->message = ['type' => 'erreur', 'texte' => $e->getMessage()];

            return;
        }

        $this->message = ['type' => 'succes', 'texte' => $article->nom.' : enregistré.'];
    }

    public function retirerImage(int $id, Boutique $boutique): void
    {
        $pians = $this->pians();
        $article = BoutiqueArticle::query()->where('pians_id', $pians->id)->findOrFail($id);
        $boutique->changerImage($pians, Auth::user(), $article, null);
        $this->message = ['type' => 'succes', 'texte' => 'Image retirée.'];
    }

    private function pians()
    {
        return $this->piansDeLaBoutique();
    }

    /** « 12,50 » ou « 12.5 » → 1250 ; null si ce n'est pas un montant. */
    private function enCentimes(string $saisie): ?int
    {
        $saisie = str_replace([' ', ','], ['', '.'], trim($saisie));
        if (! preg_match('/^\d{1,5}(\.\d{1,2})?$/', $saisie)) {
            return null;
        }

        return (int) round(((float) $saisie) * 100);
    }

    public function render(Boutique $boutique)
    {
        $pians = $this->pians();
        $articles = $boutique->catalogueComplet($pians);

        // Les champs modifiables partent de ce qui est enregistré, sans écraser ce qu'on est en train de taper.
        foreach ($articles as $a) {
            if (! isset($this->edition[$a->id])) {
                $this->edition[$a->id] = [
                    'nom' => $a->nom,
                    'prix' => number_format($a->prix_centimes / 100, 2, ',', ''),
                    'stock' => $a->stock,
                    'actif' => $a->actif,
                ];
                $this->stocksAffiches[$a->id] = $a->stock;
            }
        }

        return view('ecrans.boutique.catalogue', ['pians' => $pians, 'articles' => $articles]);
    }
}
