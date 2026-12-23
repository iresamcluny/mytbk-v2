<?php

namespace App\Domaines\Boutique;

use App\Domaines\Images\ImageRefusee;
use App\Domaines\Images\NettoyageImage;
use App\Domaines\Reglages\Reglages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * L'image d'un article de l'e-boutique. Comme pour les tuiles et les
 * annonces : jamais gardée telle quelle, elle passe par NettoyageImage
 * (type lu dans le contenu, ré-encodée, réduite), est écrite hors du dossier
 * public sous un nom tiré au hasard et servie par BoutiqueImageController.
 * Même réglages que les images de tuiles (consos.image_*).
 */
class ImagesBoutique
{
    private const DISQUE = 'local';

    public function __construct(private NettoyageImage $nettoyage) {}

    /** @throws BoutiqueRefusee */
    public function enregistrer(BoutiqueArticle $article, UploadedFile $fichier): string
    {
        $cote = (int) Reglages::valeur('consos.image_cote_max_px');

        try {
            [$contenu, , , , $extension] = $this->nettoyage->nettoyer($fichier, (int) Reglages::valeur('consos.image_taille_max_mo'), $cote, $cote);
        } catch (ImageRefusee $e) {
            throw new BoutiqueRefusee($e->getMessage());
        }

        $chemin = 'boutique/'.$article->pians_id.'/'.Str::uuid().'.'.$extension;
        Storage::disk(self::DISQUE)->put($chemin, $contenu);

        return $chemin;
    }

    public function supprimerLeFichier(?string $chemin): void
    {
        if ($chemin) {
            Storage::disk(self::DISQUE)->delete($chemin);
        }
    }

    public function chemin(BoutiqueArticle $article): ?string
    {
        if (! $article->image || ! Storage::disk(self::DISQUE)->exists($article->image)) {
            return null;
        }

        return Storage::disk(self::DISQUE)->path($article->image);
    }

    public function type(BoutiqueArticle $article): string
    {
        return str_ends_with((string) $article->image, '.png') ? 'image/png' : 'image/webp';
    }
}
