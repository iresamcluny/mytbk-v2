<?php

namespace App\Domaines\Biaude;

use Illuminate\Database\Eloquent\Model;

/**
 * Une image d'une apparence (zados, col ou rallonge), déjà nettoyée par
 * Images\NettoyageImage. Le fichier n'est pas public.
 *
 * @property int $apparence_id
 * @property string $piece
 * @property string $fichier
 * @property string $mime
 * @property int $taille
 */
class ImageBiaude extends Model
{
    protected $table = 'biaude_images';

    protected $guarded = ['id'];
}
