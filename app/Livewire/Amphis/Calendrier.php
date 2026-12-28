<?php

namespace App\Livewire\Amphis;

use App\Domaines\Amphis\Amphi;
use App\Domaines\Amphis\AmphiRefuse;
use App\Domaines\Amphis\Amphis;
use App\Domaines\Amphis\DroitsAmphis;
use App\Domaines\Amphis\Horloge;
use App\Domaines\Amphis\PlageAmphi;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Le calendrier des amphis, ouvert à tout PG : les plages de la semaine, les
 * créneaux pris (leur titre seulement) et les créneaux libres, et la
 * réservation d'un créneau. Logique : App\Domaines\Amphis\Amphis.
 */
#[Title('Amphis')]
class Calendrier extends Component
{
    /** Le lundi de la semaine affichée, « AAAA-MM-JJ » à l'heure de l'école. */
    public string $semaine = '';

    /** Un seul amphi, ou tous (0). */
    public int $amphi = 0;

    public ?int $plageChoisie = null;

    /** Début du créneau voulu : un horodatage (secondes), en texte pour le <select>. */
    public string $depart = '';

    public int $minutes = 0;

    public string $titre = '';

    public string $description = '';

    public ?string $erreur = null;

    public function mount(): void
    {
        $this->semaine = Horloge::lundiDe()->format('Y-m-d');
    }

    public function semainePrecedente(): void
    {
        $this->changerDeSemaine(-7);
    }

    public function semaineSuivante(): void
    {
        $this->changerDeSemaine(7);
    }

    public function cetteSemaine(): void
    {
        $this->semaine = Horloge::lundiDe()->format('Y-m-d');
        $this->fermer();
    }

    public function updatedAmphi(): void
    {
        $this->fermer();
    }

    /** Ouvre le formulaire de réservation d'une plage, sur le trou libre cliqué (ou le premier). */
    public function choisir(int $plageId, ?int $depuis = null): void
    {
        $amphis = app(Amphis::class);
        $plage = PlageAmphi::query()->whereNull('annulee_le')->with('amphi')->findOrFail($plageId);
        abort_unless($amphis->peutVoirPlage($plage, Auth::user()), 403);
        $this->erreur = null;
        $this->plageChoisie = $plage->id;

        $departs = $amphis->departsPossibles($plage);
        $premier = collect($departs)->first(fn ($d) => $depuis === null || $d['debut']->getTimestamp() >= $depuis);
        $this->depart = $premier ? (string) $premier['debut']->getTimestamp() : '';
        $this->ajusterLaDuree($departs);
        $this->dispatch('montrer', cible: 'formulaire-reservation');
    }

    public function updatedDepart(): void
    {
        $plage = $this->plage();
        if ($plage) {
            $this->ajusterLaDuree(app(Amphis::class)->departsPossibles($plage));
        }
    }

    public function fermer(): void
    {
        $this->reset('plageChoisie', 'depart', 'minutes', 'titre', 'description', 'erreur');
    }

    public function reserver(Amphis $amphis): void
    {
        $this->erreur = null;
        $plage = $this->plage();
        if (! $plage || $this->depart === '') {
            $this->erreur = 'Choisis un créneau libre.';

            return;
        }

        try {
            $amphis->reserver(Auth::user(), $plage, Carbon::createFromTimestampUTC((int) $this->depart), $this->minutes, $this->titre, $this->description);
        } catch (AmphiRefuse $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        session()->flash('message', 'Ton créneau est réservé. Le gestionnaire doit encore le confirmer ; tu peux déposer ton PDF dès maintenant.');
        $this->redirectRoute('amphis.mes-reservations', navigate: true);
    }

    public function render(Amphis $amphis)
    {
        $lundi = Horloge::lundiDe($this->semaine);
        $plages = $amphis->plagesDeLaSemaine($lundi, $this->amphi ?: null, Auth::user());

        $jours = collect(range(0, 6))->map(fn (int $i) => $lundi->addDays($i))->mapWithKeys(fn ($jour) => [$jour->format('Y-m-d') => [
            'jour' => $jour,
            'plages' => $plages->filter(fn (PlageAmphi $p) => Horloge::local($p->debut)->format('Y-m-d') === $jour->format('Y-m-d'))->values(),
        ]]);

        $plage = $this->plage();
        $departs = $plage ? $amphis->departsPossibles($plage) : [];
        $courant = collect($departs)->first(fn ($d) => (string) $d['debut']->getTimestamp() === $this->depart);

        return view('ecrans.amphis.calendrier', [
            'amphis' => Amphi::query()->where('actif', true)->orderBy('nom')->get(),
            'jours' => $jours,
            'lundi' => $lundi,
            'service' => $amphis,
            'departs' => $departs,
            'dureesPossibles' => $courant ? $this->durees($courant['minutes'], $amphis) : [],
            'peutGerer' => app(DroitsAmphis::class)->estGestionnaire(Auth::user()),
            'limiteParPersonne' => (int) Reglages::valeur('amphis.creneaux_par_personne'),
        ]);
    }

    private function plage(): ?PlageAmphi
    {
        $plage = $this->plageChoisie ? PlageAmphi::query()->whereNull('annulee_le')->with('amphi')->find($this->plageChoisie) : null;

        return $plage && app(Amphis::class)->peutVoirPlage($plage, Auth::user()) ? $plage : null;
    }

    private function changerDeSemaine(int $jours): void
    {
        $this->semaine = Horloge::lundiDe($this->semaine)->addDays($jours)->format('Y-m-d');
        $this->fermer();
    }

    /** @param  list<array{debut: Carbon, minutes: int}>  $departs */
    private function ajusterLaDuree(array $departs): void
    {
        $courant = collect($departs)->first(fn ($d) => (string) $d['debut']->getTimestamp() === $this->depart);
        $durees = $courant ? $this->durees($courant['minutes'], app(Amphis::class)) : [];
        if ($durees !== [] && ! in_array($this->minutes, $durees, true)) {
            // Une durée courante (15 min) si elle tient, sinon la plus longue possible.
            $this->minutes = collect($durees)->first(fn ($m) => $m >= 15) ?? end($durees);
        }
    }

    /** @return list<int> les durées proposées depuis un départ qui laisse « $maxi » minutes libres */
    private function durees(int $maxi, Amphis $amphis): array
    {
        $durees = [];
        $pas = $amphis->pas();
        for ($m = (int) (ceil($amphis->dureeMin() / $pas) * $pas); $m <= $maxi; $m += $pas) {
            $durees[] = $m;
        }

        return $durees;
    }
}
