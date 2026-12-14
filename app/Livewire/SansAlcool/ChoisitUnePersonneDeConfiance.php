<?php

namespace App\Livewire\SansAlcool;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\RecherchePg;
use Illuminate\Support\Collection;

/**
 * Pour les écrans qui choisissent une personne de confiance : une recherche,
 * quelques résultats, un clic pour choisir (et un clic pour changer d'avis).
 * La vue partielle est ecrans/sans-alcool/_choix-personne.blade.php.
 */
trait ChoisitUnePersonneDeConfiance
{
    public string $rechercheConfiance = '';

    public ?int $confianceId = null;

    public function choisirConfiance(int $id): void
    {
        $this->confianceId = $id;
        $this->rechercheConfiance = '';
    }

    public function retirerConfiance(): void
    {
        $this->confianceId = null;
    }

    /** @return Collection<int, Pg> */
    protected function resultatsConfiance(?int $exclureId): Collection
    {
        if (! RecherchePg::assezLongue($this->rechercheConfiance)) {
            return collect();
        }

        return Pg::query()
            ->where('etat', EtatCompte::Actif->value)
            ->whereNull('anonymise_le')
            ->when($exclureId, fn ($q) => $q->where('id', '!=', $exclureId))
            ->recherche($this->rechercheConfiance)
            ->orderBy('buque')
            ->limit(6)
            ->get();
    }

    protected function confiance(): ?Pg
    {
        return $this->confianceId ? Pg::find($this->confianceId) : null;
    }
}
