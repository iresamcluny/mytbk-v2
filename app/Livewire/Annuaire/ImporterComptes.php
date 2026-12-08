<?php

namespace App\Livewire\Annuaire;

use App\Domaines\Annuaire\ImportComptes;
use App\Domaines\Annuaire\ImportDeComptes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use RuntimeException;

/**
 * Admin iresam : création de comptes en masse par import CSV (§ 2.5).
 * Aperçu obligatoire, tout ou rien, lot annulable.
 */
#[Title('Importer des comptes')]
class ImporterComptes extends Component
{
    use WithFileUploads;

    public $fichier;

    public ?string $expire_le = null;

    public ?array $apercu = null;

    public function analyser(ImportDeComptes $import): void
    {
        Gate::authorize('gerer-comptes');
        $this->validate([
            'fichier' => 'required|file|max:2048|mimes:csv,txt',
            'expire_le' => 'nullable|date|after:today',
        ]);

        $resultat = $import->apercu($this->fichier->get());

        $this->apercu = [
            'erreur_globale' => $resultat['erreur_globale'],
            'totaux' => $resultat['totaux'],
            'lignes' => array_map(fn ($l) => [
                'numero' => $l->numero,
                'statut' => $l->statut(),
                'nom' => trim($l->valeur('prenom').' '.$l->valeur('nom')),
                'buque' => trim($l->valeur('buque').' '.$l->valeur('fams')),
                'mail' => $l->valeur('mail'),
                'entites' => implode(', ', array_map(fn ($e) => $e->libelle(), $l->entites)),
                'messages' => [...$l->erreurs, ...$l->avertissements],
            ], $resultat['lignes']),
        ];
    }

    public function importer(ImportDeComptes $import): void
    {
        Gate::authorize('gerer-comptes');
        $this->validate(['fichier' => 'required|file']);

        try {
            $lot = $import->importer(
                $this->fichier->get(),
                $this->fichier->getClientOriginalName(),
                Auth::user(),
                $this->expire_le ? Carbon::parse($this->expire_le) : null,
            );
        } catch (RuntimeException $e) {
            $this->addError('fichier', $e->getMessage());

            return;
        }

        $this->reset('fichier', 'apercu', 'expire_le');
        session()->flash('message', "{$lot->nombre_comptes} compte(s) créé(s) (lot n° {$lot->id}). Chacun a reçu un mail pour choisir son mot de passe.");
    }

    public function annulerLot(int $id, ImportDeComptes $import): void
    {
        Gate::authorize('gerer-comptes');

        try {
            $r = $import->annuler(ImportComptes::findOrFail($id), Auth::user());
            session()->flash('message', "Lot annulé : {$r['supprimes']} compte(s) supprimé(s), {$r['desactives']} désactivé(s) car ils ont déjà de l’historique.");
        } catch (RuntimeException $e) {
            session()->flash('message', $e->getMessage());
        }
    }

    public function render()
    {
        return view('ecrans.annuaire.importer-comptes', [
            'lots' => ImportComptes::with('auteur')->latest('id')->limit(20)->get(),
        ]);
    }
}
