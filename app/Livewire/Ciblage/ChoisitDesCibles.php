<?php

namespace App\Livewire\Ciblage;

/**
 * Pour un écran qui propose « Qui est visé ? » avec <x-choix-des-cibles> :
 * les cases cochées, et leur forme pour le domaine.
 */
trait ChoisitDesCibles
{
    /** « tous » ou « cibles » (des promos, groupes, rôles ou niveaux). */
    public string $public = 'tous';

    /** @var list<string> */
    public array $promos = [];

    /** @var list<string> */
    public array $groupes = [];

    /** @var list<string> */
    public array $roles = [];

    /** @var list<string> */
    public array $niveaux = [];

    /** Reprend le ciblage d'un contenu déjà enregistré. */
    protected function chargerLesCibles(bool $tous, iterable $cibles): void
    {
        $this->public = $tous ? 'tous' : 'cibles';
        $parType = collect($cibles)->groupBy(fn ($c) => $c->type->value);
        $valeurs = fn (string $type) => $parType->get($type, collect())->pluck('valeur')->values()->all();
        $this->promos = $valeurs('promo');
        $this->groupes = $valeurs('groupe');
        $this->roles = $valeurs('role');
        $this->niveaux = $valeurs('niveau');
    }

    protected function tousLesPg(): bool
    {
        return $this->public === 'tous';
    }

    /** @return list<array{type: string, valeur: string}> */
    protected function ciblesSaisies(): array
    {
        if ($this->tousLesPg()) {
            return [];
        }

        $cibles = [];
        foreach (['promo' => $this->promos, 'groupe' => $this->groupes, 'role' => $this->roles, 'niveau' => $this->niveaux] as $type => $valeurs) {
            foreach ($valeurs as $valeur) {
                $cibles[] = ['type' => $type, 'valeur' => (string) $valeur];
            }
        }

        return $cibles;
    }
}
