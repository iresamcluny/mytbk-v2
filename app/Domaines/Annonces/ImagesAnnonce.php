<?php

namespace App\Domaines\Annonces;

use App\Domaines\Reglages\Reglages;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Les images des annonces. Un fichier envoyé n'est JAMAIS gardé tel quel :
 *
 * - le type est lu dans le contenu (pas dans le nom) : JPEG, PNG ou WebP.
 *   Pas de SVG (il peut contenir du script), pas de GIF, pas de PDF ;
 * - l'image est décodée puis ré-encodée (WebP) : tout ce qui n'est pas des
 *   pixels disparaît, y compris les métadonnées (position GPS d'une photo) et
 *   les fichiers « truqués » qui sont deux formats à la fois ;
 * - elle est réduite à annonces.largeur_max_px, orientée comme à la prise de vue ;
 * - le fichier est écrit hors du dossier public, sous un nom tiré au hasard,
 *   et servi par AnnonceImageController (droit vérifié, en-tête nosniff).
 */
class ImagesAnnonce
{
    /** Types acceptés, déterminés par le contenu du fichier. */
    public const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** Au-delà, décoder l'image dépasserait la mémoire du serveur (30 mégapixels, ~ 6000 × 5000). */
    public const PIXELS_MAX = 30_000_000;

    private const DISQUE = 'local';

    /**
     * Contrôle, nettoie et enregistre l'image. Le fichier est écrit tout de suite :
     * l'appelant le supprime (supprimer) si la suite échoue.
     *
     * @throws AnnonceRefusee
     */
    public function enregistrer(Annonce $annonce, UploadedFile $fichier, ?string $alt, int $ordre): AnnonceImage
    {
        $this->controler($fichier);
        [$contenu, $largeur, $hauteur, $mime, $extension] = $this->nettoyer($fichier);

        $chemin = 'annonces/'.now()->format('Y').'/'.Str::uuid().'.'.$extension;
        Storage::disk(self::DISQUE)->put($chemin, $contenu);

        $alt = $alt === null ? null : mb_substr(trim($alt), 0, 150);

        return AnnonceImage::create([
            'annonce_id' => $annonce->id,
            'fichier' => $chemin,
            'mime' => $mime,
            'largeur' => $largeur,
            'hauteur' => $hauteur,
            'taille' => strlen($contenu),
            'ordre' => $ordre,
            'alt' => $alt === '' ? null : $alt,
        ]);
    }

    /** Efface le fichier et la ligne. */
    public function supprimer(AnnonceImage $image): void
    {
        $this->supprimerLeFichier($image);
        $image->delete();
    }

    /** Efface seulement le fichier (la ligne a déjà disparu avec une transaction annulée). */
    public function supprimerLeFichier(AnnonceImage $image): void
    {
        Storage::disk(self::DISQUE)->delete($image->fichier);
    }

    /** Le chemin du fichier sur le disque, ou null s'il a disparu. */
    public function chemin(AnnonceImage $image): ?string
    {
        return Storage::disk(self::DISQUE)->exists($image->fichier) ? Storage::disk(self::DISQUE)->path($image->fichier) : null;
    }

    /** @throws AnnonceRefusee */
    private function controler(UploadedFile $fichier): void
    {
        if (! $fichier->isValid()) {
            throw new AnnonceRefusee('Une image n’a pas pu être envoyée : réessaie.');
        }

        $maximum = (int) Reglages::valeur('annonces.taille_max_mo');
        if ($fichier->getSize() > $maximum * 1024 * 1024) {
            throw new AnnonceRefusee("Une image est trop lourde ($maximum Mo au plus).");
        }

        if (! in_array($fichier->getMimeType(), self::TYPES, true)) {
            throw new AnnonceRefusee('Les images doivent être des photos JPEG, PNG ou WebP (pas de GIF ni de SVG).');
        }
    }

    /**
     * Décode puis ré-encode l'image.
     *
     * @return array{0: string, 1: int, 2: int, 3: string, 4: string} contenu, largeur, hauteur, type, extension
     *
     * @throws AnnonceRefusee
     */
    private function nettoyer(UploadedFile $fichier): array
    {
        $chemin = $fichier->getRealPath();

        // Les dimensions se lisent sans décoder l'image : on refuse avant de saturer la mémoire.
        $dimensions = @getimagesize($chemin);
        if (! $dimensions || $dimensions[0] < 1 || $dimensions[1] < 1) {
            throw new AnnonceRefusee('Une image est illisible : essaie une autre photo.');
        }
        if ($dimensions[0] * $dimensions[1] > self::PIXELS_MAX) {
            throw new AnnonceRefusee('Une image est trop grande (plus de 30 mégapixels) : réduis-la avant de l’envoyer.');
        }

        $image = @imagecreatefromstring((string) file_get_contents($chemin));
        if (! $image instanceof GdImage) {
            throw new AnnonceRefusee('Une image est illisible : essaie une autre photo.');
        }

        if ($fichier->getMimeType() === 'image/jpeg') {
            $image = $this->redresser($image, $chemin);
        }

        $largeurMax = (int) Reglages::valeur('annonces.largeur_max_px');
        if (imagesx($image) > $largeurMax) {
            $reduite = imagescale($image, $largeurMax, -1, IMG_BICUBIC);
            if ($reduite instanceof GdImage) {
                $image = $reduite;
            }
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();
        $webp = function_exists('imagewebp') && imagewebp($image, null, 85);
        if (! $webp) {
            // Sans WebP dans ce PHP : PNG (garde la transparence), sans aucune métadonnée non plus.
            imagepng($image, null, 6);
        }
        $contenu = (string) ob_get_clean();

        if ($contenu === '') {
            throw new AnnonceRefusee('Une image n’a pas pu être préparée : essaie une autre photo.');
        }

        return [$contenu, imagesx($image), imagesy($image), $webp ? 'image/webp' : 'image/png', $webp ? 'webp' : 'png'];
    }

    /** Une photo de téléphone est souvent couchée avec une « orientation » en métadonnée : on la remet debout. */
    private function redresser(GdImage $image, string $chemin): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $orientation = (int) (@exif_read_data($chemin)['Orientation'] ?? 1);
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        return imagerotate($image, $angle, 0) ?: $image;
    }
}
