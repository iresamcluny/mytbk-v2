<?php

namespace App\Http\Controllers;

use App\Domaines\Annuaire\CarteContact;
use Symfony\Component\HttpFoundation\Response;

/** Téléchargements : polices Trad's (page Ressources, droit « voir-qveur » vérifié dans la route) et Vcards d'une prom's (annuaire, tout PG connecté). */
class QveurController extends Controller
{
    public const POLICES = [
        'clunsois' => 'clunsois_complet.ttf',
        'zagoth' => 'zagoth_complet.ttf',
    ];

    public function police(string $nom): Response
    {
        abort_unless(isset(self::POLICES[$nom]), 404);

        return response()->download(resource_path('polices/'.self::POLICES[$nom]));
    }

    public function vcard(string $promo, CarteContact $cartes): Response
    {
        $contenu = in_array($promo, $cartes->promos(), true) ? $cartes->pourPromo($promo) : null;
        abort_if($contenu === null, 404);

        return response($contenu, 200, [
            'Content-Type' => 'text/vcard; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="prom-'.preg_replace('/[^A-Za-z0-9_-]/', '', $promo).'.vcf"',
        ]);
    }
}
