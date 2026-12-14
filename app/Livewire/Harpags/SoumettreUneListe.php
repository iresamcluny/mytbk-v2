<?php

namespace App\Livewire\Harpags;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\RecherchePg;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Montant;
use App\Domaines\Droits\Permission;
use App\Domaines\Harpags\ListeBuquage;
use App\Domaines\Harpags\ListesDeBuquage;
use App\Livewire\Service\BarDuModeService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Côté bar : préparer une liste de buquage (cotisation, soirée, pulls…) que
 * les harpag's valident (§ 4.1). On choisit les PG un par un ou par prom's et
 * tabagn's, avec une quantité chacun. Logique : App\Domaines\Harpags\ListesDeBuquage.
 */
#[Title('Liste de buquage')]
class SoumettreUneListe extends Component
{
    use BarDuModeService;

    private const GROUPE_MAX = 300;

    public string $description = '';

    public string $montant = '';

    /** @var array<int|string, int|string> PG => quantité */
    public array $lignes = [];

    public string $recherche = '';

    public string $promo = '';

    public string $tbk = '';

    public ?string $erreur = null;

    public function mount(): void
    {
        $this->bar();
    }

    private function bar()
    {
        return $this->barAutorise(Permission::SoumettreListeBuquage);
    }

    public function ajouter(int $pgId): void
    {
        $this->bar();
        $this->lignes[$pgId] ??= 1;
        $this->recherche = '';
    }

    public function ajouterLeGroupe(): void
    {
        $this->bar();
        if (trim($this->promo) === '' && trim($this->tbk) === '') {
            $this->erreur = 'Choisis une prom’s ou un tabagn’s.';

            return;
        }

        $ids = $this->groupe()->limit(self::GROUPE_MAX)->pluck('id');
        foreach ($ids as $id) {
            $this->lignes[$id] ??= 1;
        }
        $this->erreur = null;
    }

    public function toutesA(int $quantite): void
    {
        $this->bar();
        foreach (array_keys($this->lignes) as $id) {
            $this->lignes[$id] = max(0, min(99, $quantite));
        }
    }

    public function enlever(int $pgId): void
    {
        unset($this->lignes[$pgId]);
    }

    public function soumettre(ListesDeBuquage $listes): void
    {
        $bar = $this->bar();
        $this->erreur = null;
        $centimes = Montant::lire($this->montant);

        if ($centimes === null) {
            $this->erreur = 'Montant illisible (exemple : 12,50).';

            return;
        }

        try {
            $liste = $listes->soumettre(Auth::user(), $bar, $this->description, $centimes, array_map('intval', $this->lignes));
        } catch (OperationRefusee $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        $this->reset('description', 'montant', 'lignes');
        session()->flash('message', "Liste n° {$liste->id} envoyée aux harpag’s ({$liste->lignes()->count()} PG). Tu peux la retirer tant qu’ils ne l’ont pas traitée.");
    }

    public function retirer(int $listeId, ListesDeBuquage $listes): void
    {
        $this->bar();

        try {
            $listes->retirer(Auth::user(), ListeBuquage::findOrFail($listeId));
        } catch (OperationRefusee $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        session()->flash('message', 'Liste retirée.');
    }

    private function groupe()
    {
        return Pg::query()->where('etat', EtatCompte::Actif->value)->whereNull('anonymise_le')
            ->when(trim($this->promo) !== '', fn ($q) => $q->where('promo', trim($this->promo)))
            ->when(trim($this->tbk) !== '', fn ($q) => $q->where('tbk', trim($this->tbk)))
            ->orderBy('buque');
    }

    public function render(ListesDeBuquage $listes)
    {
        $bar = $this->bar();
        $resultats = RecherchePg::assezLongue($this->recherche)
            ? Pg::query()->where('etat', EtatCompte::Actif->value)->whereNull('anonymise_le')->recherche($this->recherche)->orderBy('buque')->limit(6)->get()
            : collect();
        $pgs = Pg::whereIn('id', array_keys($this->lignes))->get()->keyBy('id');
        $centimes = Montant::lire($this->montant) ?? 0;

        return view('ecrans.harpags.soumettre-une-liste', [
            'bar' => $bar,
            'resultats' => $resultats,
            'pgs' => $pgs,
            'total' => array_sum(array_map('intval', $this->lignes)) * $centimes,
            'tailleGroupe' => (trim($this->promo) !== '' || trim($this->tbk) !== '') ? min(self::GROUPE_MAX, $this->groupe()->count()) : null,
            'mesListes' => $listes->duBar($bar),
        ]);
    }
}
