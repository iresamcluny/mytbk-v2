<?php

namespace App\Livewire\Biaude;

use App\Domaines\Biaude\Bandes;
use App\Domaines\Biaude\PartageBiaude;
use App\Domaines\Biaude\PartagesBiaude;
use App\Domaines\Droits\Permission;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Le Zagrisoscope : les biaudes que les PG acceptent de montrer, une par PG.
 * On les regarde en 3D, on les aime, on en compare deux, on s'en inspire si
 * l'auteur le permet. On montre la sienne depuis « Ma Biaude » (Apparences).
 */
#[Title('Zagrisoscope')]
class Zagrisoscope extends Component
{
    use WithPagination;

    private const PAR_PAGE = 24;

    #[Url(except: '')]
    public string $recherche = '';

    #[Url(except: '')]
    public string $proms = '';

    #[Url(except: '')]
    public string $bande = '';

    /** Vue rapide : une clé de vues(), ou vide pour toutes. */
    #[Url(except: '')]
    public string $vue = '';

    /** @var list<int> les biaudes choisies pour être comparées (deux au plus) */
    public array $aComparer = [];

    public ?int $aRetirer = null;

    public function mount(): void
    {
        abort_unless(Auth::user()->aLaPermission(Permission::VoirQveur) || Auth::user()->estAdminIresam(), 403);
    }

    public function updated(string $champ): void
    {
        if (in_array($champ, ['recherche', 'proms', 'bande'], true)) {
            $this->resetPage();
        }
    }

    public function choisirLaVue(string $vue): void
    {
        $this->vue = array_key_exists($vue, $this->vues()) ? $vue : '';
        $this->reset('recherche', 'proms', 'bande');
        $this->resetPage();
    }

    public function aimer(int $id, PartagesBiaude $partages): void
    {
        $partages->aimer(PartageBiaude::query()->findOrFail($id), Auth::user());
    }

    public function comparer(int $id)
    {
        $this->aComparer = in_array($id, $this->aComparer, true)
            ? array_values(array_diff($this->aComparer, [$id]))
            : [...$this->aComparer, $id];

        if (count($this->aComparer) === 2) {
            return $this->redirectRoute('qveur.zagrisoscope.comparer', $this->aComparer, navigate: true);
        }
    }

    /** Deux appuis : le premier demande de confirmer. */
    public function retirer(int $id, PartagesBiaude $partages): void
    {
        if ($this->aRetirer !== $id) {
            $this->aRetirer = $id;

            return;
        }
        $this->aRetirer = null;
        $partages->retirer(PartageBiaude::query()->findOrFail($id), Auth::user());
    }

    public function garder(): void
    {
        $this->aRetirer = null;
    }

    /** Les vues rapides qui ont un sens pour ce PG. */
    public function vues(): array
    {
        $pg = Auth::user();
        $bande = app(PartagesBiaude::class)->partageDe($pg)?->nomDeLaBande();

        return array_filter([
            'ma_proms' => $pg->promo ? 'Ma prom’s' : null,
            'ma_fams' => $pg->fams ? 'Ma fam’s' : null,
            'ma_bande' => $bande && $pg->promo ? 'Ma bande dans ma prom’s' : null,
            'ma_bande_avant' => $bande && $pg->promo ? 'Ma bande, années précédentes' : null,
        ]);
    }

    public function render(PartagesBiaude $partages)
    {
        $pg = Auth::user();

        return view('ecrans.biaude.zagrisoscope', [
            'biaudes' => $partages->liste($pg, ['recherche' => $this->recherche, 'proms' => $this->proms, 'bande' => $this->bande, 'vue' => $this->vue])->paginate(self::PAR_PAGE),
            'duMois' => $partages->biaudeDuMois(),
            'toutesLesProms' => $partages->proms(),
            'bandes' => array_map(fn (array $b) => $b['nom'], Bandes::LISTE),
            'moi' => $pg,
            'modere' => $partages->peutModerer($pg),
        ]);
    }
}
