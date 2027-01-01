<?php

namespace App\Livewire\Caisse;

use App\Domaines\Annuaire\LecteurTableur;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Montant;
use App\Domaines\Caisse\BuquageRefuse;
use App\Domaines\Caisse\FeuilleDeSecours;
use App\Domaines\Caisse\HorsLigne;
use App\Domaines\Caisse\VenteHorsLigne;
use App\Domaines\Droits\ModeService;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Secours de la caisse (mode service) : la fiche à imprimer, l'import de la
 * feuille papier, et les ventes hors ligne que le serveur a refusées.
 * Logique : App\Domaines\Caisse\HorsLigne et FeuilleDeSecours.
 */
#[Title('Secours de la caisse')]
class Secours extends Component
{
    use WithFileUploads;

    public ?int $barId = null;

    public $fichier = null;

    public string $contenu = '';

    public string $nomFichier = '';

    public ?string $erreur = null;

    /** @var array<int, string> note saisie pour classer, par vente */
    public array $notes = [];

    public function mount(): void
    {
        $bars = $this->bars();
        abort_if($bars->isEmpty(), 403, 'Ce rôle n’a pas de caisse.');
        $this->barId = $bars->first()->id;
    }

    /** Les bars du rôle choisi : le sien, ou ceux de son entité pour un trésorier. */
    private function bars(): Collection
    {
        $appartenance = app(ModeService::class)->actif(Auth::user());
        if (! $appartenance) {
            return collect();
        }

        $permissions = Permission::depuisCodes($appartenance->niveau->permissions);
        $role = $appartenance->role;

        $sien = in_array(Permission::Buquer, $permissions, true) || in_array(Permission::AnnulerHorsDelai, $permissions, true);

        if ($role->pians_id !== null) {
            return $sien && $role->pians ? collect([$role->pians]) : collect();
        }

        if (in_array(Permission::Tresorerie, $permissions, true)) {
            return Pians::avecCaisse($role->entite)->orderBy('nom')->get();
        }

        // Rôle « tous les bars » : le bar choisi, s'il a une caisse.
        $choisi = app(ModeService::class)->bar($appartenance);

        return $sien && $choisi?->a_une_caisse ? collect([$choisi]) : collect();
    }

    private function bar(): Pians
    {
        $bar = $this->bars()->firstWhere('id', $this->barId);
        abort_if($bar === null, 403);

        return $bar;
    }

    public function updatedBarId(): void
    {
        $this->bar();
        $this->abandonner();
    }

    public function updatedFichier(): void
    {
        $this->bar();
        $this->validate(['fichier' => 'file|max:1024|mimes:csv,txt']);

        $this->contenu = LecteurTableur::enUtf8((string) file_get_contents($this->fichier->getRealPath()));
        $this->nomFichier = $this->fichier->getClientOriginalName();
        $this->fichier = null;
        $this->erreur = null;
    }

    public function abandonner(): void
    {
        $this->reset('fichier', 'contenu', 'nomFichier', 'erreur');
    }

    public function importer(FeuilleDeSecours $feuille): void
    {
        try {
            $bilan = $feuille->importer($this->bar(), Auth::user(), $this->contenu);
        } catch (BuquageRefuse $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        $this->abandonner();
        session()->flash('message', "Import fait : {$bilan['enregistrees']} vente(s) buquée(s), {$bilan['refusees']} à traiter ci-dessous, {$bilan['ignorees']} déjà enregistrée(s).");
    }

    public function reessayer(int $id, HorsLigne $horsLigne): void
    {
        $this->erreur = null;

        try {
            $horsLigne->reessayer($this->vente($id), Auth::user());
        } catch (BuquageRefuse $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        session()->flash('message', 'Vente buquée.');
    }

    public function classer(int $id, HorsLigne $horsLigne): void
    {
        $this->erreur = null;

        try {
            $horsLigne->classer($this->vente($id), Auth::user(), $this->notes[$id] ?? '');
        } catch (BuquageRefuse $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        unset($this->notes[$id]);
        session()->flash('message', 'Vente classée : elle ne sera pas buquée.');
    }

    private function vente(int $id): VenteHorsLigne
    {
        return VenteHorsLigne::where('pians_id', $this->bar()->id)->findOrFail($id);
    }

    public function render(HorsLigne $horsLigne, FeuilleDeSecours $feuille)
    {
        $bar = $this->bar();
        $peutTraiter = $horsLigne->peutTraiter(Auth::user(), $bar);

        $refusees = $peutTraiter ? VenteHorsLigne::where('pians_id', $bar->id)->where('statut', VenteHorsLigne::REFUSEE)->orderBy('effectue_le')->get() : collect();
        $dernieres = $peutTraiter ? VenteHorsLigne::where('pians_id', $bar->id)->where('statut', '!=', VenteHorsLigne::REFUSEE)->latest('id')->limit(20)->get() : collect();

        return view('ecrans.caisse.secours', [
            'bar' => $bar,
            'bars' => $this->bars(),
            'peutTraiter' => $peutTraiter,
            'refusees' => $refusees,
            'dernieres' => $dernieres,
            'noms' => Pg::whereKey($refusees->pluck('pg_id')->merge($dernieres->pluck('pg_id'))->filter()->unique())->get()->keyBy('id'),
            'apercu' => $peutTraiter && $this->contenu !== '' ? $feuille->apercu($bar, $this->contenu) : null,
            'm' => fn (int $centimes) => Montant::formater($centimes),
        ]);
    }
}
