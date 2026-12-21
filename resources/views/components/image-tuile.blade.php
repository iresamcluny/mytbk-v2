{{--
    L'image d'une tuile de caisse (logo d'une bière, photo d'un snack) : à droite
    de la tuile, centrée en hauteur, jamais déformée. Décorative : le nom de la
    conso est écrit à côté. Le nom lui laisse la place (pr-12 ou pr-14 dans la tuile) ;
    sur une tuile étroite (PC, quatre colonnes) l'image est un peu plus petite.
--}}
@props(['src'])

<img src="{{ $src }}" alt="" loading="lazy" draggable="false" {{ $attributes->class('pointer-events-none absolute top-1/2 -translate-y-1/2 rounded-md object-contain') }}>
