{{--
    Surligne dans un texte ce que la recherche a trouvé (sans accent ni majuscule).
    Usage : <x-surligne :texte="$pg->buque" :recherche="$recherche" />
    Un texte qui n'est qu'une fam's : ajouter « fams » (le 156 prend sa police, voir Fams156).
    Le découpage est fait par RecherchePg::morceaux, la même règle que la recherche.
    Chaque morceau est échappé (e()) : aucun HTML venu d'un nom ne passe.
--}}
@props(['texte', 'recherche' => '', 'fams' => false])
{{ $fams ? \App\Domaines\Annuaire\Fams156::fams($texte, $recherche) : \App\Domaines\Annuaire\Fams156::phrase($texte, $recherche) }}
