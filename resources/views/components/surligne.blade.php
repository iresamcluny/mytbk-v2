{{--
    Surligne dans un texte ce que la recherche a trouvé (sans accent ni majuscule).
    Usage : <x-surligne :texte="$pg->buque" :recherche="$recherche" />
    Le découpage est fait par RecherchePg::morceaux, la même règle que la recherche.
    Chaque morceau est échappé (e()) : aucun HTML venu d'un nom ne passe.
--}}
@props(['texte', 'recherche' => ''])
@php
    $html = '';
    foreach (\App\Domaines\Annuaire\RecherchePg::morceaux($texte, $recherche) as [$morceau, $trouve]) {
        $html .= $trouve ? '<mark class="surligne">'.e($morceau).'</mark>' : e($morceau);
    }
@endphp
{!! $html !!}
