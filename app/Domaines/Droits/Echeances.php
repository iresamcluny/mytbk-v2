<?php

namespace App\Domaines\Droits;

/**
 * Les dates d'un niveau, telles que saisies : jours « Y-m-d » à l'heure de
 * l'école, ou null. Les règles sont dans GestionRoles.
 */
final readonly class Echeances
{
    public function __construct(
        public ?string $expireLe = null,
        public ?string $rappelLe = null,
        public ?RepetitionRappel $repetition = null,
    ) {}
}
