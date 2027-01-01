<?php

namespace App\Livewire\Caisse;

use App\Domaines\Argent\Montant;
use App\Domaines\Caisse\ConsoRefusee;
use App\Domaines\Caisse\GestionConsos as Gestion;
use App\Domaines\Caisse\GroupePrix;
use App\Domaines\Caisse\GroupeProduits;
use App\Domaines\Caisse\Produit;
use App\Domaines\Droits\ModeService;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Stock\ArticleStock;
use App\Domaines\Stock\Stock;
use App\Livewire\Service\BarDuModeService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Gestion des consos d'un bar (§ 5 bis), en mode service, pour qui a la
 * permission « gérer les consos » : les tuiles de la caisse (nom, prix,
 * couleur, image, raccourci, favori, ordre, groupe), les groupes de tuiles et les
 * groupes de prix. Toute la logique est dans App\Domaines\Caisse\GestionConsos.
 */
#[Title('Consos')]
class GestionConsos extends Component
{
    use BarDuModeService;
    use WithFileUploads;

    // --- Fiche d'une conso (fenêtre « conso ») ---
    public ?int $produitEdite = null;

    public string $nom = '';

    public string $prix = '';

    public string $groupeId = '';

    public string $groupePrixId = '';

    public string $degre = '';

    public string $volume = '';

    public string $motsCles = '';

    public string $couleur = '';

    /** L'image qu'on vient de choisir pour la tuile : gardée à « Enregistrer ». */
    public $nouvelleImage = null;

    /** Retirer l'image actuelle à « Enregistrer » (se défait avant). */
    public bool $retirerImage = false;

    public string $touche = '';

    public bool $favori = false;

    /** @var array<int|string, int|string> id de l'article de stock => nombre */
    public array $composition = [];

    public string $futId = '';

    /** Nouvelle conso : l'ajouter aussi au stock (un article du même nom, une vente en retire un). */
    public bool $suivreEnStock = true;

    // --- Groupes ---
    public string $nouveauGroupe = '';

    public string $parentNouveauGroupe = '';

    public ?int $groupeRenomme = null;

    public string $nomGroupe = '';

    public string $nouveauPalier = '';

    public string $prixNouveauPalier = '';

    /** @var array<int|string, string> prix saisis pour les paliers existants */
    public array $prixPaliers = [];

    /** Dernière conso masquée, pour le bouton « Annuler ». */
    public ?int $derniereMasquee = null;

    public function mount(): void
    {
        $this->bar();
    }

    private function bar(): Pians
    {
        return $this->barAutorise(Permission::GererProduits);
    }

    // --- Consos -------------------------------------------------------------------

    public function editer(?int $id = null): void
    {
        $produit = $id ? $this->produitDuBar($id) : null;

        $this->resetErrorBag();
        $this->produitEdite = $produit?->id;
        $this->nom = $produit?->nom ?? '';
        $this->prix = $produit ? number_format($produit->prix_centimes / 100, 2, ',', '') : '';
        $this->groupeId = (string) ($produit?->groupe_id ?? '');
        $this->groupePrixId = (string) ($produit?->groupe_prix_id ?? '');
        $this->degre = $produit && $produit->degre_dixiemes ? str_replace('.', ',', (string) ($produit->degre_dixiemes / 10)) : '';
        $this->volume = (string) ($produit?->volume_cl ?? '');
        $this->motsCles = $produit?->mots_cles ?? '';
        $this->couleur = $produit?->couleur ?? '';
        $this->oublierNouvelleImage();
        $this->retirerImage = false;
        $this->touche = $produit?->touche ?? '';
        $this->favori = $produit?->favori ?? false;
        $this->futId = (string) ($produit?->fut_article_id ?? '');
        $this->suivreEnStock = true;
        $this->composition = $produit ? $produit->articles->mapWithKeys(fn ($a) => [$a->id => $a->pivot->quantite])->all() : [];

        $this->modal('conso')->show();
    }

