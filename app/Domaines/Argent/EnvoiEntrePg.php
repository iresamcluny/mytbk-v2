<?php

namespace App\Domaines\Argent;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Un envoi d'argent d'un PG à un autre (§ 3.9), dans la base de son entité.
 * Créé uniquement par Journal::envoyer, en même temps que ses deux mouvements
 * (débit de l'expéditeur, crédit du destinataire, reliés par lien_uuid = uuid).
 * Annulé uniquement par Journal::annulerEnvoi (contre-écritures).
 *
 * @property int $id
 * @property string $uuid
 * @property Entite $entite
 * @property int $expediteur_pg_id
 * @property int $destinataire_pg_id
 * @property int $montant_centimes
 * @property ?string $motif
 * @property int $debit_mouvement_id
 * @property int $credit_mouvement_id
 * @property bool $a_verifier
 * @property ?Carbon $annule_le
 * @property ?int $annule_par_pg_id
 * @property ?string $motif_annulation
 * @property Carbon $cree_le
 */
class EnvoiEntrePg extends Model
{
    protected $table = 'envois';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'entite' => Entite::class,
            'expediteur_pg_id' => 'integer',
            'destinataire_pg_id' => 'integer',
            'montant_centimes' => 'integer',
            'debit_mouvement_id' => 'integer',
            'credit_mouvement_id' => 'integer',
            'a_verifier' => 'boolean',
            'annule_le' => 'datetime',
            'cree_le' => 'datetime',
        ];
    }

    /** Requête sur les envois d'une entité (chacune a sa base). */
    public static function de(Entite $entite): Builder
    {
        return static::on($entite->connexion());
    }

    public function estAnnule(): bool
    {
        return $this->annule_le !== null;
    }
}
