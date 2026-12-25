<?php

namespace App\Domaines\Rechargement;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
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

    /**
     * Le même, en lignes de 0 (blanc) et de 1 (noir), pour qui le dessine lui-même
     * (la fiche de fabrication de « Ma Biaude », un PDF fait dans le navigateur).
     *
     * @return list<string>
     */
    public static function points(string $texte): array
    {
        $grille = Encoder::encode($texte, ErrorCorrectionLevel::M())->getMatrix();

        return array_map(
            fn (int $y) => implode('', array_map(fn (int $x) => $grille->get($x, $y) === 1 ? '1' : '0', range(0, $grille->getWidth() - 1))),
            range(0, $grille->getHeight() - 1),
        );
    }
}