    /** Une image choisie : on la contrôle tout de suite, l'aperçu la montre, elle est gardée à « Enregistrer ». */
    public function updatedNouvelleImage(): void
    {
        $this->resetErrorBag('image');
        if (! $this->nouvelleImage) {
            return;
        }

        $maximum = (int) Reglages::valeur('consos.image_taille_max_mo');
        try {
            validator(['image' => $this->nouvelleImage], ['image' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:'.($maximum * 1024)]], [
                'image.image' => 'Choisis une image JPEG, PNG ou WebP (pas de GIF ni de SVG).',
                'image.mimes' => 'Choisis une image JPEG, PNG ou WebP (pas de GIF ni de SVG).',
                'image.max' => "Cette image est trop lourde ($maximum Mo au plus).",
            ])->validate();
        } catch (ValidationException $e) {
            $this->oublierNouvelleImage();
            $this->addError('image', $e->validator->errors()->first());

            return;
        }

        $this->retirerImage = false;
    }

    public function oublierNouvelleImage(): void
    {
        if ($this->nouvelleImage) {
            $this->nouvelleImage->delete();
        }
        $this->nouvelleImage = null;
    }

    /** Retirer ou, une seconde fois, ne finalement pas retirer l'image déjà enregistrée. */
    public function basculerRetraitImage(): void
    {
        $this->retirerImage = ! $this->retirerImage;
    }

    /** L'image que l'aperçu de la fiche montre : la nouvelle, sinon celle de la conso (sauf si on la retire). */
    private function imageDeLApercu(): ?string
    {
        if ($this->nouvelleImage) {
            try {
                return $this->nouvelleImage->temporaryUrl();
            } catch (\Throwable) {
                return null;
            }
        }

        if ($this->retirerImage || ! $this->produitEdite) {
            return null;
        }

        return $this->produitDuBar($this->produitEdite)->adresseImage();
    }

    public function enregistrer(Gestion $gestion): void
    {
        $prix = Montant::lire($this->prix);
        if ($prix === null && $this->groupePrixId === '') {
            $this->addError('prix', 'Prix illisible. Exemple : 2,50');

            return;
        }

        $degre = $this->degre === '' ? 0 : (int) round((float) str_replace(',', '.', $this->degre) * 10);
        $modification = $this->produitEdite !== null;

        try {
            [$produit, $avertissement] = $gestion->enregistrer($this->bar(), Auth::user(), [
                'nom' => $this->nom,
                'prix_centimes' => (int) $prix,
                'groupe_id' => $this->groupeId ?: null,
                'groupe_prix_id' => $this->groupePrixId ?: null,
                'degre_dixiemes' => $degre,
                'volume_cl' => $this->volume === '' ? null : (int) $this->volume,
                'mots_cles' => $this->motsCles,
                'couleur' => $this->couleur ?: null,
                'touche' => $this->touche ?: null,
                'favori' => $this->favori,
            ], $this->produitEdite ? $this->produitDuBar($this->produitEdite) : null);

            $gestion->definirComposition($produit, $this->composition, Auth::user());
            $gestion->definirFut($produit, $this->futId === '' ? null : (int) $this->futId, Auth::user());
            if (! $modification && $this->suivreEnStock) {
                $gestion->suivreEnStock($produit, Auth::user());
            }

            // La conso existe maintenant : si l'image est refusée, la fiche reste ouverte sur cette conso.
            $this->produitEdite = $produit->id;
            if ($this->nouvelleImage) {
                $gestion->changerImage($produit, $this->nouvelleImage, Auth::user());
            } elseif ($this->retirerImage) {
                $gestion->changerImage($produit, null, Auth::user());
            }
        } catch (ConsoRefusee $e) {
            $this->addError('fiche', $e->getMessage());

            return;
        }

        $this->modal('conso')->close();
        $this->oublierNouvelleImage();
        $this->retirerImage = false;
        session()->flash('message', ($modification ? 'Conso modifiée' : 'Conso ajoutée').' : '.$produit->nom.'.'.($avertissement ? ' '.$avertissement : ''));
        $this->produitEdite = null;
    }

