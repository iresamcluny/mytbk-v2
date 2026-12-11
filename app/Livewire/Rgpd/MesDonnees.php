<?php

namespace App\Livewire\Rgpd;

use App\Domaines\Annuaire\GestionComptes;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Rgpd\Charte;
use App\Domaines\Rgpd\DemandeEffacement;
use App\Domaines\Rgpd\DonneesPersonnelles;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Mes données (§ 2.7) : ce que MyTBK garde sur moi, corriger mon prénom et
 * mon nom, télécharger mes données, demander leur effacement.
 *
 * Chaque action se défait : la correction du nom a un bouton « Annuler »,
 * et une demande d'effacement se retire tant qu'elle n'est pas traitée.
 */
#[Title('Mes données')]
class MesDonnees extends Component
{
    public string $prenom = '';

    public string $nom = '';

    public bool $enModification = false;

    /** Valeurs d'avant la dernière correction, pour « Annuler ». */
    public ?array $avantCorrection = null;

    public function modifier(): void
    {
        $pg = Auth::user();
        $this->prenom = (string) $pg->prenom;
        $this->nom = (string) $pg->nom;
        $this->enModification = true;
        $this->resetValidation();
    }

    public function abandonner(): void
    {
        $this->enModification = false;
        $this->resetValidation();
    }

    public function enregistrer(GestionComptes $comptes): void
    {
        $this->validate([
            'prenom' => 'nullable|string|max:80',
            'nom' => 'nullable|string|max:80',
        ]);

        $pg = Auth::user();
        $this->avantCorrection = ['prenom' => $pg->prenom, 'nom' => $pg->nom];
        $comptes->corrigerNomSoiMeme($pg, $this->prenom, $this->nom);
        $this->enModification = false;
    }

    public function annulerCorrection(GestionComptes $comptes): void
    {
        if ($this->avantCorrection) {
            $comptes->corrigerNomSoiMeme(Auth::user(), $this->avantCorrection['prenom'], $this->avantCorrection['nom']);
            $this->avantCorrection = null;
        }
    }

    public function demanderEffacement(DonneesPersonnelles $donnees): void
    {
        $donnees->demanderEffacement(Auth::user());
    }

    public function retirerDemande(DonneesPersonnelles $donnees): void
    {
        $donnees->retirerDemande(Auth::user());
    }

    public function render(Charte $charte, Journal $journal, DonneesPersonnelles $donnees)
    {
        $pg = Auth::user()->fresh(['groupes', 'appartenances.role']);

        $comptes = [];
        foreach (Entite::cases() as $entite) {
            if ($journal->aUnCompte($entite, $pg->id)) {
                $comptes[] = [
                    'entite' => $entite,
                    'mouvements' => Mouvement::de($entite)->where('pg_id', $pg->id)->count(),
                ];
            }
        }

        return view('ecrans.rgpd.mes-donnees', [
            'pg' => $pg,
            'comptes' => $comptes,
            'charteAccepteeLe' => $charte->accepteeLe($pg),
            'demande' => $donnees->demandeEnAttente($pg),
            'dernierRefus' => DemandeEffacement::query()->where('pg_id', $pg->id)->where('decision', 'refuse')->latest('id')->first(),
        ]);
    }
}
