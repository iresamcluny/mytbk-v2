<?php

namespace App\Livewire\CarteBleue;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\LecteurTableur;
use App\Domaines\CarteBleue\CarteBleue;
use App\Domaines\CarteBleue\CarteBleueRefusee;
use App\Domaines\CarteBleue\DepenseCb;
use App\Domaines\CarteBleue\LigneReleve;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Le relevé bancaire de la carte bleue : on importe le CSV de la banque (avec
 * aperçu), chaque débit est rapproché d'une dépense déclarée, et on voit ce
 * qui ne correspond pas. Logique : App\Domaines\CarteBleue\CarteBleue.
 */
#[Title('Relevé bancaire')]
class Releve extends Component
{
    use RoleCarteBleue;
    use WithFileUploads;

    public $fichier = null;

    public string $contenuImport = '';

    public string $nomImport = '';

    public string $carteId = '';

    public string $filtre = 'sans_depense';

    /** @var array<int|string, string> dépense choisie à la main, par ligne du relevé */
    public array $choix = [];

    public ?string $erreur = null;

    private const PAR_PAGE = 50;

    #[Locked]
    public int $limite = self::PAR_PAGE;

    public function updatedFiltre(): void
    {
        $this->limite = self::PAR_PAGE;
    }

    public function voirPlus(): void
    {
        $this->limite += self::PAR_PAGE;
    }

    public function mount(): void
    {
        $this->roleCb(Permission::GererCarteBleue);
    }

    private function agir(callable $action): void
    {
        $this->erreur = null;
        try {
            $action();
        } catch (CarteBleueRefusee $e) {
            $this->erreur = $e->getMessage();
        }
    }

    public function lireLeFichier(): void
    {
        $this->roleCb(Permission::GererCarteBleue);
        $this->validate(['fichier' => 'file|max:2048|mimes:csv,txt']);
        $this->contenuImport = LecteurTableur::enUtf8((string) file_get_contents($this->fichier->getRealPath()));
        $this->nomImport = $this->fichier->getClientOriginalName();
        $this->fichier = null;
    }

    public function abandonner(): void
    {
        $this->reset('fichier', 'contenuImport', 'nomImport');
    }

    public function importer(CarteBleue $carte): void
    {
        $this->roleCb(Permission::GererCarteBleue);
        $this->agir(function () use ($carte) {
            $releve = $carte->importerReleve(Auth::user(), $this->contenuImport, $this->nomImport, $this->carteId !== '' ? (int) $this->carteId : null);
            $rapprochees = LigneReleve::where('releve_id', $releve->id)->whereNotNull('depense_cb_id')->count();
            $this->abandonner();
            session()->flash('message', "Relevé importé : {$releve->nombre_lignes} débit".($releve->nombre_lignes > 1 ? 's' : '').", dont $rapprochees rapproché".($rapprochees > 1 ? 's' : '').' automatiquement.');
        });
    }

    public function rapprocher(CarteBleue $carte): void
    {
        $this->roleCb(Permission::GererCarteBleue);
        $this->agir(function () use ($carte) {
            $n = $carte->rapprocher(Auth::user());
            session()->flash('message', $n > 0 ? "$n rapprochement".($n > 1 ? 's' : '').' de plus.' : 'Rien de plus à rapprocher.');
        });
    }

    public function rapprocherAMain(int $ligneId, CarteBleue $carte): void
    {
        $this->roleCb(Permission::GererCarteBleue);
        $this->agir(function () use ($ligneId, $carte) {
            $depenseId = (int) ($this->choix[$ligneId] ?? 0);
            if (! $depenseId) {
                throw new CarteBleueRefusee('Choisis la dépense qui correspond à cette ligne.');
            }
            $carte->rapprocherAMain(Auth::user(), LigneReleve::findOrFail($ligneId), DepenseCb::findOrFail($depenseId));
            unset($this->choix[$ligneId]);
        });
    }

    public function defaire(int $ligneId, CarteBleue $carte): void
    {
        $this->roleCb(Permission::GererCarteBleue);
        $this->agir(fn () => $carte->defaireLeRapprochement(Auth::user(), LigneReleve::findOrFail($ligneId)));
    }

    public function exporter(CarteBleue $carte): StreamedResponse
    {
        $role = $this->roleCb(Permission::GererCarteBleue);
        Historique::noter('carte_bleue.export_releve', $role, []);

        return response()->streamDownload(fn () => print ($carte->csvReleve()), 'carte-bleue-releve-'.Horloge::aujourdhui().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render(CarteBleue $carte)
    {
        $this->roleCb(Permission::GererCarteBleue);
        $anomalies = $carte->anomalies();
        $cartes = $carte->cartes();
        $lignes = $this->filtre === 'tout' ? $carte->lignesDuReleve() : $anomalies['sans_depense'];
        $affichees = $lignes->take($this->limite);
        $libres = $carte->depensesLibres();

        return view('ecrans.carte-bleue.releve', [
            'cartes' => $cartes,
            'apercu' => $this->contenuImport !== '' ? $carte->apercuReleve($this->contenuImport, $this->carteId !== '' ? (int) $this->carteId : ($cartes->count() === 1 ? $cartes->first()->id : null)) : null,
            'anomalies' => $anomalies,
            'lignes' => $affichees,
            'restantes' => $lignes->count() - $affichees->count(),
            'aProposer' => $affichees->whereNull('depense_cb_id')->mapWithKeys(fn (LigneReleve $l) => [$l->id => $carte->depensesAProposer($l, $libres)]),
        ]);
    }
}
