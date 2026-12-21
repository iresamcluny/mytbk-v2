<?php

namespace App\Domaines\Annonces;

use App\Domaines\Images\ImageRefusee;
use App\Domaines\Images\NettoyageImage;
use App\Domaines\Reglages\Reglages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Les images des annonces. Un fichier envoyé n'est JAMAIS gardé tel quel :
 *
 * - il est contrôlé et ré-encodé par NettoyageImage (type lu dans le contenu,
 *   JPEG, PNG ou WebP seulement, métadonnées retirées) ;
 * - l'image est réduite à annonces.largeur_max_px ;
 * - le fichier est écrit hors du dossier public, sous un nom tiré au hasard,
 *   et servi par AnnonceImageController (droit vérifié, en-tête nosniff).
 */
class ImagesAnnonce
{
    private const DISQUE = 'local';

    public function __construct(private NettoyageImage $nettoyage) {}

    /**
     * Contrôle, nettoie et enregistre l'image. Le fichier est écrit tout de suite :
     * l'appelant le supprime (supprimer) si la suite échoue.
     *
     * @throws AnnonceRefusee
     */
    public function enregistrer(Annonce $annonce, UploadedFile $fichier, ?string $alt, int $ordre): AnnonceImage
    {
        try {
            [$contenu, $largeur, $hauteur, $mime, $extension] = $this->nettoyage->nettoyer(
                $fichier,
                (int) Reglages::valeur('annonces.taille_max_mo'),
                (int) Reglages::valeur('annonces.largeur_max_px'),
            );
        } catch (ImageRefusee $e) {
            throw new AnnonceRefusee($e->getMessage());
        }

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
}
