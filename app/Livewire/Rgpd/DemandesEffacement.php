<?php

namespace App\Livewire\Rgpd;

use App\Domaines\Rgpd\DemandeEffacement;
use App\Domaines\Rgpd\DonneesPersonnelles;
use App\Domaines\Rgpd\EffacementRefuse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Admin iresam : demandes d'effacement faites par les PG (§ 2.7). Pour
 * chacune : anonymiser le compte si c'est possible, sinon répondre au PG
 * pourquoi (solde à régler, rôle à quitter…). Réponse due sous un mois.
 */
#[Title('Demandes d’effacement')]
class DemandesEffacement extends Component
{
    /** Réponse saisie, par demande. */
    public array $reponses = [];

    public ?string $erreur = null;

    public function mount(): void
    {
        Gate::authorize('gerer-comptes');
    }

    public function anonymiser(int $demandeId, DonneesPersonnelles $donnees): void
    {
        Gate::authorize('gerer-comptes');
        $this->erreur = null;
        $demande = DemandeEffacement::query()->enAttente()->with('pg')->findOrFail($demandeId);

        try {
            $donnees->anonymiser($demande->pg, Auth::id());
        } catch (EffacementRefuse $e) {
            $this->erreur = $e->getMessage();
        }
    }

    public function refuser(int $demandeId, DonneesPersonnelles $donnees): void
    {
        Gate::authorize('gerer-comptes');
        $this->erreur = null;
        $reponse = trim((string) ($this->reponses[$demandeId] ?? ''));

        if ($reponse === '') {
            $this->erreur = 'Écris la raison : le PG la lira dans « Mes données ».';

            return;
        }

        $donnees->refuserDemande(DemandeEffacement::query()->enAttente()->findOrFail($demandeId), $reponse, Auth::id());
    }

    public function render(DonneesPersonnelles $donnees)
    {
        $demandes = DemandeEffacement::query()->enAttente()->with('pg')->orderBy('demandee_le')->get();

        return view('ecrans.rgpd.demandes-effacement', [
            'demandes' => $demandes->map(fn (DemandeEffacement $d) => [
                'demande' => $d,
                'empechement' => $donnees->empechement($d->pg),
            ]),
        ]);
    }
}
