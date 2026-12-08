<?php

namespace App\Domaines\Annuaire;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Un lot d'import de comptes : le fichier d'origine est conservé, et le lot
 * est annulable d'un bloc (ImportDeComptes::annuler).
 *
 * @property int $id
 * @property string $nom_fichier
 * @property int $nombre_comptes
 * @property ?Carbon $expire_le
 * @property ?Carbon $annule_le
 */
class ImportComptes extends Model
{
    protected $table = 'imports_comptes';

    protected $guarded = ['id'];

    protected $hidden = ['contenu_fichier'];

    protected function casts(): array
    {
        return [
            'expire_le' => 'date',
            'annule_le' => 'datetime',
        ];
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'auteur_pg_id');
    }

    public function comptes(): HasMany
    {
        return $this->hasMany(Pg::class, 'import_id');
    }
}
