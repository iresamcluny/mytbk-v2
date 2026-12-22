<?php

namespace App\Domaines\Aide;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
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
 *
 * Chacun ne voit que les tutos de ses rôles : un tuto porte ses « droits »
 * (clé `droits` du parcours, recopiée au catalogue). Vide = tout PG. Sinon il
 * suffit d'avoir une des permissions citées dans un de ses rôles ; « chef » =
 * être chef² d'un rôle. Un admin iresam voit tout.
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

    /** Dans `droits` : le tuto est pour les chef² (gérer son équipe), quel que soit le rôle. */
    public const CHEF = 'chef';

    /** @var Collection<string, array{cle: string, titre: string, resume: string, famille: string, droits?: list<string>}>|null */
    private ?Collection $catalogue = null;

    /** @var array<int, list<string>> ce que chaque PG a déjà (permissions de ses rôles, « chef »), par id */
    private array $acquis = [];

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
     * Les tutos que ce PG voit, rangés par famille, pour la page Aide.
     *
     * @return Collection<string, Collection<int, array{cle: string, titre: string, resume: string, famille: string}>>
     */
    public function parFamille(Pg $pg): Collection
    {
        $visibles = $this->pour($pg);

        return collect(self::FAMILLES)
            ->map(fn (string $titre, string $famille) => $visibles->where('famille', $famille)->values())
            ->filter(fn (Collection $tutos) => $tutos->isNotEmpty());
    }

    /**
     * Les tutos que ce PG a le droit de voir, par clé.
     *
     * @return Collection<string, array{cle: string, titre: string, resume: string, famille: string}>
     */
    public function pour(Pg $pg): Collection
    {
        return $this->tous()->filter(fn (array $tuto) => $this->visiblePar($pg, $tuto['cle']));
    }

    /** Ce PG voit-il ce tuto ? (Page Aide, bulle « i », téléchargement : la même règle partout.) */
    public function visiblePar(Pg $pg, string $cle): bool
    {
        $tuto = $this->trouver($cle);
        if ($tuto === null) {
            return false;
        }
        $droits = $tuto['droits'] ?? [];
        $acquis = $this->acquis($pg);

        return $droits === []
            || in_array(Permission::AdminIresam->value, $acquis, true)
            || array_intersect($droits, $acquis) !== [];
    }

    /** @return list<string> les permissions de tous les rôles du PG, plus « chef » s'il est chef² quelque part */
    private function acquis(Pg $pg): array
    {
        return $this->acquis[$pg->id] ??= $pg->appartenances()->with('niveau')->get()
            ->flatMap(fn (MembreRole $m) => [...$m->niveau->permissions, ...($m->niveau->est_chef ? [self::CHEF] : [])])
            ->unique()->values()->all();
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
