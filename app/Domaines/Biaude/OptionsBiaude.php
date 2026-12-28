<?php

namespace App\Domaines\Biaude;

use App\Domaines\Reglages\Reglages;
use Illuminate\Validation\Rule;

/**
 * Les options d'une apparence, en plus de la moutarde et des images : fanals,
 * bande, poches, zones grises, manches (tranches et images posées), galons,
 * patchs et pins. Elles arrivent du navigateur en JSON : ici, on dit ce qui est
 * accepté et on ne garde que ça.
 *
 * La clé « fanaux » date d'avant : on dit « fanals », mais des apparences
 * enregistrées la portent déjà.
 */
class OptionsBiaude
{
    public const COTES = ['gauche', 'droit'];

    public const MANCHES = ['gauche', 'droite'];

    public const POCHES = ['haut_gauche', 'haut_droite', 'bas_gauche', 'bas_droite'];

    /** Blason « comme ma bande » (le défaut), sinon la clé d'une bande, ou vide. */
    public const BLASON_DE_LA_BANDE = 'bande';

    /** Règles de validation, sous la clé « options ». */
    public static function regles(): array
    {
        $regles = [
            'options' => ['nullable', 'array'],
            'options.bande' => ['nullable', Rule::in(array_keys(Bandes::LISTE))],
            'options.fanaux.portes' => ['nullable', 'boolean'],
            'options.fanaux.bouts' => ['nullable', 'boolean'],
            'options.poches.droite' => ['nullable', 'boolean'],
            'options.poches.blason' => ['nullable', Rule::in([self::BLASON_DE_LA_BANDE, ...array_keys(Bandes::LISTE)])],
            'options.manches.liees' => ['nullable', 'boolean'],
            'options.galons' => ['nullable', 'array', 'list', 'max:'.(int) Reglages::valeur('biaude.galons_max')],
            'options.galons.*.place' => ['required', Rule::in(array_keys(Galons::PLACES))],
            'options.galons.*.cote' => ['required', Rule::in(Galons::COTES)],
            // En % : de l'épaule au poignet sur une manche, du bas vers les épaules autour du corps.
            'options.galons.*.hauteur' => ['required', 'integer', 'between:0,100'],
            'options.galons.*.style' => ['required', Rule::in(array_keys(Galons::STYLES))],
            'options.galons.*.drapeau' => ['required', Rule::in(array_keys(Galons::DRAPEAUX))],
            'options.galons.*.couleur' => ['required', 'string', 'regex:/^#[0-9a-f]{6}$/'],
            'options.galons.*.largeur' => ['required', 'integer', 'between:'.implode(',', Galons::LARGEUR)],
            'options.patchs' => ['nullable', 'array', 'list', 'max:'.(int) Reglages::valeur('biaude.patchs_max')],
            'options.patchs.*.genre' => ['required', Rule::in(['patch', 'pin'])],
            'options.patchs.*.taille' => ['required', 'integer', 'between:15,300'],
            'options.patchs.*.rotation' => ['required', 'integer', 'between:-180,180'],
            // Où il est posé, en mètres autour du centre de la biaude, et vers où il regarde.
            'options.patchs.*.point' => ['required', 'array', 'list', 'size:3'],
            'options.patchs.*.point.*' => ['required', 'numeric', 'between:-5,5'],
            'options.patchs.*.normale' => ['required', 'array', 'list', 'size:3'],
            'options.patchs.*.normale.*' => ['required', 'numeric', 'between:-1.01,1.01'],
        ];
        foreach (self::COTES as $cote) {
            $regles["options.fanaux.$cote.taille"] = ['nullable', 'integer', 'between:20,100'];
            $regles["options.fanaux.$cote.position"] = ['nullable', 'integer', 'between:-150,150'];
            $regles["options.fanaux.$cote.rotation"] = ['nullable', 'integer', 'between:-180,180'];
        }
        foreach (self::POCHES as $poche) {
            $regles["options.poches.cadrages.$poche"] = ['nullable', Rule::in(Apparences::CADRAGES)];
        }
        foreach (array_keys(Zones::noms()) as $zone) {
            $regles["options.zones.$zone.couleur"] = ['nullable', 'string', 'regex:/^#[0-9a-f]{6}$/'];
            $regles["options.zones.$zone.cadrage"] = ['nullable', Rule::in(Apparences::CADRAGES)];
        }
        foreach (self::MANCHES as $manche) {
            $tranches = (int) Reglages::valeur('biaude.tranches_max');
            $regles["options.manches.$manche.coupes"] = ['nullable', 'array', 'list', 'max:'.($tranches - 1)];
            $regles["options.manches.$manche.coupes.*"] = ['numeric', 'between:0,1'];
            $regles["options.manches.$manche.tranches"] = ['nullable', 'array', 'list', 'max:'.$tranches];
            // Une couleur, « image » (envoyée à part) ou rien : le tissu gris.
            $regles["options.manches.$manche.tranches.*"] = ['nullable', 'string', 'regex:/^(image|#[0-9a-f]{6})$/'];
            // Les images posées sur la manche dépliée : où (0 à l'épaule, 1 au poignet ; 0,5 sur le dessus du bras),
            // la largeur en % de la longueur de la manche, et l'angle.
            $regles["options.manches.$manche.posees"] = ['nullable', 'array', 'list', 'max:'.(int) Reglages::valeur('biaude.posees_max')];
            $regles["options.manches.$manche.posees.*.bras"] = ['required', 'numeric', 'between:0,1'];
            $regles["options.manches.$manche.posees.*.tour"] = ['required', 'numeric', 'between:0,1'];
            $regles["options.manches.$manche.posees.*.taille"] = ['required', 'integer', 'between:4,100'];
            $regles["options.manches.$manche.posees.*.rotation"] = ['required', 'integer', 'between:-180,180'];
        }

        return $regles;
    }

