<?php

namespace App\Livewire\Stock;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Argent\Montant;
use App\Domaines\Droits\Permission;
use App\Domaines\Justificatifs\Justificatif;
use App\Domaines\Justificatifs\JustificatifRefuse;
use App\Domaines\Justificatifs\Justificatifs;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Stock\BonReception;
use App\Domaines\Stock\Conditionnement;
use App\Domaines\Stock\Saisie;
use App\Domaines\Stock\Stock;
use App\Domaines\Stock\StockRefuse;
use App\Livewire\Service\BarDuModeService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Réception d'une livraison (§ 5 bis) : on scanne chaque article (douchette
 * ou caméra), ou on le choisit à la main si le code ne passe pas. Un code
 * inconnu ouvre une fiche pour créer l'article. À la fin, un bon de réception
 * avec le fournisseur et les prix d'achat.
 */
#[Title('Réception')]
class Reception extends Component
{
    use BarDuModeService;
    use WithFileUploads;

    /** @var list<array{conditionnement_id: int, nombre: int, prix: string, saisie: string}> */
    public array $lignes = [];

    public string $fournisseur = '';

    public string $recuLe = '';

    // Justificatif de l'entrée : photo ou PDF du ticket / de la facture, avec son total TTC
    public $justificatif = null;

    public string $ttc = '';

    public bool $ticketPerdu = false;

    public string $motifPerdu = '';

    // Joindre ou refaire la pièce d'un bon déjà enregistré
    public ?int $bonAJustifier = null;

    public $justificatifBon = null;

    public string $ttcBon = '';

    public bool $ticketPerduBon = false;

    public string $motifPerduBon = '';

    // Saisie à la main
    public string $conditionnementManuel = '';

    public string $nombreManuel = '1';

    // Code inconnu : fiche du nouvel article
    public string $codeInconnu = '';

    public string $nomNouveau = '';

    public string $uniteNouveau = '';

    public string $conditionnementNouveau = 'À l’unité';

    public string $unitesNouveau = '1';

    /** Dernier bon enregistré, pour le bouton « Annuler ». */
    public ?int $dernierBon = null;

    public function mount(): void
    {
        $this->bar();
        $this->recuLe = Horloge::aujourdhui();
    }

    private function bar(): Pians
    {
        return $this->barAutorise(Permission::GererStock);
    }

    /** Un code lu par la douchette ou la caméra. */
    public function scanner(string $code, Stock $stock): void
    {
        $conditionnement = $stock->parCode($this->bar(), $code);

        if (! $conditionnement) {
            $this->codeInconnu = preg_replace('/\D/', '', $code);
            $this->reset('nomNouveau', 'uniteNouveau', 'conditionnementNouveau', 'unitesNouveau');
            $this->resetErrorBag();
            $this->modal('inconnu')->show();

            return;
        }

        $this->ajouterLigne($conditionnement->id, 1, Saisie::Scan);
    }

    public function ajouterALaMain(): void
    {
        $c = Conditionnement::where('pians_id', $this->bar()->id)->find((int) $this->conditionnementManuel);
        if (! $c || (int) $this->nombreManuel < 1) {
            $this->addError('manuel', 'Choisis l’article et le nombre.');

            return;
        }
        $this->ajouterLigne($c->id, (int) $this->nombreManuel, Saisie::Main);
        $this->reset('conditionnementManuel');
        $this->nombreManuel = '1';
    }

    /** Code inconnu : on crée l'article (et son conditionnement avec ce code), puis on l'ajoute. */
    public function creerDepuisCode(Stock $stock): void
    {
        try {
            // Tout ou rien : un refus ne laisse pas un article déjà créé, donc en double au second essai.
            $c = DB::transaction(function () use ($stock) {
                $article = $stock->enregistrerArticle($this->bar(), Auth::user(), ['nom' => $this->nomNouveau, 'unite' => $this->uniteNouveau]);
                $unites = max(1, (int) $this->unitesNouveau);
                if ($unites === 1) {
                    $c = $article->conditionnements()->first();
                    $stock->definirCode($c, $this->codeInconnu);
                } else {
                    $c = $stock->ajouterConditionnement($article, $this->conditionnementNouveau, $unites, $this->codeInconnu);
                }

                return $c;
            });
        } catch (StockRefuse $e) {
            $this->addError('inconnu', $e->getMessage());

            return;
        }

        $this->modal('inconnu')->close();
        $this->ajouterLigne($c->id, 1, Saisie::Main);
    }

    public function changerNombre(int $index, int $delta): void
    {
        if (! isset($this->lignes[$index])) {
            return;
        }
        $this->lignes[$index]['nombre'] = max(1, $this->lignes[$index]['nombre'] + $delta);
    }

    public function retirerLigne(int $index): void
    {
        unset($this->lignes[$index]);
        $this->lignes = array_values($this->lignes);
    }

