<?php

namespace App\Domaines\Droits;

use Carbon\CarbonImmutable;

/** À quelle fréquence revient le rappel d'un niveau. Pas de répétition = null (un seul rappel). */
enum RepetitionRappel: string
{
    case Semaine = 'semaine';
    case Mois = 'mois';
    case Trimestre = 'trimestre';
    case Semestre = 'semestre';
    case An = 'an';

    public function libelle(): string
    {
        return match ($this) {
            self::Semaine => 'Toutes les semaines',
            self::Mois => 'Tous les mois',
            self::Trimestre => 'Tous les 3 mois',
            self::Semestre => 'Tous les 6 mois',
            self::An => 'Tous les ans',
        };
    }

    public function apres(CarbonImmutable $jour): CarbonImmutable
    {
        return match ($this) {
            self::Semaine => $jour->addWeek(),
            self::Mois => $jour->addMonthNoOverflow(),
            self::Trimestre => $jour->addMonthsNoOverflow(3),
            self::Semestre => $jour->addMonthsNoOverflow(6),
            self::An => $jour->addYearNoOverflow(),
        };
    }
}
