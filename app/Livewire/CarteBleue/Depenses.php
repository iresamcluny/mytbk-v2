<?php

namespace App\Livewire\CarteBleue;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Montant;
use App\Domaines\CarteBleue\BudgetCb;
use App\Domaines\CarteBleue\CarteBleue;
use App\Domaines\CarteBleue\CarteBleueRefusee;
use App\Domaines\CarteBleue\DepenseCb;
use App\Domaines\CarteBleue\PretCarte;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Justificatifs\JustificatifRefuse;
use App\Domaines\Justificatifs\Justificatifs;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * La carte bleue de l'asso : qui l'a, les dépenses déclarées avec leur pièce,
 * la vérification des pièces et les exports. Logique : App\Domaines\CarteBleue.
 */
#[Title('Carte bleue')]
class Depenses extends Component
{
    use RoleCarteBleue;
    use WithFileUploads;

    // Déclarer une dépense
    public string $montant = '';

    public string $date = '';

    public string $commercant = '';

    public string $motif = '';

    public string $budgetId = '';

    public $fichier = null;

    public bool $ticketPerdu = false;

    public string $motifPerdu = '';

    // Remplacer la pièce d'une dépense
    public ?int $depenseAJustifier = null;

    public $fichierPiece = null;

    public bool $ticketPerduPiece = false;

    public string $motifPerduPiece = '';

    // Prêt de la carte
    public string $recherche = '';

    public string $noteDuPret = '';

    // Filtre et vérification
    public string $debut = '';

    public string $fin = '';

    /** @var array<int|string, string> motif « à refaire », par dépense */
    public array $motifs = [];

    public ?string $erreur = null;

    public function mount(): void
    {
        $this->roleCb(Permission::DeclarerDepenseCb, Permission::GererCarteBleue);
        $this->date = now()->toDateString();
        $this->debut = now()->startOfMonth()->toDateString();
        $this->fin = now()->toDateString();
    }

    private function peutGerer(): bool
    {
        return app(CarteBleue::class)->peutGerer(Auth::user());
    }

    private function agir(callable $action): void
    {
        $this->erreur = null;
        try {
            $action();
        } catch (CarteBleueRefusee|JustificatifRefuse $e) {
            $this->erreur = $e->getMessage();
        }
    }

    // --- Déclarer ----------------------------------------------------------------------------

    public function declarer(CarteBleue $carte): void
    {
        $this->roleCb(Permission::DeclarerDepenseCb, Permission::GererCarteBleue);
        $this->agir(function () use ($carte) {
            $montant = Montant::lire($this->montant);
            if ($montant === null) {
                throw new CarteBleueRefusee('Montant illisible. Exemple : 54,20');
            }
            $depense = $carte->declarer(Auth::user(), $montant, $this->date, $this->commercant, $this->motif, $this->budgetId !== '' ? (int) $this->budgetId : null, $this->fichier, $this->ticketPerdu, $this->motifPerdu);
            $this->reset('montant', 'commercant', 'motif', 'budgetId', 'fichier', 'ticketPerdu', 'motifPerdu');
            $this->date = now()->toDateString();
            session()->flash('message', "Dépense n° {$depense->id} déclarée.");
        });
    }

    public function retirer(int $id, CarteBleue $carte): void
    {
        $this->roleCb(Permission::DeclarerDepenseCb, Permission::GererCarteBleue);
        $this->agir(fn () => $carte->retirer(Auth::user(), DepenseCb::findOrFail($id)));
    }

    public function retablir(int $id, CarteBleue $carte): void
    {
        $this->roleCb(Permission::DeclarerDepenseCb, Permission::GererCarteBleue);
        $this->agir(fn () => $carte->retablir(Auth::user(), DepenseCb::findOrFail($id)));
    }

    public function ouvrirPiece(int $id): void
    {
        $this->roleCb(Permission::DeclarerDepenseCb, Permission::GererCarteBleue);
        $this->reset('fichierPiece', 'ticketPerduPiece', 'motifPerduPiece');
        $this->resetErrorBag();
        $this->erreur = null;
        $this->depenseAJustifier = DepenseCb::findOrFail($id)->id;
        $this->modal('piece')->show();
    }

    public function remplacerLaPiece(CarteBleue $carte): void
    {
        $this->roleCb(Permission::DeclarerDepenseCb, Permission::GererCarteBleue);
        $this->agir(function () use ($carte) {
            $depense = DepenseCb::findOrFail((int) $this->depenseAJustifier);
            $carte->remplacerLaPiece(Auth::user(), $depense, $this->fichierPiece, $this->fichierPiece ? $depense->montant_centimes : null, $this->ticketPerduPiece, $this->motifPerduPiece);
            $this->modal('piece')->close();
            $this->reset('depenseAJustifier', 'fichierPiece', 'ticketPerduPiece', 'motifPerduPiece');
            session()->flash('message', 'Pièce enregistrée.');
        });
    }

