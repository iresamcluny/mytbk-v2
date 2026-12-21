<?php

namespace App\Domaines\Caisse;

use App\Domaines\Images\ImageRefusee;
use App\Domaines\Images\NettoyageImage;
use App\Domaines\Reglages\Reglages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * L'image d'une tuile (le logo d'une bière, la photo d'un snack). Comme pour
 * les annonces, un fichier envoyé n'est JAMAIS gardé tel quel :
 *
 * - il est contrôlé et ré-encodé par NettoyageImage (type lu dans le contenu,
 *   JPEG, PNG ou WebP seulement, métadonnées retirées) ;
 * - l'image est réduite à consos.image_cote_max_px (une tuile est petite) ;
 * - le fichier est écrit hors du dossier public, sous un nom tiré au hasard,
 *   et servi par ConsoImageController (en-tête nosniff).
 */
class ImagesConso
{
    private const DISQUE = 'local';

    public function __construct(private NettoyageImage $nettoyage) {}

    /**
     * Contrôle, nettoie et écrit l'image. Renvoie le chemin à garder dans
     * produits.image.
     *
     * @throws ConsoRefusee
     */
    public function enregistrer(Produit $produit, UploadedFile $fichier): string
    {
        $cote = (int) Reglages::valeur('consos.image_cote_max_px');

        try {
            [$contenu, , , , $extension] = $this->nettoyage->nettoyer($fichier, (int) Reglages::valeur('consos.image_taille_max_mo'), $cote, $cote);
        } catch (ImageRefusee $e) {
            throw new ConsoRefusee($e->getMessage());
        }

        $chemin = 'consos/'.$produit->pians_id.'/'.Str::uuid().'.'.$extension;
        Storage::disk(self::DISQUE)->put($chemin, $contenu);

        return $chemin;
    }

    public function supprimerLeFichier(?string $chemin): void
    {
        if ($chemin !== null && $chemin !== '') {
            Storage::disk(self::DISQUE)->delete($chemin);
        }
    }

    /** Le chemin du fichier sur le disque, ou null si la conso n'a pas d'image (ou si le fichier a disparu). */
    public function chemin(Produit $produit): ?string
    {
        if (! $produit->image || ! Storage::disk(self::DISQUE)->exists($produit->image)) {
            return null;
        }

        return Storage::disk(self::DISQUE)->path($produit->image);
    }

    /** Le type à annoncer au navigateur : celui que le site a écrit lui-même. */
    public function type(Produit $produit): string
    {
        return str_ends_with((string) $produit->image, '.png') ? 'image/png' : 'image/webp';
    }
}
