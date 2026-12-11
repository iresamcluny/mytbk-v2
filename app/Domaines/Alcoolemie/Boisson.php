<?php

namespace App\Domaines\Alcoolemie;

/** Une boisson alcoolisée servie : quand (instant UNIX) et combien d'alcool pur (grammes). */
final class Boisson
{
    public function __construct(public readonly int $instant, public readonly float $ethanolG) {}
}
