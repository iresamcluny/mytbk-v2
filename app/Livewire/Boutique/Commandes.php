<?php

namespace App\Livewire\Boutique;

use App\Domaines\Boutique\Boutique;
use App\Domaines\Boutique\BoutiqueCommande;
use App\Domaines\Boutique\BoutiqueRefusee;
use App\Domaines\Droits\Permission;
use App\Livewire\Service\BarDuModeService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Les commandes de l'e-boutique vues par le C-vis (rôle du pian's en mode
 * service, permission « gérer l'e-boutique ») : à traiter d'abord, avec la
 * date estimée et le lieu de livraison à indiquer, puis « livrée » ou
 * « annuler » (remboursement). Aucune logique ici : tout est dans le domaine.
 */
#[Title('Commandes de l’e-boutique')]
class Commandes extends Component
{
    use BarDuModeService;

    /** Date et lieu saisis, par commande : ['12' => ['date' => '2026-12-24', 'lieu' => 'Foy’s']] */
    public array $livraison = [];

    /** Motif d'annulation saisi, par commande. */
    public array $motifs = [];

    public ?array $message = null;

    public function planifier(int $id, Boutique $boutique): void
    {
        $pians = $this->barAutorise(Permission::GererBoutique);
        $commande = $this->commande($id, $pians->id);
        $saisie = $this->livraison[$id] ?? [];

        if (empty($saisie['date']) || ! strtotime((string) $saisie['date'])) {
            $this->message = ['type' => 'erreur', 'texte' => 'Indique la date estimée de livraison.'];

            return;
        }

        $this->agir(fn () => $boutique->planifier($commande, Auth::user(), $saisie['date'], (string) ($saisie['lieu'] ?? '')), 'Livraison enregistrée, l’acheteur est prévenu.');
    }

    public function livrer(int $id, Boutique $boutique): void
    {
        $pians = $this->barAutorise(Permission::GererBoutique);
        $commande = $this->commande($id, $pians->id);
        $this->agir(fn () => $boutique->livrer($commande, Auth::user()), 'Commande marquée livrée.');
    }

    public function annuler(int $id, Boutique $boutique): void
    {
        $pians = $this->barAutorise(Permission::GererBoutique);
        $commande = $this->commande($id, $pians->id);
        $this->agir(fn () => $boutique->annuler($commande, Auth::user(), $this->motifs[$id] ?? null), 'Commande annulée et remboursée, le stock est remis.');
    }

    private function commande(int $id, int $piansId): BoutiqueCommande
    {
        return BoutiqueCommande::query()->where('pians_id', $piansId)->findOrFail($id);
    }

    private function agir(callable $action, string $succes): void
    {
        try {
            $action();
            $this->message = ['type' => 'succes', 'texte' => $succes];
        } catch (BoutiqueRefusee $e) {
            $this->message = ['type' => 'erreur', 'texte' => $e->getMessage()];
        }
    }

    public function render(Boutique $boutique)
    {
        $pians = $this->barAutorise(Permission::GererBoutique);
        abort_unless($pians->boutique, 403, 'Ce pian’s ne tient pas d’e-boutique.');

        return view('ecrans.boutique.commandes', [
            'pians' => $pians,
            'aSuivre' => $boutique->aSuivre($pians),
            'terminees' => $boutique->terminees($pians),
        ]);
    }
}
