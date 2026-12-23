<?php

namespace App\Domaines\Biaude;

use Illuminate\Support\Facades\Storage;

/**
 * Les fichiers du configurateur de biaude : modèle 3D, images d'exemple,
 * polices de la moutarde.
 *
 * Ils ne sont PAS dans le dépôt : il est public, le modèle 3D est acheté et
 * les deux polices ont une licence qui interdit de les redistribuer. On les
 * dépose à la main sur le serveur, dans storage/app/private/biaude
 * (docs/guides/installer-la-biaude-3d.md).
 *
 * Seul le modèle est indispensable. Sans une image d'exemple, l'élément
 * commence vide ; sans une police, les polices libres du site prennent la place.
 */
class FichiersBiaude
{
    public const DOSSIER = 'biaude';

    /** Nom dans l'adresse => [nom du fichier sur le serveur, type envoyé au navigateur]. */
    public const FICHIERS = [
        'modele' => ['biaude.glb', 'model/gltf-binary'],
        'zados' => ['zados.jpg', 'image/jpeg'],
        'col' => ['col.png', 'image/png'],
        'rallonge' => ['rallonge.png', 'image/png'],
        'police-buque' => ['bronco.ttf', 'font/ttf'],
        'police-fams' => ['forte.otf', 'font/otf'],
    ];

    /** Le modèle 3D est-il déposé ? Sans lui, il n'y a rien à montrer. */
    public function installe(): bool
    {
        return $this->chemin('modele') !== null;
    }

    /** Le chemin du fichier sur le serveur, ou null s'il est inconnu ou pas déposé. */
    public function chemin(string $nom): ?string
    {
        if (! isset(self::FICHIERS[$nom])) {
            return null;
        }

        $fichier = self::DOSSIER.'/'.self::FICHIERS[$nom][0];

        return Storage::disk('local')->exists($fichier) ? Storage::disk('local')->path($fichier) : null;
    }

    public function type(string $nom): string
    {
        return self::FICHIERS[$nom][1];
    }

    /**
     * L'adresse de chaque fichier, null s'il n'est pas déposé. L'adresse change
     * quand le fichier change : le navigateur peut garder les anciens.
     *
     * @return array<string, ?string>
     */
    public function adresses(): array
    {
        return collect(self::FICHIERS)->map(function (array $fichier, string $nom) {
            $chemin = $this->chemin($nom);

            return $chemin ? route('qveur.biaude.fichier', ['nom' => $nom, 'v' => filemtime($chemin)]) : null;
        })->all();
    }
}
