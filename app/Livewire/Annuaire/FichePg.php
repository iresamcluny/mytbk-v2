<?php

namespace App\Livewire\Annuaire;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\GestionComptes;
use App\Domaines\Annuaire\Groupe;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Historique\Historique;
use App\Domaines\Rgpd\DonneesPersonnelles;
use App\Domaines\Rgpd\EffacementRefuse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Admin iresam : fiche d'un PG (§ 2.5 et 2.6). Désactiver, réactiver,
 * zk un de ses comptes, changer de groupe, droit à l'alcool. Tout est historisé.
 */
#[Title('Fiche PG')]
class FichePg extends Component
{
    public Pg $pg;

    public string $nouvelEtat = '';

    public string $motifEtat = '';

    public string $motifZk = '';

    public string $motifAlcool = '';

    public string $groupeAAjouter = '';

    public string $confirmationEffacement = '';

    public ?string $erreurEffacement = null;

    public function mount(Pg $pg): void
    {
        $this->pg = $pg;
        $this->nouvelEtat = $pg->etat->value;
    }

    public function changerEtat(GestionComptes $comptes): void
    {
        Gate::authorize('gerer-comptes');
        $this->validate([
            'nouvelEtat' => 'required|in:'.implode(',', array_column(EtatCompte::cases(), 'value')),
            'motifEtat' => 'required|string|max:255',
        ], ['motifEtat.required' => 'Un motif est obligatoire.']);

        $etat = EtatCompte::from($this->nouvelEtat);

        if ($refus = $comptes->refusDeChangerLEtat($this->pg, Auth::id())) {
            $this->addError('motifEtat', $refus);

            return;
        }

        $comptes->changerEtat($this->pg, $etat, $this->motifEtat, Auth::id());
        $this->reset('motifEtat');
        session()->flash('message', 'État du compte changé.');
    }

    /** Zk ou dzk un seul compte du PG, Asso ou MP. */
    public function basculerZk(int $entite, GestionComptes $comptes): void
    {
        Gate::authorize('gerer-comptes');
        $this->validate(['motifZk' => 'required|string|max:255'], ['motifZk.required' => 'Un motif est obligatoire.']);
        $entite = Entite::from($entite);
        $zk = ! $this->pg->estZk($entite);

        if ($refus = $comptes->refusDeChangerLeZk($this->pg, $zk, Auth::id())) {
            $this->addError('motifZk', $refus);

            return;
        }

        $comptes->changerZk($this->pg, $entite, $zk, $this->motifZk, Auth::id());
        $this->reset('motifZk');
        session()->flash('message', 'Compte '.$entite->libelle().($zk ? ' zk.' : ' dzk.'));
    }

    public function basculerAlcool(GestionComptes $comptes): void
    {
        Gate::authorize('gerer-comptes');
        $this->validate(['motifAlcool' => 'required|string|max:255'], ['motifAlcool.required' => 'Un motif est obligatoire.']);

        try {
            $comptes->definirDroitAlcool($this->pg, ! $this->pg->avec_alcool, $this->motifAlcool, Auth::id());
        } catch (\InvalidArgumentException $e) {
            $this->addError('motifAlcool', $e->getMessage());

            return;
        }

        $this->pg = $this->pg->fresh();
        $this->reset('motifAlcool');
    }

    public function ajouterAuGroupe(GestionComptes $comptes): void
    {
        Gate::authorize('gerer-comptes');
        $groupe = Groupe::findOrFail($this->groupeAAjouter);
        $comptes->ajouterAuGroupe($this->pg, $groupe, Auth::id());
        $this->reset('groupeAAjouter');
    }

    public function retirerDuGroupe(int $groupeId, GestionComptes $comptes): void
    {
        Gate::authorize('gerer-comptes');
        $comptes->retirerDuGroupe($this->pg, Groupe::findOrFail($groupeId), Auth::id());
    }

    public function ouvrirCompte(int $entite, Journal $journal): void
    {
        Gate::authorize('gerer-comptes');
        $entite = Entite::from($entite);
        $journal->ouvrirCompte($entite, $this->pg->id);
        Historique::noter('compte.entite_ouverte', $this->pg, ['entite' => $entite->libelle()]);
    }

    /** Efface l'identité du PG (RGPD). Irréversible : il faut retaper le numéro du compte. */
    public function anonymiser(DonneesPersonnelles $donnees): void
    {
        Gate::authorize('gerer-comptes');
        $this->erreurEffacement = null;

        if (trim($this->confirmationEffacement) !== (string) $this->pg->id) {
            $this->erreurEffacement = 'Tape le numéro du compte pour confirmer.';

            return;
        }

        try {
            $donnees->anonymiser($this->pg, Auth::id());
        } catch (EffacementRefuse $e) {
            $this->erreurEffacement = $e->getMessage();

            return;
        }

        $this->pg = $this->pg->fresh();
        $this->reset('confirmationEffacement');
        session()->flash('message', 'Compte anonymisé.');
    }

    public function render(Journal $journal, DonneesPersonnelles $donnees)
    {
        $soldes = [];
        foreach (Entite::cases() as $entite) {
            $soldes[] = [
                'entite' => $entite,
                'solde' => $journal->solde($entite, $this->pg->id),
                'absence' => $journal->enModeAbsence($entite, $this->pg->id),
            ];
        }

        return view('ecrans.annuaire.fiche-pg', [
            'empechementEffacement' => $donnees->empechement($this->pg),
            'soldes' => $soldes,
            'etats' => EtatCompte::cases(),
            'groupes' => Groupe::whereNotIn('id', $this->pg->groupes()->pluck('groupes.id'))->orderBy('nom')->get(),
            'sesGroupes' => $this->pg->groupes()->orderBy('nom')->get(),
            'roles' => $this->pg->tousSesRoles(),
            'historique' => Historique::de($this->pg)->with('auteur')->limit(50)->get(),
        ]);
    }
}
