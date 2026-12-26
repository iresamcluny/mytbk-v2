<?php

namespace App\Domaines\Biaude;

use App\Domaines\Annuaire\Pg;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * La biaude qu'un PG montre au Zagrisoscope : une seule par PG.
 *
 * @property int $id
 * @property int $pg_id
 * @property int $apparence_id la copie figée
 * @property ?string $bande clé de Bandes::LISTE
 * @property bool $inspirer
 * @property Carbon $accord_le
 */
class PartageBiaude extends Model
{
    protected $table = 'biaude_partages';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['inspirer' => 'boolean', 'accord_le' => 'datetime'];
    }

    public function pg(): BelongsTo
    {
        return $this->belongsTo(Pg::class);
    }

    public function apparence(): BelongsTo
    {
        return $this->belongsTo(ApparenceBiaude::class, 'apparence_id');
    }

    /** Ceux qui l'aiment. */
    public function jaime(): BelongsToMany
    {
        return $this->belongsToMany(Pg::class, 'biaude_jaime', 'partage_id', 'pg_id')->withPivot('created_at');
    }

    public function nomDeLaBande(): ?string
    {
        return Bandes::LISTE[$this->bande]['nom'] ?? null;
    }
}
