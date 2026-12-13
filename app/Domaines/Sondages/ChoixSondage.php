<?php

namespace App\Domaines\Sondages;

use Illuminate\Database\Eloquent\Model;

/**
 * Un choix de réponse d'un sondage.
 *
 * @property int $id
 * @property int $sondage_id
 * @property string $libelle
 * @property int $position
 */
class ChoixSondage extends Model
{
    protected $table = 'sondage_choix';

    public $timestamps = false;

    protected $guarded = ['id'];
}
