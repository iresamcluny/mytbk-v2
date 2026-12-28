<?php

namespace App\Livewire\Annonces;

use App\Domaines\Annonces\Annonce;
use App\Domaines\Annonces\AnnonceRefusee;
use App\Domaines\Annonces\Annonces;
use App\Domaines\Annonces\StatutAnnonce;
use App\Domaines\Ciblage\Ciblage;
use App\Domaines\Reglages\Reglages;
use App\Livewire\Ciblage\ChoisitDesCibles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Écrire une annonce (ou corriger celle qui est en ligne) : titre, texte,
 * images, importante ou non, dates, aperçu. « Enregistrer » garde un
 * brouillon ; « Publier » le met en ligne.
 */
#[Title('Écrire une annonce')]
class Editer extends Component
{
    use ChoisitDesCibles, WithFileUploads;

    public ?Annonce $annonce = null;

    public string $titre = '';

    public string $texte = '';

    public bool $importante = false;

    /** Envoyer une notification aux PG visés quand elle arrive en ligne. */
    public bool $notifier = false;

    /** Dates saisies à l'heure de l'école (datetime-local) ; vides = pas de limite. */
    public string $debut = '';

    public string $fin = '';

    /** Les PG qui ont déjà lu l'annonce importante la reverront (pour une grosse correction). */
    public bool $reafficher = false;

    /** L'image qu'on vient de choisir : elle passe tout de suite dans la liste « à ajouter ». */
    public $nouvelleImage = null;

    /** @var list<TemporaryUploadedFile> */
    public array $enAttente = [];

    /** Description des images à ajouter (même rang que dans enAttente). @var array<int, string> */
    public array $altEnAttente = [];

    /** @var array<int, string> description des images déjà enregistrées, par numéro d'image */
    public array $alts = [];

    /** @var list<int> images enregistrées qu'on retire en enregistrant (le retrait se défait avant) */
    public array $aRetirer = [];

    public bool $apercu = false;

    public ?string $erreur = null;

    public function mount(?Annonce $annonce, Annonces $annonces): void
    {
        abort_unless($annonces->peutGerer(Auth::user()), 403);

        if ($annonce?->exists) {
            $this->annonce = $annonce;
            $this->titre = $annonce->titre;
            $this->texte = (string) $annonce->texte;
            $this->importante = $annonce->importante;
            $this->debut = Annonce::versChamp($annonce->debut_le);
            $this->fin = Annonce::versChamp($annonce->fin_le);
            $this->notifier = $annonce->notifier;
            $this->chargerLesCibles($annonce->tous_les_pg, $annonce->cibles);
            $this->chargerLesDescriptions();
        }
    }

    private function chargerLesDescriptions(): void
    {
        $this->alts = $this->annonce ? $this->annonce->images()->pluck('alt', 'id')->map(fn ($a) => (string) $a)->all() : [];
    }

    /** Une image choisie : on la contrôle tout de suite, puis elle attend l'enregistrement. */
    public function updatedNouvelleImage(): void
    {
        $this->erreur = null;
        if (! $this->nouvelleImage) {
            return;
        }

        $fichier = $this->nouvelleImage;
        $this->nouvelleImage = null;

        $maximum = (int) Reglages::valeur('annonces.taille_max_mo');
        try {
            validator(['image' => $fichier], ['image' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:'.($maximum * 1024)]], [
                'image.image' => 'Choisis une photo JPEG, PNG ou WebP (pas de GIF ni de SVG).',
                'image.mimes' => 'Choisis une photo JPEG, PNG ou WebP (pas de GIF ni de SVG).',
                'image.max' => "Cette image est trop lourde ($maximum Mo au plus).",
            ])->validate();
        } catch (ValidationException $e) {
            $this->erreur = $e->validator->errors()->first();
            $fichier->delete();

            return;
        }

        $maximumImages = (int) Reglages::valeur('annonces.images_max');
        $deja = ($this->annonce ? $this->annonce->images()->count() - count($this->aRetirer) : 0) + count($this->enAttente);
        if ($deja >= $maximumImages) {
            $this->erreur = "Une annonce a $maximumImages images au plus.";
            $fichier->delete();

            return;
        }

        $this->enAttente[] = $fichier;
        $this->altEnAttente[] = '';
    }

    public function oublierEnAttente(int $rang): void
    {
        ($this->enAttente[$rang] ?? null)?->delete();
        unset($this->enAttente[$rang], $this->altEnAttente[$rang]);
        $this->enAttente = array_values($this->enAttente);
        $this->altEnAttente = array_values($this->altEnAttente);
    }

    /** Retirer ou, une seconde fois, ne finalement pas retirer une image déjà enregistrée. */
    public function basculerRetrait(int $id): void
    {
        $this->aRetirer = in_array($id, $this->aRetirer, true)
            ? array_values(array_diff($this->aRetirer, [$id]))
            : [...$this->aRetirer, $id];
    }

