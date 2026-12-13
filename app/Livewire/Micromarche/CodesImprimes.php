<?php

namespace App\Livewire\Micromarche;

use App\Domaines\Droits\Permission;
use App\Domaines\Micromarche\CodeBarres128;
use App\Domaines\Micromarche\Micromarche;
use App\Livewire\Service\BarDuModeService;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * La page des codes à imprimer et afficher sur place, pour les articles sans
 * code-barres (fruits, vrac, fait maison) : le PG les scanne comme les autres.
 * Permission « Modifier la liste des consos » sur le rôle du pian's.
 */
#[Title('Codes à imprimer')]
class CodesImprimes extends Component
{
    use BarDuModeService;

    /** Aussi les articles qui ont déjà un code-barres (utile pour une affiche complète). */
    public bool $tout = false;

    public function render(Micromarche $micromarche)
    {
        $bar = $this->barAutorise(Permission::GererProduits);
        abort_unless($bar->libre_service, 403, 'Cet écran est celui d’un pian’s en libre-service (le micromarché).');

        $produits = $this->tout ? $micromarche->produits($bar) : $micromarche->produitsSansCodeBarres($bar);

        return view('ecrans.micromarche.codes', [
            'bar' => $bar,
            'codes' => $produits->map(fn ($p) => [
                'produit' => $p,
                'code' => Micromarche::codeInterne($p),
                'svg' => CodeBarres128::svg(Micromarche::codeInterne($p)),
            ]),
        ]);
    }
}
