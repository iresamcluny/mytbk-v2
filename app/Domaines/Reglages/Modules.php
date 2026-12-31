<?php

namespace App\Domaines\Reglages;

/**
 * Les modules du site qu'un admin peut éteindre (réglages `modules.*`, § 6) :
 * un module éteint disparaît du menu et des outils, ses pages répondent
 * « introuvable », et il ne bloque plus rien. Rien n'est supprimé.
 *
 * Un module à ajouter : une ligne ici, son réglage `modules.<nom>` dans
 * config/mytbk.php, le middleware `module:<nom>` sur ses routes.
 */
class Modules
{
    public const SONDAGES = 'sondages';

    public const AMPHIS = 'amphis';

    public const COMMANDES = 'commandes';

    public const MICROMARCHE = 'micromarche';

    public const ENVOIS = 'envois';

    public const BOUTIQUE = 'boutique';

    public const ZAGRISOSCOPE = 'zagrisoscope';

    public const WIFI = 'wifi';

    public static function actif(string $module): bool
    {
        return (int) Reglages::valeur('modules.'.$module) === 1;
    }
}
