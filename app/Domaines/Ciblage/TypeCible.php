<?php

namespace App\Domaines\Ciblage;

/** À qui s'adresse un sondage, une annonce ou une plage d'amphi, quand ce n'est pas à tout le monde. */
enum TypeCible: string
{
    /** Les PG d'une promo (la valeur est la promo, « 225 »). */
    case Promo = 'promo';
    /** Les membres d'un groupe (la valeur est le numéro du groupe). */
    case Groupe = 'groupe';
    /** Les membres d'un rôle (la valeur est le numéro du rôle). */
    case Role = 'role';
    /** Ceux qui ont ce niveau dans n'importe quel rôle (la valeur est son nom : « chef² »). */
    case Niveau = 'niveau';
}
