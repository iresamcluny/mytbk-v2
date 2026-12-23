<?php

namespace App\Domaines\Biaude;

/**
 * Les galons : de petites bandes cousues le long des coutures de la biaude, ou
 * à la hauteur de son choix. Où ils se posent est dans resources/js/biaude/galons.js,
 * leur dessin dans rubans.js et drapeaux.js : mêmes clés, un test le vérifie.
 *
 * Les clés sont gardées dans les apparences enregistrées : on peut corriger un
 * nom, jamais une clé.
 */
class Galons
{
    public const PLACES = [
        'fanal' => 'Sous les fanals',
        'epaule' => 'Épaulettes (du fanal au col)',
        'emmanchure' => 'Emmanchure (haut de la manche)',
        'poignet' => 'Poignets',
        'manche' => 'Sur la manche',
        'rallonge' => 'Au-dessus de la rallonge',
        'pectoraux' => 'Sous les pectoraux',
        'corps' => 'Autour du corps',
    ];

    /** Celles qui font le tour du corps : pas de côté à choisir. */
    public const PLACES_DU_CORPS = ['rallonge', 'pectoraux', 'corps'];

    /** Celles dont on choisit la hauteur. */
    public const PLACES_LIBRES = ['manche', 'corps'];

    public const COTES = ['deux', 'gauche', 'droite'];

    public const STYLES = [
        'dentelle' => 'Dentelle festonnée',
        'dentelle_fine' => 'Dentelle fine (picots)',
        'uni' => 'Bande unie',
        'surpique' => 'Ruban surpiqué',
        'gros_grain' => 'Gros-grain rayé',
        'croquet' => 'Croquet (zigzag)',
        'tresse' => 'Galon tressé',
        'pompons' => 'Galon à pompons',
        'satin' => 'Satin à liseré doré',
        'drapeau' => 'Drapeau',
        'image' => 'Mon image',
    ];

    public const DRAPEAUX = [
        'fr' => 'France',
        'de' => 'Allemagne',
        'it' => 'Italie',
        'es' => 'Espagne',
        'be' => 'Belgique',
        'nl' => 'Pays-Bas',
        'lu' => 'Luxembourg',
        'pt' => 'Portugal',
        'gb' => 'Royaume-Uni',
        'ie' => 'Irlande',
        'ch' => 'Suisse',
        'at' => 'Autriche',
        'pl' => 'Pologne',
        'se' => 'Suède',
        'dk' => 'Danemark',
        'no' => 'Norvège',
        'fi' => 'Finlande',
        'gr' => 'Grèce',
        'ua' => 'Ukraine',
        'eu' => 'Union européenne',
        'arc_en_ciel' => '10%/15%',
    ];

    /** Largeur d'un galon, en millimètres. */
    public const LARGEUR = [6, 50];
}
