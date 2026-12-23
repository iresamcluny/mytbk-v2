<?php

namespace App\Domaines\Biaude;

/**
 * Les blasons des régions cousus sur la poche haut gauche : un dessin par bande
 * dans resources/blasons/<clé de la bande>.svg, repris de Wikimedia Commons.
 *
 * La licence demande de citer l'auteur : la page affiche ce crédit sous le choix
 * du blason, et resources/blasons/LICENCES.md le garde à côté des fichiers.
 * Le blason de Paris n'est pas ici : il est dessiné dans blasons.js.
 */
class Blasons
{
    private const COMMONS = 'https://commons.wikimedia.org/wiki/File:';

    /** Clé de la bande => à qui est ce blason, son auteur, sa licence, le nom du fichier sur Commons. */
    public const LISTE = [
        'anguilles' => ['nom' => 'de Seine-et-Marne', 'auteur' => 'Spedona', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_département_fr_Seine-et-Marne.svg'],
        'arvernes' => ['nom' => 'du Puy-de-Dôme', 'auteur' => 'Thom.lanaud', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_département_fr_Puy-de-Dôme.svg'],
        'champs' => ['nom' => 'de la Marne', 'auteur' => 'Thom.lanaud', 'licence' => 'domaine public', 'fichier' => 'Blason_département_fr_Marne.svg'],
        'cotons' => ['nom' => 'de l’Aube', 'auteur' => 'Kaliforniyka', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_département_fr_Aube.svg'],
        'dauphins' => ['nom' => 'de l’Isère', 'auteur' => 'Thom.lanaud', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_département_fr_Isère.svg'],
        'franc-comts' => ['nom' => 'du Doubs', 'auteur' => 'Thom.lanaud', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_département_fr_Doubs.svg'],
        'goujons' => ['nom' => 'de la Meuse', 'auteur' => 'Thom.lanaud', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_département_fr_Meuse.svg'],
        'queniaux' => ['nom' => 'des Pays de la Loire', 'auteur' => 'Thom.lanaud', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_région_fr_Pays-de-la-Loire.svg'],
        'ramons' => ['nom' => 'de Savoie', 'auteur' => 'Thom.lanaud', 'licence' => 'domaine public', 'fichier' => 'Blason_duché_fr_Savoie.svg'],
    ];

    /** @return array<string, array{nom: string, credit: string, page: string}> */
    public static function pourLaPage(): array
    {
        return array_map(fn (array $blason) => [
            'nom' => $blason['nom'],
            'credit' => $blason['auteur'].', '.$blason['licence'],
            'page' => self::COMMONS.rawurlencode($blason['fichier']),
        ], self::LISTE);
    }
}
