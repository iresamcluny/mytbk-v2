<?php

namespace App\Livewire\Biaude;

use App\Domaines\Biaude\FichierBiaudeRefuse;
use App\Domaines\Biaude\FichiersBiaude;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Admin : déposer le modèle 3D, les images d'exemple et les polices de « Ma
 * Biaude » depuis le site, au lieu de les copier sur le serveur.
 * Droit : reglages-avances. Le contrôle du contenu est dans FichiersBiaude.
 */
#[Title('Biaude en 3D : fichiers')]
class Fichiers extends Component
{
    use WithFileUploads;

    public $modele;

    public $zados;

    public $col;

    public $rallonge;

    public $pocheBasGauche;

    public $pocheBasDroite;

    public $iconeFanal;

    public $policeBuque;

    public $policeFams;

    public ?string $message = null;

    public ?string $erreur = null;

    public ?string $aConfirmer = null;

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('reglages-avances'), 403);
    }

    public function deposer(string $nom, FichiersBiaude $fichiers): void
    {
        abort_unless(Auth::user()?->can('reglages-avances'), 403);
        abort_unless(isset(FichiersBiaude::FICHIERS[$nom]), 404);
        $this->message = $this->erreur = null;

        $propriete = Str::camel($nom);
        $envoye = $this->{$propriete};
        if (! $envoye) {
            $this->erreur = 'Choisis d’abord un fichier.';

            return;
        }

        try {
            $fichiers->deposer($nom, $envoye, Auth::id());
            $this->message = FichiersBiaude::LIBELLES[$nom].' : déposé.';
        } catch (FichierBiaudeRefuse $e) {
            $this->erreur = $e->getMessage();
        } finally {
            $this->{$propriete} = null;
        }
    }

    /** Deux appuis : le premier demande de confirmer. */
    public function retirer(string $nom, FichiersBiaude $fichiers): void
    {
        abort_unless(Auth::user()?->can('reglages-avances'), 403);
        abort_unless(isset(FichiersBiaude::FICHIERS[$nom]), 404);
        $this->message = $this->erreur = null;

        if ($this->aConfirmer !== $nom) {
            $this->aConfirmer = $nom;

            return;
        }
        $this->aConfirmer = null;
        $fichiers->retirer($nom, Auth::id());
        $this->message = FichiersBiaude::LIBELLES[$nom].' : retiré.';
    }

    public function annulerLeRetrait(): void
    {
        $this->aConfirmer = null;
    }

    public function render(FichiersBiaude $fichiers)
    {
        return view('ecrans.biaude.fichiers', [
            'etat' => $fichiers->etat(),
            'maxMo' => (int) Reglages::valeur('biaude.fichier_max_mo'),
        ]);
    }
}
