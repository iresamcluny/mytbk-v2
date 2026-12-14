<?php

namespace App\Domaines\Annonces;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une image d'une annonce, déjà recompressée par ImagesAnnonce (taille réduite,
 * métadonnées retirées). Le fichier n'est pas public : on le sert par la route
 * `annonces.image`, qui vérifie que le PG peut voir l'annonce.
 *
 * @property int $id
 * @property int $annonce_id
 * @property string $fichier
 * @property string $mime
 * @property int $largeur
 * @property int $hauteur
 * @property int $taille
 * @property int $ordre
 * @property ?string $alt
 */
class AnnonceImage extends Model
{
    protected $table = 'annonce_images';

    protected $guarded = ['id'];

    public function annonce(): BelongsTo
    {
        return $this->belongsTo(Annonce::class);
    }

    /** Ce que voit un lecteur d'écran : la description donnée, sinon le titre de l'annonce. */
    public function texteAlternatif(): string
    {
        return $this->alt ?: (string) $this->annonce?->titre;
    }

    /** La forme que prend une image pour les écrans (composant x-annonce). */
    public function pourAffichage(): array
    {
        return [
            'url' => route('annonces.image', $this),
            'alt' => $this->texteAlternatif(),
            'largeur' => $this->largeur,
            'hauteur' => $this->hauteur,
        ];
    }
}
