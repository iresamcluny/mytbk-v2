<?php

namespace App\Livewire\Argent;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\RecherchePg;
use App\Domaines\Argent\AnnulationsDuTresorier;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\HistoriqueDuPg;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\Solde;
use App\Domaines\Pians\Pians;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * L'historique d'un compte d'entité (d'un PG, d'un bar ou tout) et
 * l'annulation par le trésorier. Logique : App\Domaines\Argent\AnnulationsDuTresorier.
 */
#[Title('Historique des comptes')]
class HistoriqueDesComptes extends Component
{
    use RoleDeTresorier;

    private const PAR_PAGE = 50;

    private const LIMITE_MAX = 1000;

    #[Url]
    public string $pg = '';

    #[Url]
    public string $bar = '';

    public string $recherche = '';

    public int $limite = self::PAR_PAGE;

    /** Le mouvement qu'on est en train d'annuler. */
    public ?int $aAnnuler = null;

    public string $motif = '';

    public ?string $erreur = null;

    public function mount(): void
    {
        $this->entite = (string) $this->entiteChoisie()->value;
    }

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['entite', 'bar'], true)) {
            $this->limite = self::PAR_PAGE;
            $this->aAnnuler = null;
        }
    }

    public function choisirPg(int $id): void
    {
        $this->pg = (string) $id;
        $this->recherche = '';
        $this->limite = self::PAR_PAGE;
        $this->aAnnuler = null;
    }

    public function oublierPg(): void
    {
        $this->pg = '';
        $this->aAnnuler = null;
    }

    public function voirPlus(): void
    {
        $this->limite = min($this->limite + self::PAR_PAGE, self::LIMITE_MAX);
    }

    public function preparer(int $id): void
    {
        $this->aAnnuler = $id;
        $this->motif = '';
        $this->erreur = null;
    }

    public function renoncer(): void
    {
        $this->aAnnuler = null;
    }

    public function annuler(AnnulationsDuTresorier $annulations): void
    {
        $entite = $this->entiteChoisie();
        $this->erreur = null;
        $mouvement = Mouvement::de($entite)->findOrFail($this->aAnnuler);

        try {
            $annulations->annuler(Auth::user(), $mouvement, $this->motif);
        } catch (OperationRefusee $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        $this->aAnnuler = null;
        $this->motif = '';
        session()->flash('message', 'Ligne annulée : le compte est corrigé.');
    }

    public function render(AnnulationsDuTresorier $annulations)
    {
        $entite = $this->entiteChoisie();
        $pg = ctype_digit($this->pg) ? Pg::find((int) $this->pg) : null;
        $bar = ctype_digit($this->bar) ? (int) $this->bar : null;
        $lignes = $annulations->historique($entite, $pg?->id, $bar, $this->limite);

        return view('ecrans.argent.historique-des-comptes', [
            'entites' => $this->entites(),
            'entiteChoisie' => $entite,
            'pgChoisi' => $pg,
            // Les lignes de l'ancien Buqueur de ce PG, sur ce compte (lecture seule).
            'anciens' => $pg ? app(HistoriqueDuPg::class)->anciens($pg->id, $this->limite, $entite) : collect(),
            // Les lignes de l'ancien Buqueur de ce PG, sur ce compte (lecture seule).
            'anciens' => $pg ? app(HistoriqueDuPg::class)->anciens($pg->id, $this->limite, $entite) : collect(),
            'solde' => $pg ? Solde::de($entite)->whereKey($pg->id)->value('solde_centimes') : null,
            'bars' => Pians::where('entite', $entite->value)->orderBy('nom')->get(),
            'resultats' => RecherchePg::assezLongue($this->recherche) ? Pg::query()->whereNull('anonymise_le')->recherche($this->recherche)->limit(5)->get() : collect(),
            'lignes' => $lignes,
            'peutVoirPlus' => $lignes->count() === $this->limite && $this->limite < self::LIMITE_MAX,
            'motifMax' => AnnulationsDuTresorier::MOTIF_MAX,
        ]);
    }
}
