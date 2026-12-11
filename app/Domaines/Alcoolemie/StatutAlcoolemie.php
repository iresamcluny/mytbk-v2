<?php

namespace App\Domaines\Alcoolemie;

/**
 * Ce que la caisse montre : le taux estimé, jamais gardé (§ 2.7).
 * Toutes les valeurs sont en g/L, les durées en minutes.
 */
final class StatutAlcoolemie
{
    public function __construct(
        public readonly float $actuel,
        public readonly float $pic,
        public readonly int $minutesVersPic,
        /** 'hausse', 'baisse' ou 'stable' (sur 10 minutes). */
        public readonly string $tendance,
        public readonly int $minutesAvantConduite,
        /** Avec le panier en plus. Null quand il n'y a pas d'alcool dans le panier. */
        public readonly ?float $picSiServi,
        public readonly ?int $minutesVersPicSiServi,
        public readonly float $seuil,
        /** Poids ET sexe renseignés par le PG : sinon valeurs moyennes. */
        public readonly bool $profilComplet,
    ) {}

    /** Le taux à comparer au seuil : après service s'il y a de l'alcool dans le panier, sinon le taux actuel. */
    public function tauxAVerifier(): float
    {
        return $this->picSiServi ?? $this->actuel;
    }

    public function seuilDepasse(): bool
    {
        return $this->tauxAVerifier() >= $this->seuil;
    }

    /** Pour l'écran (Livewire). Arrondi au centième de g/L. */
    public function versTableau(): array
    {
        return [
            'actuel' => round($this->actuel, 2),
            'pic' => round($this->pic, 2),
            'minutesVersPic' => $this->minutesVersPic,
            'tendance' => $this->tendance,
            'minutesAvantConduite' => $this->minutesAvantConduite,
            'picSiServi' => $this->picSiServi === null ? null : round($this->picSiServi, 2),
            'minutesVersPicSiServi' => $this->minutesVersPicSiServi,
            'seuil' => round($this->seuil, 2),
            'seuilDepasse' => $this->seuilDepasse(),
            'profilComplet' => $this->profilComplet,
        ];
    }
}
