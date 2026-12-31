<?php

namespace App\Domaines\Wifi;

use Illuminate\Database\Eloquent\Model;

/**
 * Le nom qu'un PG donne à un de ses appareils.
 *
 * @property int $pg_id
 * @property string $empreinte
 * @property string $nom
 */
class WifiAppareil extends Model
{
    protected $table = 'wifi_appareils';

    protected $guarded = ['id'];
}