    public function masquer(int $id, Gestion $gestion): void
    {
        $produit = $this->produitDuBar($id);
        $gestion->masquer($produit, Auth::user());
        $this->derniereMasquee = $produit->id;
        session()->flash('message', "« {$produit->nom} » n’est plus proposée en caisse.");
    }

    public function reafficher(int $id, Gestion $gestion): void
    {
        $produit = $this->produitDuBar($id);
        $gestion->reafficher($produit, Auth::user());
        $this->derniereMasquee = null;
        session()->flash('message', "« {$produit->nom} » est de nouveau en caisse.");
    }

    public function deplacer(int $id, int $sens, Gestion $gestion): void
    {
        $gestion->deplacer($this->produitDuBar($id), $sens);
    }

    /** Une conso lâchée après un glisser-déposer : sa nouvelle place dans son groupe. */
    public function ranger(int $id, int $position, Gestion $gestion): void
    {
        $gestion->placer($this->produitDuBar($id), $position);
    }

    // --- Groupes de tuiles ----------------------------------------------------------

    public function creerGroupe(Gestion $gestion): void
    {
        $this->agir(fn () => $gestion->creerGroupe($this->bar(), Auth::user(), $this->nouveauGroupe, $this->parentNouveauGroupe ? (int) $this->parentNouveauGroupe : null), 'groupe');
        $this->reset('nouveauGroupe', 'parentNouveauGroupe');
    }

    public function renommerGroupe(int $id): void
    {
        $this->groupeRenomme = $id;
        $this->nomGroupe = $this->groupeDuBar($id)->nom;
    }

    public function enregistrerNomGroupe(Gestion $gestion): void
    {
        if ($this->groupeRenomme) {
            $this->agir(fn () => $gestion->renommerGroupe($this->groupeDuBar($this->groupeRenomme), Auth::user(), $this->nomGroupe), 'groupe');
        }
        $this->groupeRenomme = null;
    }

    public function deplacerGroupe(int $id, int $sens, Gestion $gestion): void
    {
        $gestion->deplacerGroupe($this->groupeDuBar($id), $sens);
    }

    public function supprimerGroupe(int $id, Gestion $gestion): void
    {
        $this->agir(fn () => $gestion->supprimerGroupe($this->groupeDuBar($id), Auth::user()), 'groupe');
    }

    // --- Groupes de prix ----------------------------------------------------------------

    public function creerPalier(Gestion $gestion): void
    {
        $prix = Montant::lire($this->prixNouveauPalier);
        if ($prix === null) {
            $this->addError('palier', 'Prix illisible. Exemple : 0,30');

            return;
        }
        $this->agir(fn () => $gestion->creerGroupePrix($this->bar(), Auth::user(), $this->nouveauPalier, $prix), 'palier');
        $this->reset('nouveauPalier', 'prixNouveauPalier');
    }

    public function changerPrixPalier(int $id, Gestion $gestion): void
    {
        $groupe = GroupePrix::where('pians_id', $this->bar()->id)->findOrFail($id);
        $prix = Montant::lire($this->prixPaliers[$id] ?? '');
        if ($prix === null) {
            $this->addError('palier', 'Prix illisible. Exemple : 0,30');

            return;
        }

        $this->agir(function () use ($gestion, $groupe, $prix) {
            $n = $gestion->changerPrixDuGroupe($groupe, $prix, Auth::user());
            session()->flash('message', "Palier « {$groupe->nom} » à ".Montant::formater($prix)." : $n conso".($n > 1 ? 's' : '').' mise'.($n > 1 ? 's' : '').' à jour.');
        }, 'palier');
        unset($this->prixPaliers[$id]);
    }

    public function supprimerPalier(int $id, Gestion $gestion): void
    {
        $groupe = GroupePrix::where('pians_id', $this->bar()->id)->findOrFail($id);
        $gestion->supprimerGroupePrix($groupe, Auth::user());
    }

    // --- Affichage --------------------------------------------------------------------

