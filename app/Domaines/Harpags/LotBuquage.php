<?php

namespace App\Domaines\Harpags;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Droits\Role;
use App\Domaines\Pians\Pians;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Un import CSV de buquages au nom d'un service (§ 3.5 et 4.1).
 * Le fichier d'origine est conservé ; le lot est annulable d'un bloc
 * (BuquagesDeService::annulerLot), par contre-écritures.
 *
 * @property int $id
 * @property int $role_id
 * @property int $pians_id
 * @property Entite $entite
 * @property int $auteur_pg_id
 * @property string $nom_fichier
 * @property int $nombre_lignes
 * @property int $total_centimes
 * @property ?Carbon $annule_le
 */
class LotBuquage extends Model
{
    protected $table = 'lots_buquage';

    protected $guarded = ['id'];

    protected $hidden = ['contenu_fichier'];

    protected function casts(): array
    {
        return [
            'entite' => Entite::class,
            'annule_le' => 'datetime',
            'total_centimes' => 'integer',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Pians::class, 'pians_id');
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'auteur_pg_id');
    }
}
