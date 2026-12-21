<?php

namespace App\Domaines\Images;

use GdImage;
use Illuminate\Http\UploadedFile;

/**
 * Le contrôle et le nettoyage de toute image envoyée au site (annonces, tuiles
 * des consos). Un fichier envoyé n'est JAMAIS gardé tel quel :
 *
 * - le type est lu dans le contenu (pas dans le nom) : JPEG, PNG ou WebP.
 *   Pas de SVG (il peut contenir du script), pas de GIF, pas de PDF ;
 * - l'image est décodée puis ré-encodée (WebP) : tout ce qui n'est pas des
 *   pixels disparaît, y compris les métadonnées (position GPS d'une photo) et
 *   les fichiers « truqués » qui sont deux formats à la fois ;
 * - elle est réduite aux dimensions demandées, orientée comme à la prise de vue.
 *
 * Celui qui appelle écrit ensuite le contenu hors du dossier public, sous un
 * nom tiré au hasard (voir ImagesAnnonce et ImagesConso).
 */
class NettoyageImage
{
    /** Types acceptés, déterminés par le contenu du fichier. */
    public const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** Au-delà, décoder l'image dépasserait la mémoire du serveur (30 mégapixels, ~ 6000 × 5000). */
    public const PIXELS_MAX = 30_000_000;

    /**
     * Contrôle le fichier, puis décode et ré-encode l'image.
     *
     * @param  int  $tailleMaxMo  poids maximum du fichier envoyé
     * @param  int  $largeurMax  l'image est réduite pour ne pas dépasser cette largeur
     * @param  ?int  $hauteurMax  ni cette hauteur (null = pas de limite de hauteur)
     * @return array{0: string, 1: int, 2: int, 3: string, 4: string} contenu, largeur, hauteur, type, extension
     *
     * @throws ImageRefusee
     */
    public function nettoyer(UploadedFile $fichier, int $tailleMaxMo, int $largeurMax, ?int $hauteurMax = null): array
    {
        $this->controler($fichier, $tailleMaxMo);
        $chemin = $fichier->getRealPath();

        // Les dimensions se lisent sans décoder l'image : on refuse avant de saturer la mémoire.
        $dimensions = @getimagesize($chemin);
        if (! $dimensions || $dimensions[0] < 1 || $dimensions[1] < 1) {
            throw new ImageRefusee('Une image est illisible : essaie une autre photo.');
        }
        if ($dimensions[0] * $dimensions[1] > self::PIXELS_MAX) {
            throw new ImageRefusee('Une image est trop grande (plus de 30 mégapixels) : réduis-la avant de l’envoyer.');
        }

        $image = @imagecreatefromstring((string) file_get_contents($chemin));
        if (! $image instanceof GdImage) {
            throw new ImageRefusee('Une image est illisible : essaie une autre photo.');
        }

        if ($fichier->getMimeType() === 'image/jpeg') {
            $image = $this->redresser($image, $chemin);
        }

        $image = $this->reduire($image, $largeurMax, $hauteurMax);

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
            throw new ImageRefusee('Une image n’a pas pu être préparée : essaie une autre photo.');
        }

        return [$contenu, imagesx($image), imagesy($image), $webp ? 'image/webp' : 'image/png', $webp ? 'webp' : 'png'];
    }

    /** @throws ImageRefusee */
    private function controler(UploadedFile $fichier, int $tailleMaxMo): void
    {
        if (! $fichier->isValid()) {
            throw new ImageRefusee('Une image n’a pas pu être envoyée : réessaie.');
        }

        if ($fichier->getSize() > $tailleMaxMo * 1024 * 1024) {
            throw new ImageRefusee("Une image est trop lourde ($tailleMaxMo Mo au plus).");
        }

        if (! in_array($fichier->getMimeType(), self::TYPES, true)) {
            throw new ImageRefusee('Les images doivent être des photos JPEG, PNG ou WebP (pas de GIF ni de SVG).');
        }
    }

    /** Réduit l'image, sans la déformer, pour qu'elle tienne dans la largeur et la hauteur demandées. */
    private function reduire(GdImage $image, int $largeurMax, ?int $hauteurMax): GdImage
    {
        $largeur = imagesx($image);
        $hauteur = imagesy($image);

        $rapport = min(1, $largeurMax / $largeur, $hauteurMax === null ? 1 : $hauteurMax / $hauteur);
        if ($rapport >= 1) {
            return $image;
        }

        $reduite = imagescale($image, max(1, (int) round($largeur * $rapport)), max(1, (int) round($hauteur * $rapport)), IMG_BICUBIC);

        return $reduite instanceof GdImage ? $reduite : $image;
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