    public function deplacer(int $id, int $sens, Annonces $annonces): void
    {
        if (! $this->annonce) {
            return;
        }
        $annonces->deplacerImage($this->annonce, Auth::user(), $id, $sens);
        $this->annonce->refresh();
    }

    /** L'adresse de l'aperçu d'une image qui attend l'enregistrement (null si le navigateur ne peut pas l'afficher). */
    public function vignette(int $rang): ?string
    {
        try {
            return ($this->enAttente[$rang] ?? null)?->temporaryUrl();
        } catch (\Throwable) {
            return null;
        }
    }

    public function basculerApercu(): void
    {
        $this->apercu = ! $this->apercu;
    }

    /**
     * Une date saisie mais illisible est refusée : la prendre pour « pas de date »
     * publierait tout de suite une annonce prévue pour plus tard.
     *
     * @throws AnnonceRefusee
     */
    private function date(string $champ, string $laquelle): ?Carbon
    {
        $date = Annonce::depuisChamp($champ);
        if ($date === null && trim($champ) !== '') {
            throw new AnnonceRefusee("La date de $laquelle n’est pas valide : vérifie le jour, l’année et l’heure.");
        }

        return $date;
    }

    /** @throws AnnonceRefusee */
    private function enregistrer(Annonces $annonces): bool
    {
        $nouvelles = [];
        foreach ($this->enAttente as $rang => $fichier) {
            $nouvelles[] = ['fichier' => $fichier, 'alt' => $this->altEnAttente[$rang] ?? null];
        }

        $creation = $this->annonce === null;
        $this->annonce = $annonces->enregistrer(Auth::user(), $this->annonce, [
            'titre' => $this->titre,
            'texte' => $this->texte,
            'importante' => $this->importante,
            'debut_le' => $this->date($this->debut, 'début'),
            'fin_le' => $this->date($this->fin, 'fin'),
            'tous_les_pg' => $this->tousLesPg(),
            'cibles' => $this->ciblesSaisies(),
            'notifier' => $this->notifier,
            'reafficher' => $this->reafficher,
            'alts' => $this->alts,
        ], $nouvelles, $this->aRetirer);

        foreach ($this->enAttente as $fichier) {
            $fichier->delete();
        }
        $this->enAttente = [];
        $this->altEnAttente = [];
        $this->aRetirer = [];
        $this->reafficher = false;
        $this->chargerLesDescriptions();

        return $creation;
    }

    public function sauver(Annonces $annonces)
    {
        $this->erreur = null;
        try {
            $creation = $this->enregistrer($annonces);
        } catch (AnnonceRefusee $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        if ($creation) {
            // L'adresse porte maintenant le numéro de l'annonce : un rechargement de la page la retrouve.
            session()->flash('message', 'Brouillon enregistré.');

            return $this->redirectRoute('annonces.modifier', $this->annonce, navigate: true);
        }

        $this->dispatch('enregistre');
    }

    public function publier(Annonces $annonces)
    {
        $this->erreur = null;
        try {
            $this->enregistrer($annonces);
            if ($this->annonce->statut !== StatutAnnonce::Publiee) {
                $annonces->publier($this->annonce, Auth::user());
            }
        } catch (AnnonceRefusee $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        session()->flash('message', $this->annonce->planifiee() ? 'L’annonce est planifiée : elle apparaîtra à la date de début.' : 'L’annonce est publiée.');

        return $this->redirectRoute('annonces.gestion', navigate: true);
    }

    public function render()
    {
        $images = [];
        foreach ($this->annonce?->images()->get() ?? [] as $image) {
            if (! in_array($image->id, $this->aRetirer, true)) {
                $images[] = ['url' => route('annonces.image', $image), 'alt' => $this->alts[$image->id] ?: $this->titre, 'largeur' => $image->largeur, 'hauteur' => $image->hauteur];
            }
        }
        foreach ($this->enAttente as $rang => $fichier) {
            try {
                $images[] = ['url' => $fichier->temporaryUrl(), 'alt' => ($this->altEnAttente[$rang] ?? '') ?: $this->titre, 'largeur' => null, 'hauteur' => null];
            } catch (\Throwable) {
                // Pas d'aperçu possible pour ce fichier : il reste dans la liste, sans image.
            }
        }

        return view('ecrans.annonces.editer', [
            'images' => $this->annonce?->images()->get() ?? collect(),
            'imagesApercu' => $images,
            'html' => Annonce::enHtml($this->texte),
            'possibles' => app(Ciblage::class)->possibles(),
            'dejaPrevenus' => $this->annonce?->notification_envoyee_le,
            'enLigne' => $this->annonce?->statut === StatutAnnonce::Publiee,
            'maximumImages' => (int) Reglages::valeur('annonces.images_max'),
        ]);
    }
}
