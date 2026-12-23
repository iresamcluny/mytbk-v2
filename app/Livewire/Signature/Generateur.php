<?php

namespace App\Livewire\Signature;

use App\Domaines\Droits\Permission;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * « Signature gadz » (depuis Ressources) : prom's, bande, boquette, buque, fam's
 * et boul'ss, exportés en SVG, PNG ou PDF. Tout le dessin se passe dans le
 * navigateur (resources/js/signature.js) : rien n'est enregistré sur le serveur.
 * Les polices Clun'sois et Zagoth sont celles de la page Ressources.
 */
#[Title('Signature gadz')]
class Generateur extends Component
{
    public function mount(): void
    {
        abort_unless(Auth::user()->aLaPermission(Permission::VoirQveur) || Auth::user()->estAdminIresam(), 403);
    }

    public function render()
    {
        $pg = Auth::user();

        return view('ecrans.signature.generateur', [
            'options' => [
                // La signature commence par ce qu'on sait du PG ; il change tout ensuite.
                'depart' => array_filter([
                    'buque' => (string) $pg->buque,
                    'fams' => (string) $pg->fams,
                    'proms' => (string) $pg->tbk.$pg->promo,
                ], fn (string $valeur) => trim($valeur) !== ''),
                'polices' => [
                    ['id' => 'clunsois', 'label' => 'Clun’sois (défaut)', 'url' => route('qveur.police', 'clunsois'), 'format' => 'truetype', 'mime' => 'font/ttf'],
                    ['id' => 'zagoth', 'label' => 'Zagoth', 'url' => route('qveur.police', 'zagoth'), 'format' => 'truetype', 'mime' => 'font/ttf'],
                ],
            ],
        ]);
    }
}
