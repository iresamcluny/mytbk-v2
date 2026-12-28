<?php

namespace App\Livewire\Amphis;

use App\Domaines\Amphis\AmphiRefuse;
use App\Domaines\Amphis\Amphis;
use App\Domaines\Amphis\DepotsPdf;
use App\Domaines\Amphis\ReservationAmphi;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Les réservations d'amphi d'un PG : les changer, déposer ou remplacer son
 * PDF (jusqu'à l'heure limite), les annuler. Logique : Amphis et DepotsPdf.
 */
#[Title('Mes réservations d’amphi')]
class MesReservations extends Component
{
    use WithFileUploads;

    /** @var array<int, mixed> le PDF choisi, par réservation (fichier temporaire de Livewire) */
    public array $pdfs = [];

    public ?int $enEdition = null;

    public string $titre = '';

    public string $description = '';

    public ?string $erreur = null;

    public function editer(int $id): void
    {
        $r = $this->mienne($id);
        $this->enEdition = $r->id;
        $this->titre = $r->titre;
        $this->description = (string) $r->description;
        $this->erreur = null;
    }

    public function fermer(): void
    {
        $this->reset('enEdition', 'titre', 'description', 'erreur');
    }

    public function enregistrer(Amphis $amphis): void
    {
        $r = $this->mienne((int) $this->enEdition);
        $this->essayer(function () use ($amphis, $r) {
            $amphis->modifier(Auth::user(), $r, $this->titre, $this->description);
            $this->fermer();
            session()->flash('message', 'Ta réservation est mise à jour.');
        });
    }

    public function deposer(int $id, DepotsPdf $depots): void
    {
        $r = $this->mienne($id);
        $fichier = $this->pdfs[$id] ?? null;
        if (! $fichier) {
            // Un PDF refusé à l'envoi : son message est déjà sous le champ.
            $this->erreur = $this->getErrorBag()->has("pdfs.$id") ? null : 'Choisis d’abord ton PDF.';

            return;
        }

        $this->essayer(function () use ($depots, $r, $fichier, $id) {
            $depots->deposer(Auth::user(), $r, $fichier);
            unset($this->pdfs[$id]);
            session()->flash('message', 'Ton PDF est enregistré.');
        });
    }

    public function retirerPdf(int $id, DepotsPdf $depots): void
    {
        $r = $this->mienne($id);
        $this->essayer(function () use ($depots, $r) {
            $depots->retirer(Auth::user(), $r);
            session()->flash('message', 'Ton PDF est retiré.');
        });
    }

    public function annuler(int $id, Amphis $amphis): void
    {
        $r = $this->mienne($id);
        $this->essayer(function () use ($amphis, $r) {
            $amphis->annuler(Auth::user(), $r);
            session()->flash('message', 'Ta réservation est annulée. Tu peux en prendre une autre dans le calendrier.');
        });
    }

    public function render(Amphis $amphis, DepotsPdf $depots)
    {
        $pg = Auth::user();

        return view('ecrans.amphis.mes-reservations', [
            'aVenir' => $amphis->aVenirDe($pg),
            'passees' => $amphis->passeesDe($pg),
            'depots' => $depots,
            'service' => $amphis,
        ]);
    }

    /** Une réservation du PG connecté, jamais celle d'un autre. */
    private function mienne(int $id): ReservationAmphi
    {
        return ReservationAmphi::query()->where('pg_id', Auth::id())->with('plage.amphi')->findOrFail($id);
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
