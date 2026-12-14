<?php

namespace App\Domaines\Rechargement;

use App\Domaines\Annuaire\Pg;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Un paiement HelloAsso commencé pour recharger le compte Asso d'un PG.
 * Ne touche jamais à l'argent : voir RechargementsEnLigne::verifier, qui
 * relit le paiement chez HelloAsso puis crédite par le Journal.
 *
 * @property int $id
 * @property string $uuid
 * @property int $pg_id
 * @property int $montant_centimes
 * @property string $origine
 * @property ?int $demande_par_pg_id
 * @property ?int $pians_id
 * @property string $organisation
 * @property bool $bac_a_sable
 * @property ?int $checkout_intent_id
 * @property ?string $lien_paiement
 * @property StatutRechargementEnLigne $statut
 * @property ?int $commande_helloasso_id
 * @property ?int $mouvement_id
 * @property ?array $panier
 * @property ?int $buquage_id
 * @property ?Carbon $paye_le
 * @property ?Carbon $abandonne_le
 * @property ?Carbon $verifie_le
 * @property Carbon $created_at
 */
class RechargementEnLigne extends Model
{
    public const ORIGINE_COMPTE = 'compte';

    public const ORIGINE_CAISSE = 'caisse';

    /** Un client sans compte paie sa conso : crédit du client de passage, puis buquage du panier. */
    public const ORIGINE_PASSAGE = 'passage';

    protected $table = 'rechargements_en_ligne';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'statut' => StatutRechargementEnLigne::class,
            'montant_centimes' => 'integer',
            'bac_a_sable' => 'boolean',
            'checkout_intent_id' => 'integer',
            'commande_helloasso_id' => 'integer',
            'mouvement_id' => 'integer',
            'buquage_id' => 'integer',
            'panier' => 'array',
            'paye_le' => 'datetime',
            'abandonne_le' => 'datetime',
            'verifie_le' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function pg(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'pg_id');
    }

    public function estPaye(): bool
    {
        return $this->statut === StatutRechargementEnLigne::Paye;
    }
}
