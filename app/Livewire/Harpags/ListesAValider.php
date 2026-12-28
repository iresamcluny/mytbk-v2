<?php

namespace App\Livewire\Harpags;

use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Droits\Permission;
use App\Domaines\Harpags\BuquageServiceRefuse;
use App\Domaines\Harpags\ListeBuquage;
use App\Domaines\Harpags\ListesDeBuquage;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Côté harpag's : les listes envoyées par les bars de l'entité de la série.
 * On corrige les quantités, puis on valide (tout ou rien), on refuse avec un
 * motif, ou on annule une liste déjà validée (§ 4.1).
 */
#[Title('Listes à valider')]
class ListesAValider extends Component
{
    use RoleHarpagsDuModeService;

    /** @var array<int|string, string> motif pour les comptes bloqués, par liste */
    public array $motifsBloques = [];

    /** @var array<int|string, string> motif de refus, par liste */
    public array $motifsRefus = [];

    public ?string $erreur = null;

    public function mount(): void
    {
        $this->roleAutorise(Permission::ValiderListesHarpags);
    }

    public function changerQuantite(int $listeId, int $pgId, string $quantite, ListesDeBuquage $listes): void
    {
        $this->roleAutorise(Permission::ValiderListesHarpags);
        $this->agir(function () use ($listeId, $pgId, $quantite, $listes) {
            // Une case vidée ou « 1,5 » ne veut pas dire 0 : le PG sortirait de la liste sans que personne le voie.
            if (! ctype_digit(trim($quantite))) {
                throw new BuquageServiceRefuse('Écris une quantité entière (0 retire le PG de la liste).');
            }
            $listes->changerQuantite(Auth::user(), ListeBuquage::findOrFail($listeId), $pgId, (int) $quantite);
        });
    }

    public function valider(int $listeId, ListesDeBuquage $listes): void
    {
        $this->roleAutorise(Permission::ValiderListesHarpags);
        $this->agir(function () use ($listeId, $listes) {
            $lot = $listes->valider(Auth::user(), ListeBuquage::findOrFail($listeId), $this->motifsBloques[$listeId] ?? null);
            session()->flash('message', "Liste n° $listeId validée : {$lot->nombre_lignes} PG buqués. Tu peux l’annuler d’un bloc dans l’historique.");
        });
    }

    public function refuser(int $listeId, ListesDeBuquage $listes): void
    {
        $this->roleAutorise(Permission::ValiderListesHarpags);
        $this->agir(function () use ($listeId, $listes) {
            $listes->refuser(Auth::user(), ListeBuquage::findOrFail($listeId), $this->motifsRefus[$listeId] ?? '');
            session()->flash('message', "Liste n° $listeId refusée.");
        });
    }

    public function annuler(int $listeId, ListesDeBuquage $listes): void
    {
        $this->roleAutorise(Permission::ValiderListesHarpags);
        $this->agir(function () use ($listeId, $listes) {
            $nombre = $listes->annuler(Auth::user(), ListeBuquage::findOrFail($listeId));
            session()->flash('message', "Liste n° $listeId annulée : $nombre PG recrédités.");
        });
    }

    private function agir(callable $action): void
    {
        $this->erreur = null;

        try {
            $action();
        } catch (OperationRefusee $e) {
            $this->erreur = $e->getMessage();
        }
    }

    public function render(ListesDeBuquage $listes)
    {
        $role = $this->roleAutorise(Permission::ValiderListesHarpags);

        return view('ecrans.harpags.listes-a-valider', [
            'role' => $role,
            'enAttente' => $listes->enAttente($role->entite)->map(fn (ListeBuquage $l) => [
                'liste' => $l,
                'apercu' => $listes->apercu($l, $this->motifsBloques[$l->id] ?? null),
            ]),
            'deja' => $listes->deja($role->entite),
        ]);
    }
}
