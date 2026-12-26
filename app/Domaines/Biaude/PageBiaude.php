<?php

namespace App\Domaines\Biaude;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Reglages\Modules;
use App\Domaines\Reglages\Reglages;

/**
 * Ce que la page donne au navigateur (resources/js/biaude.js) : fichiers,
 * listes, limites et adresses. Commun à « Ma Biaude » et à la visionneuse.
 */
class PageBiaude
{
    public function __construct(private FichiersBiaude $fichiers, private PartagesBiaude $partages) {}

    /** Pour « Ma Biaude ». `$inspiration` : la biaude du Zagrisoscope dont on veut reprendre galons et couleurs. */
    public function pour(Pg $pg, ?int $inspiration = null): array
    {
        $partage = $this->partages->partageDe($pg);

        return $this->commun() + [
            'pg' => $pg->id,
            'buque' => (string) $pg->buque,
            'fams' => (string) $pg->fams,
            'proms' => (string) $pg->promo,
            'exemple' => ExempleBiaude::reglages(),
            'limites' => [
                'images' => (int) Reglages::valeur('biaude.images_max'),
                'tranches' => (int) Reglages::valeur('biaude.tranches_max'),
                'posees' => (int) Reglages::valeur('biaude.posees_max'),
                'galons' => (int) Reglages::valeur('biaude.galons_max'),
                'patchs' => (int) Reglages::valeur('biaude.patchs_max'),
            ],
            'apparences' => [
                'liste' => route('qveur.biaude.apparences'),
                'une' => route('qveur.biaude.apparences.voir', ['apparence' => '__ID__']),
            ],
            'partages' => [
                'liens' => route('qveur.biaude.liens'),
                'unLien' => route('qveur.biaude.liens.supprimer', ['apparence' => '__ID__']),
                'zagrisoscope' => Modules::actif(Modules::ZAGRISOSCOPE) ? route('qveur.zagrisoscope') : null,
                'montree' => $partage !== null,
                'inspirer' => (bool) $partage?->inspirer,
                'inspiration' => $inspiration ? route('qveur.zagrisoscope.inspiration', $inspiration) : null,
            ],
        ];
    }

    /** Pour regarder la biaude d'un autre, sans pouvoir la modifier. */
    public function pourVoir(ApparenceBiaude $copie): array
    {
        $pg = Pg::query()->findOrFail($copie->pg_id);

        return $this->commun() + [
            'pg' => 0,
            'buque' => (string) $pg->buque,
            'fams' => (string) $pg->fams,
            'proms' => (string) $pg->promo,
            // Rien n'est refusé à l'affichage : c'est l'enregistrement qui a compté.
            'limites' => ['images' => 99, 'tranches' => 99, 'posees' => 99, 'galons' => 99, 'patchs' => 99],
            'apparences' => null,
            'partages' => null,
            'aVoir' => route('qveur.biaude.partages.voir', $copie->jeton),
        ];
    }

    private function commun(): array
    {
        return [
            'fichiers' => $this->fichiers->adresses(),
            'bandes' => Bandes::pourLaPage(),
            'blasons' => Blasons::pourLaPage(),
            'zones' => Zones::noms(),
            'galons' => [
                'places' => Galons::PLACES,
                'duCorps' => Galons::PLACES_DU_CORPS,
                'libres' => Galons::PLACES_LIBRES,
                'styles' => Galons::STYLES,
                'drapeaux' => Galons::DRAPEAUX,
            ],
        ];
    }
}
