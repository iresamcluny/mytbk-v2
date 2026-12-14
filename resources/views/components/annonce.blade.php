{{-- Une annonce telle que la voit un PG : titre, images en carrousel, texte.
     Sert à l'accueil, à la page « Annonces », à la page de connexion et à l'aperçu de l'éditeur.
     $images : liste de ['url', 'alt', 'largeur', 'hauteur']. $html : le texte déjà rendu (Annonce::enHtml). --}}
@props(['titre', 'html' => null, 'images' => [], 'importante' => false, 'date' => null, 'grand' => false])
<article {{ $attributes->class(['annonce', 'annonce-importante' => $importante]) }} data-test="annonce">
    @if ($importante || $date)
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            @if ($importante)
                <flux:badge size="sm" color="amber" icon="exclamation-circle" data-test="badge-importante">Importante</flux:badge>
            @endif
            @if ($date)
                <span class="text-sm text-texte-doux">{{ $date }}</span>
            @endif
        </div>
    @endif
    <h2 class="annonce-titre">{{ $titre }}</h2>
    @if (count($images))
        <x-carrousel :images="$images" :grand="$grand" />
    @endif
    @if ($html && trim(strip_tags((string) $html)) !== '')
        <div class="annonce-texte">{!! $html !!}</div>
    @endif
</article>