    public function enregistrer(Justificatifs $justificatifs): void
    {
        $lignes = [];
        foreach ($this->lignes as $i => $l) {
            $prix = trim($l['prix']) === '' ? null : Montant::lire($l['prix']);
            if (trim($l['prix']) !== '' && $prix === null) {
                $this->addError('bon', 'Prix illisible à la ligne '.($i + 1).'. Exemple : 18,50');

                return;
            }
            $lignes[] = ['conditionnement_id' => $l['conditionnement_id'], 'nombre' => $l['nombre'], 'prix_centimes' => $prix, 'saisie' => $l['saisie']];
        }

        $ttc = null;
        if (trim($this->ttc) !== '') {
            $ttc = Montant::lire($this->ttc);
            if ($ttc === null) {
                $this->addError('bon', 'Total TTC illisible. Exemple : 54,20');

                return;
            }
        }

        try {
            $bon = $justificatifs->recevoir($this->bar(), Auth::user(), $lignes, $this->fournisseur, $this->recuLe ?: null, $this->justificatif, $ttc, $this->ticketPerdu, $this->motifPerdu);
        } catch (StockRefuse|JustificatifRefuse $e) {
            $this->addError('bon', $e->getMessage());

            return;
        }

        $this->dernierBon = $bon->id;
        $this->reset('lignes', 'fournisseur', 'justificatif', 'ttc', 'ticketPerdu', 'motifPerdu');
        session()->flash('message', 'Réception enregistrée : '.count($lignes).' ligne'.(count($lignes) > 1 ? 's' : '').'.');
    }

    /** Ouvre la fiche « joindre la pièce » d'un bon déjà enregistré. */
    public function ouvrirPiece(int $bonId): void
    {
        $bon = BonReception::where('pians_id', $this->bar()->id)->findOrFail($bonId);
        $this->reset('justificatifBon', 'ttcBon', 'ticketPerduBon', 'motifPerduBon');
        $this->resetErrorBag();
        $this->bonAJustifier = $bon->id;
        $this->modal('piece')->show();
    }

    public function joindrePiece(Justificatifs $justificatifs): void
    {
        $bon = BonReception::where('pians_id', $this->bar()->id)->findOrFail((int) $this->bonAJustifier);
        $ttc = trim($this->ttcBon) === '' ? null : Montant::lire($this->ttcBon);
        if (trim($this->ttcBon) !== '' && $ttc === null) {
            $this->addError('piece', 'Total TTC illisible. Exemple : 54,20');

            return;
        }

        try {
            $justificatifs->joindre(Auth::user(), $bon, $this->justificatifBon, $ttc, $this->ticketPerduBon, $this->motifPerduBon);
        } catch (JustificatifRefuse $e) {
            $this->addError('piece', $e->getMessage());

            return;
        }

        $this->modal('piece')->close();
        $this->reset('bonAJustifier', 'justificatifBon', 'ttcBon', 'ticketPerduBon', 'motifPerduBon');
        session()->flash('message', "Pièce du bon n° {$bon->id} enregistrée : elle part chez les harpag’s.");
    }

    public function annulerBon(int $id, Stock $stock): void
    {
        $bon = BonReception::where('pians_id', $this->bar()->id)->findOrFail($id);
        $n = $stock->annulerBon($bon, Auth::user());
        $this->dernierBon = null;
        session()->flash('message', "Bon n° {$bon->id} annulé ($n ligne".($n > 1 ? 's' : '').').');
    }

    public function render()
    {
        $bar = $this->bar();
        $conditionnements = Conditionnement::where('pians_id', $bar->id)
            ->whereHas('article', fn ($q) => $q->where('actif', true))
            ->with('article')->get()->sortBy(fn ($c) => $c->article->nom.' '.$c->unites);

        return view('ecrans.stock.reception', [
            'bar' => $bar,
            'conditionnements' => $conditionnements,
            // Les lignes du bon, même celles d'un article « plus suivi » : il redevient suivi à l'enregistrement.
            'parId' => Conditionnement::where('pians_id', $bar->id)->whereKey(array_column($this->lignes, 'conditionnement_id'))->with('article')->get()->keyBy('id'),
            'bons' => BonReception::where('pians_id', $bar->id)->with('auteur')->avecSesLignes()->latest('id')->limit(10)->get(),
            'pieces' => Justificatif::whereIn('bon_reception_id', BonReception::where('pians_id', $bar->id)->latest('id')->limit(10)->pluck('id'))->get()->keyBy('bon_reception_id'),
            'tailleMax' => (int) Reglages::valeur('justificatifs.taille_max_mo'),
        ]);
    }

    private function ajouterLigne(int $conditionnementId, int $nombre, Saisie $saisie): void
    {
        foreach ($this->lignes as $i => $l) {
            if ($l['conditionnement_id'] === $conditionnementId) {
                $this->lignes[$i]['nombre'] += $nombre;

                return;
            }
        }
        $this->lignes[] = ['conditionnement_id' => $conditionnementId, 'nombre' => $nombre, 'prix' => '', 'saisie' => $saisie->value];
    }
}
