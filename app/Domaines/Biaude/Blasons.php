<?php

namespace App\Domaines\Biaude;

/**
 * Les blasons des régions cousus sur la poche haut gauche : un dessin par bande
 * dans resources/blasons/<clé de la bande>.svg (ou .png), repris de Wikimedia Commons.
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
        'betteraves' => ['nom' => 'de Picardie', 'auteur' => 'Spedona', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_région_fr_Picardie.svg'],
        'bourguins' => ['nom' => 'de Bourgogne', 'auteur' => 'Kontributor 2K', 'licence' => 'CC BY-SA 4.0', 'fichier' => 'Blason_Philippe_II_de_Bourgogne.svg'],
        'breizhous' => ['nom' => 'de Bretagne', 'auteur' => 'Brieg', 'licence' => 'domaine public', 'fichier' => 'Armoiries_Bretagne_-_Arms_of_Brittany.svg'],
        'champs' => ['nom' => 'de la Marne', 'auteur' => 'Thom.lanaud', 'licence' => 'domaine public', 'fichier' => 'Blason_département_fr_Marne.svg'],
        'chtims' => ['nom' => 'du Nord-Pas-de-Calais', 'auteur' => 'Fhiv', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_Nord-Pas-De-Calais.svg'],
        'cotons' => ['nom' => 'de l’Aube', 'auteur' => 'Kaliforniyka', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_département_fr_Aube.svg'],
        'crochus' => ['nom' => 'de Normandie', 'auteur' => 'Thom.lanaud', 'licence' => 'CC BY-SA 4.0', 'fichier' => 'Blason_Duché_de_Normandie.svg'],
        'cuiras' => ['nom' => 'du Limousin', 'auteur' => 'Infofiltrage', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_région_fr_Limousin.svg'],
        'dauphins' => ['nom' => 'de l’Isère', 'auteur' => 'Thom.lanaud', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_département_fr_Isère.svg'],
        'foincs' => ['nom' => 'd’Alsace', 'auteur' => 'SanchoPanzaXXI', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_région_fr_Alsace.svg'],
        'franc-comts' => ['nom' => 'du Doubs', 'auteur' => 'Thom.lanaud', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_département_fr_Doubs.svg'],
        'gones' => ['nom' => 'de Lyon', 'auteur' => 'Bluebear2', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_Ville_fr_Lyon.svg'],
        'goujons' => ['nom' => 'de la Meuse', 'auteur' => 'Thom.lanaud', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_département_fr_Meuse.svg'],
        'guepes' => ['nom' => 'du Loiret', 'auteur' => 'Spedona', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_département_fr_Loiret.svg'],
        'kromagns' => ['nom' => 'du Languedoc', 'auteur' => 'Fhiv', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_Languedoc.svg'],
        'marcass' => ['nom' => 'des Ardennes', 'auteur' => 'Spedona', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_département_fr_Ardennes.svg'],
        'moselons' => ['nom' => 'de Lorraine', 'auteur' => 'Darkbob', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_Lorraine.svg'],
        'ours' => ['nom' => 'des Vosges', 'auteur' => 'Darkbob', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_département_fr_Vosges.svg'],
        'queniaux' => ['nom' => 'des Pays de la Loire', 'auteur' => 'Thom.lanaud', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_région_fr_Pays-de-la-Loire.svg'],
        'ramons' => ['nom' => 'de Savoie', 'auteur' => 'Thom.lanaud', 'licence' => 'domaine public', 'fichier' => 'Blason_duché_fr_Savoie.svg'],
        'raps' => ['nom' => 'des Pyrénées-Atlantiques', 'auteur' => 'Peter Potrowl', 'licence' => 'CC BY 3.0', 'fichier' => 'Blason_département_fr_Pyrénées-Atlantiques.svg'],
        'varoms' => ['nom' => 'de Provence-Alpes-Côte d’Azur', 'auteur' => 'Peter Potrowl', 'licence' => 'CC BY-SA 3.0', 'fichier' => "Blason_région_fr_Provence-Alpes-Côte_d'Azur.svg"],
        'zhomards' => ['nom' => 'de la Haute-Marne', 'auteur' => 'Flying jacket', 'licence' => 'domaine public', 'fichier' => 'Blason_département_fr_Haute-Marne.svg'],
        'zzurs' => ['nom' => 'de Marseille', 'auteur' => 'Darkbob', 'licence' => 'CC BY-SA 3.0', 'fichier' => 'Blason_Marseille.svg'],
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
