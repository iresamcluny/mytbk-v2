<?php

namespace App\Http\Controllers;

use App\Domaines\Reglages\Reglages;
use Illuminate\View\View;

/**
 * Pages publiques (§ 2.7) : confidentialité, mentions légales, charte.
 * Lisibles sans être connecté. Les noms et adresses viennent des réglages
 * rgpd.* : ils changent sans toucher au code.
 */
class PagesLegalesController extends Controller
{
    public function confidentialite(): View
    {
        return view('ecrans.rgpd.confidentialite', [
            ...$this->identite(),
            'ipMois' => Reglages::valeur('rgpd.ip_conservation_mois'),
            'importJours' => Reglages::valeur('rgpd.import_conservation_jours'),
        ]);
    }

    public function mentionsLegales(): View
    {
        return view('ecrans.rgpd.mentions-legales', [
            ...$this->identite(),
            'hebergeur' => Reglages::valeur('rgpd.hebergeur'),
        ]);
    }

    public function charte(): View
    {
        return view('ecrans.rgpd.charte');
    }

    private function identite(): array
    {
        return [
            'responsable' => Reglages::valeur('rgpd.responsable'),
            'adresse' => Reglages::valeur('rgpd.adresse'),
            'contact' => Reglages::valeur('rgpd.contact'),
            'referent' => Reglages::valeur('rgpd.referent'),
        ];
    }
}
