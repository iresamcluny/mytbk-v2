<?php

namespace App\Domaines\Commandes;

use App\Domaines\Argent\Montant;
use App\Domaines\Pians\Pians;
use Database\Factories\OptionCommandeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une option de la carte : « sans oignon » (0 €), « + bacon » (+ 0,50 €).
 * Elle s'applique à toute ligne de la commande ; son supplément s'ajoute au
 * prix de la conso. Jamais supprimée : on la masque (actif = false).
 *
 * @property int $id
 * @property int $pians_id
 * @property string $nom
 * @property ?string $groupe
 * @property int $supplement_centimes
 * @property bool $actif
 * @property bool $en_rupture
 * @property int $ordre
 */
class OptionCommande extends Model
{
    /** @use HasFactory<OptionCommandeFactory> */
    use HasFactory;

    protected static function newFactory(): OptionCommandeFactory
    {
        return OptionCommandeFactory::new();
    }

    protected $table = 'commande_options';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'supplement_centimes' => 'integer',
            'actif' => 'boolean',
            'en_rupture' => 'boolean',
        ];
    }

    public function pians(): BelongsTo
    {
        return $this->belongsTo(Pians::class, 'pians_id');
    }

    /** Les options qu'on peut choisir maintenant : actives et pas en rupture. */
    public function scopeProposees(Builder $requete, Pians $service): Builder
    {
        return $requete->where('pians_id', $service->id)->where('actif', true)->where('en_rupture', false)
            ->orderBy('groupe')->orderBy('ordre')->orderBy('nom');
    }

    public function supplementAffiche(): string
    {
        return $this->supplement_centimes > 0 ? '+ '.Montant::formater($this->supplement_centimes) : '';
    }
}
