<?php

namespace App\Livewire\CarteBleue;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\RecherchePg;
use App\Domaines\Argent\Montant;
use App\Domaines\CarteBleue\BudgetCb;
use App\Domaines\CarteBleue\CarteBancaire;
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

    public string $carteId = '';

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

    public string $carteDuPret = '';

    // Ajouter une carte
    public string $nomCarte = '';

    public string $chiffresCarte = '';

    // Filtre et vérification
    public string $debut = '';

    public string $fin = '';

    /** @var array<int|string, string> motif « à refaire », par dépense */
    public array $motifs = [];

    public ?string $erreur = null;

    public function mount(): void
    {
        $this->acces();
        $this->date = Horloge::aujourdhui();
        $this->debut = Horloge::local(now())->startOfMonth()->toDateString();
        $this->fin = Horloge::aujourdhui();
    }

    /** Un rôle de l'asso qui déclare ou gère la carte, ou le PG qui l'a en ce moment (sans mode service). */
    private function acces(): void
    {
        abort_unless(app(CarteBleue::class)->peutDeclarer(Auth::user()), 403, 'Il faut un rôle de l’asso pour la carte bleue, ou l’avoir empruntée.');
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
        $this->acces();
        $this->agir(function () use ($carte) {
            $montant = Montant::lire($this->montant);
            if ($montant === null) {
                throw new CarteBleueRefusee('Montant illisible. Exemple : 54,20');
            }
            $depense = $carte->declarer(Auth::user(), $montant, $this->date, $this->commercant, $this->motif, $this->budgetId !== '' ? (int) $this->budgetId : null, $this->fichier, $this->ticketPerdu, $this->motifPerdu, $this->carteId !== '' ? (int) $this->carteId : null);
            $this->reset('montant', 'commercant', 'motif', 'budgetId', 'fichier', 'ticketPerdu', 'motifPerdu');
            $this->date = Horloge::aujourdhui();
            // Une dépense du mois dernier doit se voir dans la liste, sinon elle paraît perdue.
            $this->debut = min($this->debut, $depense->depense_le->toDateString());
            session()->flash('message', "Dépense n° {$depense->id} déclarée.");
        });
    }

    public function retirer(int $id, CarteBleue $carte): void
    {
        $this->acces();
        $this->agir(fn () => $carte->retirer(Auth::user(), DepenseCb::findOrFail($id)));
    }

    public function retablir(int $id, CarteBleue $carte): void
    {
        $this->acces();
        $this->agir(fn () => $carte->retablir(Auth::user(), DepenseCb::findOrFail($id)));
    }

    public function ouvrirPiece(int $id): void
    {
        $this->acces();
        $this->reset('fichierPiece', 'ticketPerduPiece', 'motifPerduPiece');
        $this->resetErrorBag();
        $this->erreur = null;
        $this->depenseAJustifier = DepenseCb::findOrFail($id)->id;
        $this->modal('piece')->show();
    }

    public function remplacerLaPiece(CarteBleue $carte): void
    {
        $this->acces();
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
            $pret = $carte->preter(Auth::user(), Pg::findOrFail($pgId), $this->noteDuPret, $this->carteDuPret !== '' ? (int) $this->carteDuPret : null);
            $this->reset('recherche', 'noteDuPret');
            session()->flash('message', 'La carte est prêtée à '.$pret->detenteur->nomAffiche().'.');
        });
    }

    public function ajouterUneCarte(CarteBleue $carte): void
    {
        $this->roleCb(Permission::GererCarteBleue);
        $this->agir(function () use ($carte) {
            $nouvelle = $carte->ajouterUneCarte(Auth::user(), $this->nomCarte, $this->chiffresCarte);
            $this->reset('nomCarte', 'chiffresCarte');
            session()->flash('message', "Carte « {$nouvelle->libelle()} » ajoutée.");
        });
    }

    public function basculerLaCarte(int $id, CarteBleue $carte): void
    {
        $this->roleCb(Permission::GererCarteBleue);
        $this->agir(fn () => $carte->basculerLaCarte(Auth::user(), CarteBancaire::findOrFail($id)));
    }

    public function rendre(int $pretId, CarteBleue $carte): void
    {
        $this->acces();
        $this->agir(fn () => $carte->rendre(Auth::user(), PretCarte::findOrFail($pretId)));
    }

    public function annulerLeRetour(int $pretId, CarteBleue $carte): void
    {
        $this->acces();
        $this->agir(fn () => $carte->annulerLeRetour(Auth::user(), PretCarte::findOrFail($pretId)));
    }

    public function validerLeRetour(int $pretId, CarteBleue $carte): void
    {
        $this->roleCb(Permission::GererCarteBleue);
        $this->agir(function () use ($pretId, $carte) {
            $carte->validerLeRetour(Auth::user(), PretCarte::findOrFail($pretId));
            session()->flash('message', 'Retour validé : le prêt est clos.');
        });
    }

    public function annulerLaValidation(int $pretId, CarteBleue $carte): void
    {
        $this->roleCb(Permission::GererCarteBleue);
        $this->agir(fn () => $carte->annulerLaValidation(Auth::user(), PretCarte::findOrFail($pretId)));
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

    /** Les photos d'une année ne tiennent pas dans une réponse Livewire : l'archive a sa propre adresse. */
    public function telechargerArchive(CarteBleue $carte): void
    {
        $this->roleCb(Permission::GererCarteBleue);
        if (! ($periode = $this->periode())) {
            return;
        }
        if ($carte->piecesAvecFichier($periode[0], $periode[1])->isEmpty()) {
            $this->erreur = 'Aucune pièce (photo ou PDF) sur cette période.';

            return;
        }

        $this->redirectRoute('service.carte-bleue.archive', ['debut' => $this->debut, 'fin' => $this->fin]);
    }

    public function render(CarteBleue $carte)
    {
        $this->acces();
        $periode = $this->periode();
        $gere = self::gereAvecCeRole();

        $resultats = collect();
        if ($gere && RecherchePg::assezLongue($this->recherche)) {
            $resultats = Pg::query()->whereNull('anonymise_le')->actifSansZk()
                ->recherche($this->recherche)->orderBy('buque')->limit(6)->get();
        }

        // Une seule lecture : le gestionnaire voit aussi les cartes retirées, les actives en sont tirées (même ordre).
        $cartes = $carte->cartes(! $gere);
        $retours = $carte->retoursAValider();

        return view('ecrans.carte-bleue.depenses', [
            'gere' => $gere,
            'cartes' => $cartes,
            'cartesActives' => $cartes->where('actif', true)->values(),
            'mesCartes' => $carte->cartesDe(Auth::user()),
            'prets' => $gere ? $carte->historiqueDesPrets() : collect(),
            'pretsEnCours' => $carte->pretsEnCours()->keyBy('carte_id'),
            'retoursAValider' => $gere ? $retours : collect(),
            'mesRetours' => $retours->where('pg_id', Auth::id()),
            'resultats' => $resultats,
            'budgets' => BudgetCb::where('actif', true)->orderBy('intitule')->get(),
            'depenses' => $periode ? $carte->depenses($periode[0], $periode[1], declarant: $carte->voitToutesLesDepenses(Auth::user()) ? null : Auth::user()) : collect(),
        ]);
    }
}
