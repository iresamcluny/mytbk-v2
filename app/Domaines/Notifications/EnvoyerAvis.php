<?php

namespace App\Domaines\Notifications;

use App\Domaines\Annuaire\Pg;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Le même avis à beaucoup de PG (sondage publié…). La page ne met dans la file
 * que quelques lots ; c'est le worker qui prépare l'avis de chacun. Sinon, avec
 * des milliers de PG, la page attend autant d'écritures et peut être coupée au
 * milieu : une partie des PG ne serait jamais prévenue.
 */
class EnvoyerAvis implements ShouldQueue
{
    use Queueable;

    private const PAR_LOT = 200;

    /** @param  list<int>  $pgIds */
    public function __construct(public array $pgIds, public Avis $avis)
    {
        $this->afterCommit();
    }

    /** @param  Builder<Pg>  $pgs */
    public static function aTous(Builder $pgs, Avis $avis): void
    {
        foreach ($pgs->pluck('id')->chunk(self::PAR_LOT) as $ids) {
            dispatch(new self($ids->values()->all(), $avis));
        }
    }

    public function handle(): void
    {
        Notification::send(Pg::query()->whereIn('id', $this->pgIds)->get(), $this->avis);
    }
}