    public function render(Gestion $gestion, Stock $stock)
    {
        $bar = $this->bar();
        $produits = Produit::where('pians_id', $bar->id)->with('groupePrix', 'articles')->orderBy('ordre')->orderBy('nom')->get();
        $groupes = GroupeProduits::where('pians_id', $bar->id)->whereNull('parent_id')->with('sousGroupes')->orderBy('ordre')->orderBy('id')->get();

        $enVente = $produits->where('actif', true)->values();
        $sections = $this->sections($enVente, $groupes);
        $articles = ArticleStock::where('pians_id', $bar->id)->where('actif', true)->orderBy('nom')->get();

        return view('ecrans.caisse.gestion-consos', [
            'bar' => $bar,
            'peutBuquer' => in_array(Permission::Buquer->value, app(ModeService::class)->actif(Auth::user())->niveau->permissions ?? [], true),
            'enVente' => $enVente,
            'sections' => $sections,
            'tousTextes' => $sections->flatMap(fn ($s) => $s['textes'])->all(),
            'masquees' => $produits->where('actif', false)->values(),
            'groupes' => $groupes,
            'paliers' => GroupePrix::where('pians_id', $bar->id)->withCount('produits')->orderBy('prix_centimes')->get(),
            'articles' => $articles,
            'futs' => $articles->whereNotNull('fut_volume_cl')->values(),
            'sansVente' => $gestion->sansVente($bar),
            'joursSansVente' => (int) Reglages::valeur('consos.jours_sans_vente'),
            'couleurs' => Gestion::COULEURS,
            'imageApercu' => $this->imageDeLApercu(),
            'aUneImage' => $this->produitEdite !== null && $produits->firstWhere('id', $this->produitEdite)?->image !== null,
            'touches' => Gestion::touches(),
            'touchesPrises' => $produits->where('actif', true)->whereNotNull('touche')->mapWithKeys(fn ($p) => [$p->touche => $p->nom])->all(),
            'marges' => $stock->marges($bar->id, $produits),
        ]);
    }

    // --- Outils ------------------------------------------------------------------------

    /**
     * Les consos en vente rangées par groupe de tuiles (dans l'ordre des groupes,
     * « Sans groupe » à la fin), avec pour chacune le texte que la recherche lit.
     *
     * @param  Collection<int, Produit>  $enVente
     * @param  Collection<int, GroupeProduits>  $groupes  groupes de premier niveau, avec leurs sous-groupes
     * @return Collection<int, array{cle: string, titre: string, produits: Collection<int, Produit>, textes: list<string>}>
     */
    private function sections(Collection $enVente, Collection $groupes): Collection
    {
        $sections = collect();
        $placees = [];

        $ajouter = function (string $cle, string $titre, Collection $produits) use ($sections, &$placees) {
            if ($produits->isEmpty()) {
                return;
            }
            array_push($placees, ...$produits->pluck('id')->all());
            $sections->push([
                'cle' => $cle,
                'titre' => $titre,
                'produits' => $produits->values(),
                'textes' => $produits->map(fn (Produit $p) => $titre.' '.$p->nom.' '.$p->mots_cles.' '.$p->touche)->values()->all(),
            ]);
        };

        foreach ($groupes as $groupe) {
            $ajouter('groupe-'.$groupe->id, $groupe->nom, $enVente->where('groupe_id', $groupe->id));
            foreach ($groupe->sousGroupes as $sous) {
                $ajouter('groupe-'.$sous->id, $groupe->nom.' › '.$sous->nom, $enVente->where('groupe_id', $sous->id));
            }
        }

        $ajouter('sans-groupe', 'Sans groupe', $enVente->reject(fn (Produit $p) => in_array($p->id, $placees, true)));

        return $sections;
    }

    private function produitDuBar(int $id): Produit
    {
        return Produit::where('pians_id', $this->bar()->id)->findOrFail($id);
    }

    private function groupeDuBar(int $id): GroupeProduits
    {
        return GroupeProduits::where('pians_id', $this->bar()->id)->findOrFail($id);
    }

    private function agir(callable $action, string $champErreur): void
    {
        try {
            $action();
        } catch (ConsoRefusee $e) {
            $this->addError($champErreur, $e->getMessage());
        }
    }
}
