<?php

namespace App\Domaines\Argent;

/**
 * Par où le mouvement est entré dans le journal (§ 4.1 : « le canal »).
 */
enum Canal: string
{
    case Caisse = 'caisse';
    case Mytbk = 'mytbk';
    case Micromarche = 'micromarche';
    case Harpags = 'harpags';
    case Tresorerie = 'tresorerie';
    case Import = 'import';
    case Prestataire = 'prestataire';
    case Systeme = 'systeme';
    case Migration = 'migration';
}