    // --- Vérifier les pièces (gestionnaires) ---------------------------------------------------------

    public function verifier(int $id, Justificatifs $justificatifs): void
    {
        $this->roleCb(Permission::GererCarteBleue);
        $this->agir(fn () => $justificatifs->verifier(Auth::user(), DepenseCb::findOrFail($id)->justificatif ?? abort(404)));
    }

    public function demanderUneAutre(int $id, Justificatifs $justificatifs): void
    {
        $this->roleCb(Permission::GererCarteBleue);
        $this->agir(function () use ($id, $justificatifs) {
            $justificatifs->demanderUneAutre(Auth::user(), DepenseCb::findOrFail($id)->justificatif ?? abort(404), $this->motifs[$id] ?? '');
            unset($this->motifs[$id]);
        });
    }

    public function annulerLaDecision(int $id, Justificatifs $justificatifs): void
    {
        $this->roleCb(Permission::GererCarteBleue);
        $this->agir(fn () => $justificatifs->annulerLaDecision(Auth::user(), DepenseCb::findOrFail($id)->justificatif ?? abort(404)));
    }

    // --- Prêt de la carte (gestionnaires) ------------------------------------------------------------------

    public function preter(int $pgId, CarteBleue $carte): void
    {
        $this->roleCb(Permission::GererCarteBleue);
        $this->agir(function () use ($pgId, $carte) {
            $pret = $carte->preter(Auth::user(), Pg::findOrFail($pgId), $this->noteDuPret);
            $this->reset('recherche', 'noteDuPret');
            session()->flash('message', 'La carte est prêtée à '.$pret->detenteur->nomAffiche().'.');
        });
    }

    public function rendre(int $pretId, CarteBleue $carte): void
    {
        $this->roleCb(Permission::GererCarteBleue);
        $this->agir(fn () => $carte->rendre(Auth::user(), PretCarte::findOrFail($pretId)));
    }

    public function annulerLeRetour(int $pretId, CarteBleue $carte): void
    {
        $this->roleCb(Permission::GererCarteBleue);
        $this->agir(fn () => $carte->annulerLeRetour(Auth::user(), PretCarte::findOrFail($pretId)));
    }

    // --- Exports (gestionnaires) -----------------------------------------------------------------------------------

    /** @return array{0: Carbon, 1: Carbon}|null */
    private function periode(): ?array
    {
        try {
            $debut = Carbon::createFromFormat('Y-m-d', $this->debut)->startOfDay();
            $fin = Carbon::createFromFormat('Y-m-d', $this->fin)->endOfDay();
        } catch (\Throwable) {
            $this->erreur = 'Choisis deux dates valides.';

            return null;
        }
        if ($fin->lt($debut)) {
            $this->erreur = 'La fin est avant le début.';

            return null;
        }

        return [$debut, $fin];
    }

    public function exporterCsv(CarteBleue $carte): ?StreamedResponse
    {
        $role = $this->roleCb(Permission::GererCarteBleue);
        if (! ($periode = $this->periode())) {
            return null;
        }
        Historique::noter('carte_bleue.export_depenses', $role, ['debut' => $this->debut, 'fin' => $this->fin]);

        return response()->streamDownload(fn () => print ($carte->csvDepenses($periode[0], $periode[1])), "carte-bleue-depenses-{$this->debut}-{$this->fin}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function telechargerArchive(CarteBleue $carte): ?BinaryFileResponse
    {
        $role = $this->roleCb(Permission::GererCarteBleue);
        if (! ($periode = $this->periode())) {
            return null;
        }
        $archive = $carte->archive($periode[0], $periode[1]);
        if ($archive === null) {
            $this->erreur = 'Aucune pièce (photo ou PDF) sur cette période.';

            return null;
        }
        Historique::noter('carte_bleue.export_archive', $role, ['debut' => $this->debut, 'fin' => $this->fin]);

        return response()->download($archive, "carte-bleue-pieces-{$this->debut}-{$this->fin}.zip")->deleteFileAfterSend();
    }

    public function render(CarteBleue $carte)
    {
        $this->roleCb(Permission::DeclarerDepenseCb, Permission::GererCarteBleue);
        $periode = $this->periode();
        $gere = $this->peutGerer();

        $resultats = collect();
        if ($gere && mb_strlen(trim($this->recherche)) >= 2) {
            $resultats = Pg::query()->whereNull('anonymise_le')->where('etat', EtatCompte::Actif->value)
                ->recherche($this->recherche)->orderBy('buque')->limit(6)->get();
        }

        return view('ecrans.carte-bleue.depenses', [
            'gere' => $gere,
            'detenteur' => $carte->detenteur(),
            'prets' => $gere ? $carte->historiqueDesPrets() : collect(),
            'resultats' => $resultats,
            'budgets' => BudgetCb::where('actif', true)->orderBy('intitule')->get(),
            'depenses' => $periode ? $carte->depenses($periode[0], $periode[1]) : collect(),
        ]);
    }
}
