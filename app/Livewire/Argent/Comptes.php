<?php

namespace App\Livewire\Argent;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Argent\ComptesDuTresorier;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tous les comptes d'une entité, pour son trésorier : filtres, total, export,
 * zk / dzk de plusieurs PG. Logique : App\Domaines\Argent\ComptesDuTresorier.
 */
#[Title('Comptes des PG')]
class Comptes extends Component
{
    use RoleDeTresorier;

    private const PAR_PAGE = 100;

    public string $recherche = '';

    public string $promo = '';

    public string $tbk = '';

    #[Url]
    public string $filtre = 'tous';

    /** Vide = tous les états ; « archive » pour les comptes archivés. */
    #[Url]
    public string $etat = '';

    public string $tri = 'fams';

    public int $limite = self::PAR_PAGE;

    /** @var list<int|string> les PG cochés */
    public array $choisis = [];

    public string $motif = '';

    public ?string $erreur = null;

    public function mount(): void
    {
        $this->entite = (string) $this->entiteChoisie()->value;
    }

    /** Changer de filtre repart du début et décoche tout : on n'agit que sur ce qu'on voit. */
    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['entite', 'recherche', 'promo', 'tbk', 'filtre', 'etat'], true)) {
            $this->limite = self::PAR_PAGE;
            $this->choisis = [];
        }
    }

    public function voirPlus(): void
    {
        $this->limite += self::PAR_PAGE;
    }

    public function toutCocher(ComptesDuTresorier $comptes): void
    {
        $this->choisis = $this->lignes($comptes)->map(fn ($l) => (string) $l['pg']->id)->all();
    }

    public function toutDecocher(): void
    {
        $this->choisis = [];
    }

    public function zker(ComptesDuTresorier $comptes): void
    {
        $this->changerZk($comptes, true);
    }

    public function dezker(ComptesDuTresorier $comptes): void
    {
        $this->changerZk($comptes, false);
    }

    private function changerZk(ComptesDuTresorier $comptes, bool $zk): void
    {
        $this->erreur = null;
        // Seulement des PG de la liste affichée par les filtres en cours.
        $ids = $this->lignes($comptes)->map(fn ($l) => $l['pg']->id)->intersect(array_map('intval', $this->choisis))->values()->all();

        try {
            $nombre = $comptes->zker(Auth::user(), $this->entiteChoisie(), $ids, $zk, $this->motif);
        } catch (OperationRefusee $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        $this->choisis = [];
        $this->motif = '';
        session()->flash('message', $nombre.' compte(s) '.($zk ? 'zk.' : 'dzk.'));
    }

    public function exporter(ComptesDuTresorier $comptes): StreamedResponse
    {
        $entite = $this->entiteChoisie();
        $lignes = $this->lignes($comptes);
        Historique::noter('argent.soldes_exportes', $this->appartenance()->role, ['entite' => $entite->libelle(), 'lignes' => $lignes->count()]);

        $nom = 'comptes-'.mb_strtolower($entite->libelle()).'-'.Horloge::aujourdhui().'.csv';

        return response()->streamDownload(fn () => print ($comptes->csv($lignes, $entite)), $nom, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function lignes(ComptesDuTresorier $comptes)
    {
        return $comptes->liste($this->entiteChoisie(), $this->recherche, $this->promo, $this->tbk, $this->filtre, $this->tri, EtatCompte::tryFrom($this->etat));
    }

    public function render(ComptesDuTresorier $comptes)
    {
        $lignes = $this->lignes($comptes);

        return view('ecrans.argent.comptes', [
            'entites' => $this->entites(),
            'entiteChoisie' => $this->entiteChoisie(),
            'lignes' => $lignes->take($this->limite),
            'nombre' => $lignes->count(),
            'total' => $lignes->sum('solde'),
            'filtres' => $comptes->filtres($this->entiteChoisie()),
            'etats' => EtatCompte::cases(),
            'peutSolder' => in_array(Permission::BuquageLibre->value, $this->appartenance()->niveau->permissions, true),
        ]);
    }
}
