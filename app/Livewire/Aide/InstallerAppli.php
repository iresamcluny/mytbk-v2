<?php

namespace App\Livewire\Aide;

use Livewire\Attributes\Title;
use Livewire\Component;

/** « Installer l'appli » : le tuto en images, ouvert par l'icône de l'en-tête du téléphone. */
#[Title('Installer l’appli')]
class InstallerAppli extends Component
{
    /** Les gestes sur iPhone : texte, image (public/images/installer) et sa description. */
    public const ETAPES_IPHONE = [
        [
            'texte' => 'Ouvre MyTBK dans Safari, puis touche l’icône à gauche de l’adresse, en bas de l’écran.',
            'image' => 'iphone-1-menu.webp', 'hauteur' => 453,
            'description' => 'Barre de Safari : l’icône à gauche de l’adresse est encadrée.',
        ],
        [
            'texte' => 'Touche « Partager ».',
            'image' => 'iphone-2-partager.webp', 'hauteur' => 613,
            'description' => 'Menu de Safari : la ligne « Partager » est encadrée.',
        ],
        [
            'texte' => 'Fais défiler vers le bas, puis touche « Sur l’écran d’accueil ». Si tu ne le vois pas, touche d’abord « En voir plus ».',
            'image' => 'iphone-3-ecran-d-accueil.webp', 'hauteur' => 495,
            'description' => 'Menu Partager : la ligne « Sur l’écran d’accueil » est encadrée.',
        ],
    ];

    public function render()
    {
        return view('ecrans.aide.installer-appli', ['etapesIphone' => self::ETAPES_IPHONE]);
    }
}
