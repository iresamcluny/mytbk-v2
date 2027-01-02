<?php

namespace App\Livewire\Amphis;

use App\Domaines\Amphis\Amphi;
use App\Domaines\Amphis\AmphiRefuse;
use App\Domaines\Amphis\Amphis;
use App\Domaines\Amphis\DepotsPdf;
use App\Domaines\Amphis\DroitsAmphis;
use App\Domaines\Amphis\Horloge;
use App\Domaines\Amphis\PlageAmphi;
use App\Domaines\Amphis\ReservationAmphi;
use App\Domaines\Ciblage\Ciblage;
use App\Livewire\Ciblage\ChoisitDesCibles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Une plage vue par son gestionnaire : la modifier ou la reporter, les réservations dans l'ordre de
 * passage, à confirmer, déplacer, annuler (avec une raison) ou rétablir, les
 * PDF (zip ou un par un, ajout même après l'heure limite), la projection.
 */
#[Title('Plage d’amphi')]
class GestionPlage extends Component
{
    use ChoisitDesCibles, WithFileUploads;

    public bool $changerLePublic = false;

    public PlageAmphi $plage;

    /** @var array<int, mixed> un PDF choisi par le gestionnaire, par réservation */
    public array $pdfs = [];

    // Annulation d'une réservation
    public ?int $annulation = null;

    public string $motif = '';

    // Déplacement
    public ?int $deplacement = null;

    public int $cible = 0;

    public string $depart = '';

    public int $minutes = 0;

    public string $motifDeplacement = '';

    // Annulation de la plage
    public bool $annulerLaPlage = false;

    public string $motifPlage = '';

    // Modification de la plage (amphi, jour, heures, titre)
    public bool $modifierLaPlage = false;

    public int $nouvelAmphi = 0;

    public string $nouveauJour = '';

    public string $nouvelleHeureDebut = '';

    public string $nouvelleHeureFin = '';

    public string $nouveauTitre = '';

    public bool $suivre = true;

    public string $motifModification = '';

    public ?string $erreur = null;

    public function mount(PlageAmphi $plage, DroitsAmphis $droits): void
    {
        $this->plage = $plage->load('amphi');
        abort_unless($droits->peutGerer(Auth::user(), $this->plage->amphi), 403);
        $this->chargerLesCibles($this->plage->tous_les_pg, $this->plage->cibles);
    }

    public function ouvrirModification(): void
    {
        $this->nouvelAmphi = $this->plage->amphi_id;
        $this->nouveauJour = Horloge::local($this->plage->debut)->format('Y-m-d');
        $this->nouvelleHeureDebut = Horloge::heure($this->plage->debut);
        $this->nouvelleHeureFin = Horloge::heure($this->plage->fin);
        $this->nouveauTitre = (string) $this->plage->titre;
        $this->reset('suivre', 'motifModification', 'annulerLaPlage', 'motifPlage');
        $this->modifierLaPlage = true;
        $this->erreur = null;
    }

    public function enregistrerLaPlage(Amphis $amphis): void
    {
        $this->essayer(function () use ($amphis) {
            $debut = Horloge::depuisLocal($this->nouveauJour, $this->nouvelleHeureDebut);
            $fin = Horloge::depuisLocal($this->nouveauJour, $this->nouvelleHeureFin);
            if (! $debut || ! $fin) {
                throw new AmphiRefuse('Donne un jour et des heures valides.');
            }
            $n = $amphis->modifierPlage(Auth::user(), $this->plage, Amphi::query()->findOrFail($this->nouvelAmphi), $debut, $fin, $this->nouveauTitre, $this->suivre, $this->motifModification);
            $this->modifierLaPlage = false;
            session()->flash('message', 'La plage est modifiée.'.($n > 0 ? " $n réservation(s) concernée(s), les PG sont prévenus." : ''));
        });
    }

    public function enregistrerLePublic(Amphis $amphis): void
    {
        $this->essayer(function () use ($amphis) {
            $amphis->cibler(Auth::user(), $this->plage, $this->tousLesPg(), $this->ciblesSaisies());
            $this->changerLePublic = false;
        });
    }

    public function prevenirLesVises(Amphis $amphis): void
    {
        $this->essayer(fn () => $amphis->prevenirLesVises(Auth::user(), $this->plage));
    }

    public function confirmer(int $id, Amphis $amphis): void
    {
        $r = $this->reservation($id);
        $this->essayer(fn () => $amphis->confirmer(Auth::user(), $r));
    }

    public function demanderAnnulation(int $id): void
    {
        $this->reservation($id);
        $this->reset('deplacement', 'motif');
        $this->annulation = $id;
        $this->erreur = null;
    }

    public function annuler(Amphis $amphis): void
    {
        $r = $this->reservation((int) $this->annulation);
        $this->essayer(function () use ($amphis, $r) {
            $amphis->annuler(Auth::user(), $r, $this->motif);
            $this->reset('annulation', 'motif');
        });
    }

    public function retablir(int $id, Amphis $amphis): void
    {
        $r = $this->reservation($id);
        $this->essayer(fn () => $amphis->retablir(Auth::user(), $r));
    }

    public function demanderDeplacement(int $id): void
    {
        $r = $this->reservation($id);
        $this->reset('annulation', 'motif', 'motifDeplacement');
        $this->deplacement = $id;
        $this->cible = $this->plage->id;
        $this->depart = (string) $r->debut->getTimestamp();
        $this->minutes = $r->minutes();
        $this->erreur = null;
    }

    public function updatedCible(): void
    {
        $this->depart = '';
        $this->minutes = 0;
    }

    /** Un autre départ : la durée choisie doit y tenir. */
    public function updatedDepart(Amphis $amphis): void
    {
        $reservations = $this->plage->reservations()->get();
        [, $durees] = $this->creneauxDeDeplacement($amphis, $this->plagesCibles(), $reservations);
        if ($durees !== [] && ! in_array($this->minutes, $durees, true)) {
            $this->minutes = max(array_filter($durees, fn ($m) => $m <= $this->minutes) ?: [$durees[0]]);
        }
    }

    public function fermer(): void
    {
        $this->reset('annulation', 'motif', 'deplacement', 'cible', 'depart', 'minutes', 'motifDeplacement');
    }

    public function deplacer(Amphis $amphis): void
    {
        $r = $this->reservation((int) $this->deplacement);
        $cible = PlageAmphi::query()->with('amphi')->findOrFail($this->cible);
        if ($this->depart === '') {
            $this->erreur = 'Choisis un créneau libre.';

            return;
        }

        $this->essayer(function () use ($amphis, $r, $cible) {
            $amphis->deplacer(Auth::user(), $r, $cible, Carbon::createFromTimestampUTC((int) $this->depart), $this->minutes, $this->motifDeplacement);
            $this->fermer();
            // La réservation a pu changer de plage : on reste sur celle-ci.
        });
    }

    public function deposer(int $id, DepotsPdf $depots): void
    {
        $r = $this->reservation($id);
        $fichier = $this->pdfs[$id] ?? null;
        if (! $fichier) {
            // Un PDF refusé à l'envoi : son message est déjà sous le champ.
            $this->erreur = $this->getErrorBag()->has("pdfs.$id") ? null : 'Choisis d’abord le PDF.';

            return;
        }
        $this->essayer(function () use ($depots, $r, $fichier, $id) {
            $depots->deposer(Auth::user(), $r, $fichier);
            unset($this->pdfs[$id]);
        });
    }

    public function retirerPdf(int $id, DepotsPdf $depots): void
    {
        $r = $this->reservation($id);
        $this->essayer(fn () => $depots->retirer(Auth::user(), $r));
    }

    public function annulerPlage(Amphis $amphis): void
    {
        $this->essayer(function () use ($amphis) {
            $n = $amphis->annulerPlage(Auth::user(), $this->plage, $this->motifPlage);
            $this->reset('annulerLaPlage', 'motifPlage');
            $this->plage->refresh();
            session()->flash('message', "La plage est annulée ($n réservation(s) annulée(s), les PG sont prévenus). Tu peux la rouvrir.");
        });
    }

    public function rouvrirPlage(Amphis $amphis): void
    {
        $this->essayer(function () use ($amphis) {
            $amphis->rouvrirPlage(Auth::user(), $this->plage);
            $this->plage->refresh();
        });
    }

    public function render(Amphis $amphis, DepotsPdf $depots)
    {
        $this->plage->refresh();
        $reservations = $this->plage->reservations()->with('pg')->get();
        // La vue demande pour chaque réservation si on peut déposer : la plage et son amphi sont déjà là.
        $reservations->each->setRelation('plage', $this->plage);

        $plagesCibles = $this->plagesCibles();
        [$departs, $durees] = $this->creneauxDeDeplacement($amphis, $plagesCibles, $reservations);

        $ciblage = app(Ciblage::class);

        return view('ecrans.amphis.gestion-plage', [
            'public_vise' => $ciblage->decrire($this->plage->tous_les_pg, $this->plage->cibles()->get()),
            'possibles' => $this->changerLePublic ? $ciblage->possibles() : null,
            'reservations' => $reservations,
            'actives' => $reservations->filter(fn (ReservationAmphi $r) => $r->statut->occupe()),
            'depots' => $depots,
            // Les amphis où la plage peut aller : ceux qu'il gère et en service, plus l'actuel.
            'amphis' => $this->modifierLaPlage
                ? app(DroitsAmphis::class)->amphisGeres(Auth::user())->filter(fn (Amphi $a) => $a->actif || $a->id === $this->plage->amphi_id)
                : collect(),
            'aDesPdf' => $reservations->filter(fn (ReservationAmphi $r) => $r->statut->occupe() && $r->aUnPdf())->isNotEmpty(),
            'plagesCibles' => $plagesCibles,
            'departs' => $departs,
            'durees' => $durees,
        ]);
    }

    /** Les plages à venir du même amphi : celles où l'on peut déplacer une réservation. */
    private function plagesCibles()
    {
        return PlageAmphi::query()->where('amphi_id', $this->plage->amphi_id)->whereNull('annulee_le')
            ->where('fin', '>', now())->orderBy('debut')->get();
    }

    /** @return array{0: list<array{debut: Carbon, minutes: int}>, 1: list<int>} les départs libres et les durées du départ choisi */
    private function creneauxDeDeplacement(Amphis $amphis, $plagesCibles, $reservations): array
    {
        if (! $this->deplacement) {
            return [[], []];
        }
        $cible = $plagesCibles->firstWhere('id', $this->cible);
        $en = $reservations->firstWhere('id', $this->deplacement);
        $departs = $cible && $en ? $amphis->departsPossibles($cible, $en) : [];

        $courant = collect($departs)->first(fn ($d) => (string) $d['debut']->getTimestamp() === $this->depart);
        $durees = [];
        if ($courant) {
            $pas = $amphis->pas();
            for ($m = (int) (ceil($amphis->dureeMin() / $pas) * $pas); $m <= $courant['minutes']; $m += $pas) {
                $durees[] = $m;
            }
        }

        return [$departs, $durees];
    }

    /** Une réservation de CETTE plage, jamais une autre. */
    private function reservation(int $id): ReservationAmphi
    {
        return ReservationAmphi::query()->where('plage_id', $this->plage->id)->with('plage.amphi', 'pg')->findOrFail($id);
    }

    private function essayer(callable $action): void
    {
        $this->erreur = null;
        try {
            $action();
        } catch (AmphiRefuse $e) {
            $this->erreur = $e->getMessage();
        }
    }
}
