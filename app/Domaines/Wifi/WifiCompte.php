<?php

namespace App\Domaines\Wifi;

use Illuminate\Database\Eloquent\Model;

/**
 * Le compte Wi-Fi IRESAM qu'un PG a prouvé être le sien.
 *
 * @property int $id
 * @property int $pg_id
 * @property string $identifiant
 */
class WifiCompte extends Model
{
    protected $table = 'wifi_comptes';

    protected $guarded = ['id'];
}