    /** Les options validées, complètes et sans rien d'autre ; null pour une apparence qui n'en a pas. */
    public static function ranger(?array $o): ?array
    {
        if ($o === null) {
            return null;
        }

        return [
            'fanaux' => [
                'portes' => (bool) data_get($o, 'fanaux.portes', false),
                'bouts' => (bool) data_get($o, 'fanaux.bouts', false),
                ...self::pourChacun(self::COTES, fn (string $c) => [
                    'taille' => (int) (data_get($o, "fanaux.$c.taille") ?? 60),
                    'position' => (int) (data_get($o, "fanaux.$c.position") ?? 0),
                    'rotation' => (int) (data_get($o, "fanaux.$c.rotation") ?? 0),
                ]),
            ],
            'bande' => (string) ($o['bande'] ?? ''),
            'poches' => [
                'droite' => (bool) data_get($o, 'poches.droite', false),
                'blason' => (string) data_get($o, 'poches.blason', ''),
                'cadrages' => self::pourChacun(self::POCHES, fn (string $p) => data_get($o, "poches.cadrages.$p") ?? 'remplir'),
            ],
            'zones' => self::pourChacun(array_keys(Zones::noms()), fn (string $z) => [
                'couleur' => data_get($o, "zones.$z.couleur"),
                'cadrage' => data_get($o, "zones.$z.cadrage") ?? 'remplir',
            ]),
            'manches' => [
                'liees' => (bool) data_get($o, 'manches.liees', true),
                ...self::pourChacun(self::MANCHES, function (string $m) use ($o) {
                    $coupes = collect(data_get($o, "manches.$m.coupes") ?? [])->map(fn ($c) => round((float) $c, 4))->sort()->values()->all();
                    $tranches = data_get($o, "manches.$m.tranches") ?? [];

                    // Toujours une tranche de plus que de découpes.
                    return [
                        'coupes' => $coupes,
                        'tranches' => array_slice(array_pad($tranches, count($coupes) + 1, null), 0, count($coupes) + 1),
                        'posees' => collect(data_get($o, "manches.$m.posees") ?? [])->map(fn (array $p) => [
                            'bras' => round((float) $p['bras'], 4),
                            'tour' => round((float) $p['tour'], 4),
                            'taille' => (int) $p['taille'],
                            'rotation' => (int) $p['rotation'],
                        ])->all(),
                    ];
                }),
            ],
            'galons' => collect($o['galons'] ?? [])->map(fn (array $g) => [
                'place' => $g['place'],
                'cote' => $g['cote'],
                'hauteur' => (int) $g['hauteur'],
                'style' => $g['style'],
                'drapeau' => $g['drapeau'],
                'couleur' => $g['couleur'],
                'largeur' => (int) $g['largeur'],
            ])->all(),
            'patchs' => collect($o['patchs'] ?? [])->map(fn (array $p) => [
                'genre' => $p['genre'],
                'taille' => (int) $p['taille'],
                'rotation' => (int) $p['rotation'],
                'point' => array_map(fn ($v) => round((float) $v, 5), $p['point']),
                'normale' => array_map(fn ($v) => round((float) $v, 5), $p['normale']),
            ])->all(),
        ];
    }

    private static function pourChacun(array $noms, callable $faire): array
    {
        return collect($noms)->mapWithKeys(fn (string $nom) => [$nom => $faire($nom)])->all();
    }
}
