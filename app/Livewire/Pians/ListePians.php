<?php

namespace App\Livewire\Pians;

use App\Domaines\Argent\Entite;
use App\Domaines\Caisse\Caisse;
use App\Domaines\Caisse\EnrolementCaisse;
use App\Domaines\Commandes\CommandeRefusee;
use App\Domaines\Commandes\Commandes;
use App\Domaines\Commandes\ServiceCommandes;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Admin iresam : bars et services (pian's), et leurs caisses (§ 2.3).
 */
#[Title('Bars et caisses')]
class ListePians extends Component
{
    public string $nom = '';

    public string $entite = '1';

    public bool $aUneCaisse = false;

    /** Code d'enregistrement affiché une seule fois : [caisse_id => code] */
    public array $codes = [];

    /** Le droit est vérifié dans la route ET ici, à chaque action (règle d'organisation du dépôt). */
    public function boot(): void
    {
        Gate::authorize('admin-iresam');
    }

    public function creer(): void
    {
        $this->validate([
            'nom' => 'required|string|max:60|unique:pians,nom',
            'entite' => 'required|in:1,2',
        ]);

        $pians = Pians::create([
            'nom' => $this->nom,
            'slug' => Str::slug($this->nom),
            'entite' => Entite::from((int) $this->entite),
            'a_une_caisse' => $this->aUneCaisse,
        ]);
        Historique::noter('pians.cree', $pians, ['entite' => $pians->entite->libelle(), 'a_une_caisse' => $this->aUneCaisse]);

        $this->reset('nom', 'aUneCaisse');
    }

    public function basculerCaisse(int $id): void
    {
        $pians = Pians::findOrFail($id);
        $pians->update(['a_une_caisse' => ! $pians->a_une_caisse]);
        Historique::noter('pians.caisse', $pians, ['a_une_caisse' => $pians->a_une_caisse]);
    }

    /** Le module Commandes (§ 5) : ce pian's prend des commandes par tickets (service burger…). */
    public function activerCommandes(int $id, Commandes $commandes): void
    {
        $pians = Pians::findOrFail($id);
        $prefixe = Str::upper(Str::substr(Str::ascii($pians->nom), 0, 1)) ?: 'B';
        if (! preg_match('/^[A-Z0-9]$/', $prefixe)) {
            $prefixe = 'B';
        }

        try {
            $commandes->activerService($pians, Auth::user(), $prefixe);
        } catch (CommandeRefusee $e) {
            session()->flash('erreur', $e->getMessage());
        }
    }

    /** L'e-boutique : ce pian's tient (ou ne tient plus) la boutique du C-vis. Réservé aux admins iresam (la page l'est). */
    public function basculerBoutique(int $id): void
    {
        $pians = Pians::findOrFail($id);
        $pians->update(['boutique' => ! $pians->boutique]);
        Historique::noter('pians.boutique', $pians, ['boutique' => $pians->boutique]);
    }

    /** Le Repro (photocopies) : ce pian's le vend, ou plus. Les prix saisis sont gardés. */
    public function basculerRepro(int $id): void
    {
        $pians = Pians::findOrFail($id);
        $pians->update(['repro' => ! $pians->repro]);
        Historique::noter('pians.repro', $pians, ['repro' => $pians->repro]);
    }

    public function ajouterPoste(int $piansId): void
    {
        $pians = Pians::findOrFail($piansId);
        $caisse = $pians->caisses()->create(['nom' => 'Caisse '.$pians->nom.' '.($pians->caisses()->count() + 1)]);
        Historique::noter('caisse.creee', $caisse);
    }

    public function genererCode(int $caisseId, EnrolementCaisse $enrolement): void
    {
        $this->codes[$caisseId] = $enrolement->genererCode(Auth::user(), Caisse::findOrFail($caisseId));
    }

    public function retirerPc(int $caisseId, EnrolementCaisse $enrolement): void
    {
        $enrolement->retirerLePc(Auth::user(), Caisse::findOrFail($caisseId));
    }

    public function render()
    {
        return view('ecrans.pians.liste-pians', [
            'pians' => Pians::with('caisses')->orderBy('entite')->orderBy('nom')->get(),
            'servicesDeCommandes' => ServiceCommandes::pluck('prefixe', 'pians_id')->all(),
        ]);
    }
}
