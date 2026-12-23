<?php

namespace App\Domaines\Biaude;

use App\Domaines\Historique\Historique;
use App\Domaines\Images\ImageRefusee;
use App\Domaines\Images\NettoyageImage;
use App\Domaines\Reglages\Reglages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Les fichiers du configurateur de biaude : modèle 3D, images d'exemple,
 * polices de la moutarde.
 *
 * Ils ne sont PAS dans le dépôt : il est public, le modèle 3D est acheté et
 * les deux polices ont une licence qui interdit de les redistribuer. On les
 * dépose depuis le site (admin/biaude, écran Livewire\Biaude\Fichiers) ou à la
 * main dans storage/app/private/biaude (docs/guides/installer-la-biaude-3d.md).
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
        'zados' => ['zados.webp', 'image/webp'],
        'col' => ['col.webp', 'image/webp'],
        'rallonge' => ['rallonge.webp', 'image/webp'],
        'poche-bas-gauche' => ['poche-bas-gauche.webp', 'image/webp'],
        'poche-bas-droite' => ['poche-bas-droite.webp', 'image/webp'],
        'icone-fanal' => ['icone-fanal.webp', 'image/webp'],
        'police-buque' => ['bronco.ttf', 'font/ttf'],
        'police-fams' => ['forte.otf', 'font/otf'],
    ];

    /** Ce que l'admin voit à l'écran de dépôt. */
    public const LIBELLES = [
        'modele' => 'Modèle 3D de la biaude (.glb)',
        'zados' => 'Zados d’exemple (image)',
        'col' => 'Col de prom’s d’exemple (image)',
        'rallonge' => 'Rallonge d’exemple (image)',
        'poche-bas-gauche' => 'Poche du bas gauche d’exemple, côté cœur (image)',
        'poche-bas-droite' => 'Poche du bas droite d’exemple (image)',
        'icone-fanal' => 'Icône du bouton « Fanals » (image carrée)',
        'police-buque' => 'Police Bronco pour la buque (.ttf ou .otf)',
        'police-fams' => 'Police Forte pour la fam’s (.otf ou .ttf)',
    ];

    /**
     * Dépose (ou remplace) un fichier depuis l'écran admin. Le contenu est
     * contrôlé, jamais le nom envoyé : le modèle doit être un .glb, les images
     * sont ré-encodées (NettoyageImage), les polices doivent être des polices.
     * Le fichier est écrit hors du dossier public, sous le nom prévu.
     *
     * @throws FichierBiaudeRefuse
     */
    public function deposer(string $nom, UploadedFile $fichier, ?int $auteurPgId = null): void
    {
        if (! isset(self::FICHIERS[$nom])) {
            throw new FichierBiaudeRefuse('Fichier inconnu.');
        }
        $maxMo = (int) Reglages::valeur('biaude.fichier_max_mo');
        if (! $fichier->isValid() || $fichier->getSize() === false || $fichier->getSize() > $maxMo * 1048576) {
            throw new FichierBiaudeRefuse("Ce fichier est refusé : il dépasse $maxMo Mo ou n’est pas arrivé en entier.");
        }

        $debut = (string) file_get_contents($fichier->getRealPath(), false, null, 0, 4);
        if ($nom === 'modele') {
            // Un .glb commence par « glTF » (format binaire glTF 2).
            if ($debut !== 'glTF') {
                throw new FichierBiaudeRefuse('Ce n’est pas un modèle .glb (le fichier doit commencer par « glTF »).');
            }
            $contenu = (string) file_get_contents($fichier->getRealPath());
        } elseif (str_starts_with($nom, 'police-')) {
            // TrueType (00 01 00 00 ou « true ») ou OpenType à contours (« OTTO »).
            if (! in_array($debut, ["\x00\x01\x00\x00", 'true', 'OTTO'], true)) {
                throw new FichierBiaudeRefuse('Ce n’est pas une police .ttf ou .otf.');
            }
            $contenu = (string) file_get_contents($fichier->getRealPath());
        } else {
            try {
                [$contenu] = app(NettoyageImage::class)->nettoyer($fichier, $maxMo, 2048, 2100);
            } catch (ImageRefusee $e) {
                throw new FichierBiaudeRefuse($e->getMessage());
            }
        }

        Storage::disk('local')->put(self::DOSSIER.'/'.self::FICHIERS[$nom][0], $contenu);
        Historique::noter('biaude.fichier_depose', null, ['fichier' => $nom], $auteurPgId);
    }

    /** Retire un fichier déposé (le site retombe sur ce qui reste). */
    public function retirer(string $nom, ?int $auteurPgId = null): void
    {
        if (isset(self::FICHIERS[$nom])) {
            Storage::disk('local')->delete(self::DOSSIER.'/'.self::FICHIERS[$nom][0]);
            Historique::noter('biaude.fichier_retire', null, ['fichier' => $nom], $auteurPgId);
        }
    }

    /** @return array<string, array{libelle: string, present: bool, octets: ?int, depose_le: ?Carbon}> */
    public function etat(): array
    {
        return collect(self::FICHIERS)->map(function (array $f, string $nom) {
            $chemin = $this->chemin($nom);

            return [
                'libelle' => self::LIBELLES[$nom],
                'present' => $chemin !== null,
                'octets' => $chemin ? filesize($chemin) : null,
                'depose_le' => $chemin ? Carbon::createFromTimestamp(filemtime($chemin)) : null,
            ];
        })->all();
    }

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
