<?php

namespace App\Domaines\Caisse;

use App\Domaines\Pians\Pians;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un poste de caisse : un PC dans un local, en mode kiosque (§ 2.3).
 * Il est lié à la machine par un jeton gardé dans un cookie du navigateur :
 * voir EnrolementCaisse.
 *
 * @property int $id
 * @property int $pians_id
 * @property string $nom
 * @property ?string $jeton_hash
 * @property bool $active
 * @property Pians $pians
 */
class Caisse extends Model
{
    protected $table = 'caisses';

    protected $guarded = ['id'];

    protected $hidden = ['jeton_hash', 'code_enrolement_hash'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'code_enrolement_expire_le' => 'datetime',
            'enrolee_le' => 'datetime',
            'derniere_activite_le' => 'datetime',
        ];
    }

    public function pians(): BelongsTo
    {
        return $this->belongsTo(Pians::class, 'pians_id');
    }

    public function estEnrolee(): bool
    {
        return $this->jeton_hash !== null;
    }
}
