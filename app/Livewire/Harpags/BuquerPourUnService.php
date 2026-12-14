<?php

namespace App\Livewire\Harpags;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\RecherchePg;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use App\Domaines\Harpags\BuquagesDeService;
use App\Domaines\Harpags\LotBuquage;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Le panneau harpag's : buquer au nom d'un service (C-vis, bb, gala…), un PG
 * à la fois ou par import CSV avec aperçu, et annuler (§ 4.1).
 * Logique : App\Domaines\Harpags\BuquagesDeService.
 */
#[Title('Buquer pour un service')]
class BuquerPourUnService extends Component
{
    use RoleHarpagsDuModeService;
    use WithFileUploads;

    public ?int $serviceId = null;

    // Un buquage
    public string $recherche = '';

    public ?int $cibleId = null;

    public string $montant = '';

    public string $description = '';

    public string $motif = '';

    /** Identifiant de l'opération : un double clic n'enregistre qu'un seul buquage. */
    public string $uuid = '';

    // Un import
    public $fichier = null;

    public string $contenuImport = '';

    public string $nomImport = '';

    public ?string $erreur = null;

    public function mount(): void
    {
        $role = $this->role();
        $this->serviceId = app(BuquagesDeService::class)->servicesAutorises($role)->first()?->id;
        $this->uuid = (string) Str::uuid();
    }

    private function role(): Role
    {
        return $this->roleAutorise(Permission::BuquerPourUnService);
    }

    private function service(BuquagesDeService $buquages, Role $role): ?Pians
    {
        return $buquages->servicesAutorises($role)->firstWhere('id', $this->serviceId);
    }

    public function updatedServiceId(): void
    {
        $this->abandonnerImport();
    }

    public function choisirCible(int $id): void
    {
        $this->cibleId = $id;
        $this->recherche = '';
    }

    public function changerCible(): void
    {
        $this->cibleId = null;
    }

    public function buquer(BuquagesDeService $buquages): void
    {
        $role = $this->role();
        $this->erreur = null;
        $service = $this->service($buquages, $role);
        $cible = $this->cibleId ? Pg::find($this->cibleId) : null;
        $centimes = Montant::lire($this->montant);

        if (! $service) {
            $this->erreur = 'Choisis d’abord le service.';

            return;
        }
        if (! $cible) {
            $this->erreur = 'Choisis d’abord la personne.';

            return;
        }
        if ($centimes === null) {
            $this->erreur = 'Montant illisible (exemple : 12,50).';

            return;
        }

        try {
            $buquages->buquer(Auth::user(), $role, $service, $cible, $centimes, $this->description, $this->motif, $this->uuid);
        } catch (OperationRefusee $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        session()->flash('message', $cible->nomAffiche().' : '.Montant::formater($centimes).' buqués pour '.$service->nom.'. Tu peux l’annuler dans la liste en dessous.');
        $this->reset('cibleId', 'montant', 'description', 'motif');
        $this->uuid = (string) Str::uuid();
    }

    public function annulerBuquage(int $mouvementId, BuquagesDeService $buquages): void
    {
        $role = $this->role();

        try {
            $mouvement = Mouvement::de($role->entite)->findOrFail($mouvementId);
            $buquages->annulerBuquage(Auth::user(), $role, $mouvement);
        } catch (OperationRefusee $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        session()->flash('message', 'Buquage annulé : le PG est recrédité.');
    }

    // --- Import CSV ---------------------------------------------------------------

    public function updatedFichier(): void
    {
        $this->role();
        $this->validate(['fichier' => 'file|max:2048|mimes:csv,txt']);

        $this->contenuImport = (string) file_get_contents($this->fichier->getRealPath());
        $this->nomImport = $this->fichier->getClientOriginalName();
        $this->fichier = null;
    }

    public function abandonnerImport(): void
    {
        $this->reset('fichier', 'contenuImport', 'nomImport');
        $this->erreur = null;
    }

    public function importer(BuquagesDeService $buquages): void
    {
        $role = $this->role();
        $this->erreur = null;
        $service = $this->service($buquages, $role);

        if (! $service || $this->contenuImport === '') {
            $this->erreur = 'Choisis le service et un fichier.';

            return;
        }

        try {
            $lot = $buquages->importer(Auth::user(), $role, $service, $this->contenuImport, $this->nomImport ?: 'import.csv');
        } catch (OperationRefusee $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        $this->abandonnerImport();
        session()->flash('message', "Lot n° {$lot->id} importé : {$lot->nombre_lignes} buquage(s), ".Montant::formater($lot->total_centimes).' pour '.$service->nom.'. Tu peux l’annuler d’un bloc dans la liste en dessous.');
    }

    public function annulerLot(int $lotId, BuquagesDeService $buquages): void
    {
        $this->role();

        try {
            $nombre = $buquages->annulerLot(Auth::user(), LotBuquage::findOrFail($lotId));
        } catch (OperationRefusee $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        session()->flash('message', "Lot n° $lotId annulé : $nombre buquage(s) recrédités.");
    }

    // --- Services autorisés (admin iresam) ------------------------------------------

    public function autoriserService(int $piansId, BuquagesDeService $buquages): void
    {
        Gate::authorize('admin-iresam');
        $role = $this->role();

        try {
            $buquages->autoriserService(Auth::user(), $role, Pians::findOrFail($piansId));
        } catch (OperationRefusee $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        $this->serviceId ??= $piansId;
    }

    public function retirerService(int $piansId, BuquagesDeService $buquages): void
    {
        Gate::authorize('admin-iresam');
        $role = $this->role();
        $buquages->retirerService(Auth::user(), $role, Pians::findOrFail($piansId));

        if ($this->serviceId === $piansId) {
            $this->serviceId = $buquages->servicesAutorises($role)->first()?->id;
            $this->abandonnerImport();
        }
    }

    public function render(BuquagesDeService $buquages)
    {
        $role = $this->role();
        $services = $buquages->servicesAutorises($role);
        $service = $services->firstWhere('id', $this->serviceId);
        $cible = $this->cibleId ? Pg::find($this->cibleId) : null;

        $resultats = collect();
        if (! $cible && RecherchePg::assezLongue($this->recherche)) {
            $resultats = Pg::query()->whereNull('anonymise_le')->where('etat', '!=', EtatCompte::Archive->value)
                ->recherche($this->recherche)->orderBy('buque')->limit(6)->get();
        }

        return view('ecrans.harpags.buquer-pour-un-service', [
            'role' => $role,
            'services' => $services,
            'service' => $service,
            'cible' => $cible,
            'resultats' => $resultats,
            'apercu' => $service && $this->contenuImport !== '' ? $buquages->apercu($role, $service, $this->contenuImport) : null,
            'derniersBuquages' => $buquages->derniersBuquages($role),
            'derniersLots' => $buquages->derniersLots($role),
            'servicesPossibles' => Gate::allows('admin-iresam') ? Pians::where('actif', true)->where('entite', $role->entite->value)->orderBy('nom')->get() : collect(),
            'maximum' => (int) Reglages::valeur('harpags.montant_max_centimes'),
        ]);
    }
}
