<?php

namespace App\Domaines\Commandes;

use App\Domaines\Pians\Pians;
use Database\Factories\ServiceCommandesFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Un pian's qui fonctionne par tickets de commande (le service burger, demain
 * les crêpes) : son préfixe de ticket, s'il prend encore des commandes, et
 * l'adresse secrète de l'écran public des numéros prêts.
 *
 * @property int $id
 * @property int $pians_id
 * @property string $prefixe
 * @property bool $ouvert
 * @property ?string $jeton_ecran
 */
class ServiceCommandes extends Model
{
    /** @use HasFactory<ServiceCommandesFactory> */
    use HasFactory;

    protected static function newFactory(): ServiceCommandesFactory
    {
        return ServiceCommandesFactory::new();
    }

    protected $table = 'commande_services';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ouvert' => 'boolean'];
    }

    public function pians(): BelongsTo
    {
        return $this->belongsTo(Pians::class, 'pians_id');
    }

    public function commandes(): HasMany
    {
        return $this->hasMany(Commande::class, 'pians_id', 'pians_id');
    }

    /** Le service de ce pian's, ou null si ce n'est pas un service de commandes. */
    public static function de(Pians $pians): ?self
    {
        return static::query()->where('pians_id', $pians->id)->first();
    }

    /** L'écran public existe-t-il ? (adresse secrète créée) */
    public function ecranPublicActif(): bool
    {
        return $this->jeton_ecran !== null;
    }

    public static function nouveauJeton(): string
    {
        return Str::random(32);
    }
}
