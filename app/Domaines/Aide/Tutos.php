<?php

namespace App\Domaines\Aide;

use Illuminate\Support\Collection;

/**
 * Les tutos du site : un PDF court et visuel par parcours (« Servir au bar »,
 * « Rentrer du stock »…), à télécharger depuis la bulle « i » d'une page
 * (<x-info tuto="servir">) ou depuis la page Aide.
 *
 * Les PDF et leur liste (catalogue.json) sont dans resources/tutos. Ils ne
 * s'écrivent pas à la main : le script docs/tutos/generer.mjs les refait à
 * partir des parcours de docs/tutos/parcours (guide refaire-les-tutos.md).
 * Ils ne montrent que de fausses données.
 */
final class Tutos
{
    /** Les familles de la page Aide, dans l'ordre d'affichage. */
    public const FAMILLES = [
        'pg' => 'Pour tous les PG',
        'bar' => 'Au bar',
        'tresorerie' => 'Harpag’s et trésorerie',
        'gestion' => 'Gérer le site',
    ];

    /** @var Collection<string, array{cle: string, titre: string, resume: string, famille: string}>|null */
    private ?Collection $catalogue = null;

    /**
     * Tous les tutos, par clé, dans l'ordre du catalogue.
     *
     * @return Collection<string, array{cle: string, titre: string, resume: string, famille: string}>
     */
    public function tous(): Collection
    {
        return $this->catalogue ??= collect(json_decode((string) file_get_contents($this->dossier().'/catalogue.json'), true))
            ->keyBy('cle');
    }

    /** @return array{cle: string, titre: string, resume: string, famille: string}|null */
    public function trouver(string $cle): ?array
    {
        return $this->tous()->get($cle);
    }

    /**
     * Les tutos rangés par famille, pour la page Aide.
     *
     * @return Collection<string, Collection<int, array{cle: string, titre: string, resume: string, famille: string}>>
     */
    public function parFamille(): Collection
    {
        return collect(self::FAMILLES)
            ->map(fn (string $titre, string $famille) => $this->tous()->where('famille', $famille)->values())
            ->filter(fn (Collection $tutos) => $tutos->isNotEmpty());
    }

    /** Le fichier PDF d'un tuto, ou null s'il n'est pas au catalogue. */
    public function chemin(string $cle): ?string
    {
        return $this->trouver($cle) === null ? null : $this->dossier().'/'.$cle.'.pdf';
    }

    private function dossier(): string
    {
        return resource_path('tutos');
    }
}
