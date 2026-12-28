<?php

namespace App\Livewire\Amphis;

use App\Domaines\Amphis\Amphi;
use App\Domaines\Amphis\AmphiRefuse;
use App\Domaines\Amphis\Amphis;
use App\Domaines\Amphis\DroitsAmphis;
use App\Domaines\Amphis\Horloge;
use App\Domaines\Amphis\PlageAmphi;
use App\Domaines\Amphis\StatutReservation;
use App\Domaines\Ciblage\Ciblage;
use App\Domaines\Droits\Role;
use App\Livewire\Ciblage\ChoisitDesCibles;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Le gestionnaire d'amphi : crée ses amphis, ouvre des plages réservables,
 * retrouve les plages à venir (et celles de la semaine passée, pour leurs PDF).
 * Le détail d'une plage est dans GestionPlage.
 */
#[Title('Gérer les amphis')]
class Gestion extends Component
{
    use ChoisitDesCibles;

    // Nouvel amphi
    public string $nom = '';

    public string $lieu = '';

    /** Le rôle gestionnaire du nouvel amphi (« » = aucun, réservé aux admins). */
    public string $roleId = '';

    // Renommer un amphi
    public ?int $enEdition = null;

    public string $nomEdite = '';

    public string $lieuEdite = '';

    // Nouvelle plage
    public int $amphiPlage = 0;

    public string $jour = '';

    public string $heureDebut = '14:00';

    public string $heureFin = '17:00';

    public string $titrePlage = '';

    /** Prévenir les PG visés à l'ouverture de la plage. */
    public bool $prevenir = false;

    public ?string $erreur = null;

    public function mount(DroitsAmphis $droits): void
    {
        abort_unless($droits->estGestionnaire(Auth::user()), 403);
        $this->jour = Horloge::local(now())->addDay()->format('Y-m-d');
        $this->roleId = (string) ($droits->rolesGestionnaires(Auth::user())->first()?->id ?? '');
    }

    public function creerAmphi(Amphis $amphis): void
    {
        $this->essayer(function () use ($amphis) {
            $amphi = $amphis->creerAmphi(Auth::user(), $this->nom, $this->lieu, $this->roleId === '' ? null : (int) $this->roleId);
            $this->reset('nom', 'lieu');
            session()->flash('message', "L’amphi « {$amphi->nom} » est créé.");
        });
    }

    public function editer(int $id): void
    {
        $amphi = $this->amphi($id);
        $this->enEdition = $amphi->id;
        $this->nomEdite = $amphi->nom;
        $this->lieuEdite = (string) $amphi->lieu;
    }

    public function fermer(): void
    {
        $this->reset('enEdition', 'nomEdite', 'lieuEdite');
    }

    public function renommer(Amphis $amphis): void
    {
        $amphi = $this->amphi((int) $this->enEdition);
        $this->essayer(function () use ($amphis, $amphi) {
            $amphis->modifierAmphi(Auth::user(), $amphi, $this->nomEdite, $this->lieuEdite, $amphi->role_id);
            $this->fermer();
        });
    }

    public function archiver(int $id, bool $archive, Amphis $amphis): void
    {
        $amphi = $this->amphi($id);
        $this->essayer(fn () => $amphis->archiver(Auth::user(), $amphi, $archive));
    }

    public function ouvrirPlage(Amphis $amphis): void
    {
        $this->essayer(function () use ($amphis) {
            if ($this->amphiPlage === 0) {
                throw new AmphiRefuse('Crée d’abord un amphi, puis choisis-le.');
            }
            $debut = Horloge::depuisLocal($this->jour, $this->heureDebut);
            $fin = Horloge::depuisLocal($this->jour, $this->heureFin);
            if (! $debut || ! $fin) {
                throw new AmphiRefuse('Donne un jour et des heures valides.');
            }
            $plage = $amphis->ouvrirPlage(Auth::user(), $this->amphi($this->amphiPlage), $debut, $fin, $this->titrePlage, $this->tousLesPg(), $this->ciblesSaisies());
            if ($this->prevenir) {
                $amphis->prevenirLesVises(Auth::user(), $plage);
            }
            $this->reset('titrePlage', 'prevenir');
            $this->redirectRoute('service.amphis.plage', $plage, navigate: true);
        });
    }

    public function render(Amphis $amphis, DroitsAmphis $droits)
    {
        $pg = Auth::user();
        $geres = $droits->amphisGeres($pg);
        if ($this->amphiPlage === 0) {
            $this->amphiPlage = (int) ($geres->firstWhere('actif', true)?->id ?? 0);
        }

        $plages = PlageAmphi::query()->whereIn('amphi_id', $geres->pluck('id'))
            ->where('fin', '>', now()->subDays(7))
            ->with(['amphi', 'reservations'])
            ->orderBy('debut')->get();

        return view('ecrans.amphis.gestion', [
            'geres' => $geres,
            'rolesGerables' => $droits->rolesGestionnaires($pg),
            'estAdmin' => $pg->estAdminIresam(),
            'plagesAVenir' => $plages->filter(fn (PlageAmphi $p) => $p->fin->isFuture()),
            'plagesPassees' => $plages->filter(fn (PlageAmphi $p) => ! $p->fin->isFuture())->reverse(),
            'rolesDesAmphis' => Role::query()->whereIn('id', $geres->pluck('role_id')->filter())->pluck('nom', 'id'),
            'tousLesRoles' => $pg->estAdminIresam() ? Role::query()->orderBy('nom')->get() : collect(),
            'enAttente' => StatutReservation::EnAttente,
            'possibles' => app(Ciblage::class)->possibles(),
        ]);
    }

    /** Un amphi que le PG gère, jamais un autre. */
    private function amphi(int $id): Amphi
    {
        $amphi = Amphi::query()->findOrFail($id);
        abort_unless(app(DroitsAmphis::class)->peutGerer(Auth::user(), $amphi), 403);

        return $amphi;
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
