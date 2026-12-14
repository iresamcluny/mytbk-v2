<?php

namespace App\Domaines\Rechargement;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Un QR code en SVG (noir sur blanc, pour tous les lecteurs), avec la
 * bibliothèque bacon/bacon-qr-code (celle qu'utilise Laravel Fortify).
 */
class CodeQr
{
    public static function svg(string $texte, int $taille = 280): string
    {
        $rendu = new ImageRenderer(new RendererStyle($taille, 2), new SvgImageBackEnd);

        $svg = (new Writer($rendu))->writeString($texte);

        // Sans la déclaration XML du début : le SVG va directement dans la page.
        return trim(substr($svg, strpos($svg, '<svg')));
    }
}
