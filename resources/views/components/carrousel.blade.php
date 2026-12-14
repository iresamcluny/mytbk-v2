{{-- Les images d'une annonce, une à la fois : on glisse du doigt, on clique les flèches
     ou les points, ou on utilise les flèches du clavier. Pas de défilement automatique
     (WCAG 2.2.2). Une seule image : pas de commandes.
     Usage : <x-carrousel :images="[['url' => …, 'alt' => …, 'largeur' => …, 'hauteur' => …]]" />
     Le défilement est dans resources/js/annonces.js, les styles dans app.css (« Annonces »). --}}
@props(['images', 'grand' => false])
@php($nombre = count($images))
<div
    @if ($nombre > 1) x-data="carrousel({{ $nombre }})" @endif
    role="group" aria-roledescription="carrousel" aria-label="Images de l’annonce"
    {{ $attributes->class(['carrousel', 'carrousel-grand' => $grand]) }}
    data-test="carrousel"
>
    <div
        @if ($nombre > 1)
            x-ref="piste" x-on:scroll.passive="suivre()"
            x-on:keydown.arrow-left.prevent="aller(-1)" x-on:keydown.arrow-right.prevent="aller(1)"
            tabindex="0" aria-label="Images, flèches gauche et droite pour changer"
        @endif
        class="carrousel-piste"
    >
        @foreach ($images as $i => $image)
            <figure class="carrousel-diapo" role="group" aria-roledescription="diapositive" aria-label="{{ $i + 1 }} sur {{ $nombre }}">
                <img
                    src="{{ $image['url'] }}" alt="{{ $image['alt'] }}"
                    @if (! empty($image['largeur']) && ! empty($image['hauteur'])) width="{{ $image['largeur'] }}" height="{{ $image['hauteur'] }}" @endif
                    loading="{{ $i === 0 ? 'eager' : 'lazy' }}" decoding="async" draggable="false"
                >
            </figure>
        @endforeach
    </div>

    @if ($nombre > 1)
        <button type="button" class="carrousel-fleche carrousel-precedent appui" x-on:click="aller(-1)" x-bind:disabled="index === 0" aria-label="Image précédente" data-test="image-precedente">
            <flux:icon.chevron-left variant="mini" />
        </button>
        <button type="button" class="carrousel-fleche carrousel-suivant appui" x-on:click="aller(1)" x-bind:disabled="index === total - 1" aria-label="Image suivante" data-test="image-suivante">
            <flux:icon.chevron-right variant="mini" />
        </button>
        <div class="carrousel-points">
            @for ($i = 0; $i < $nombre; $i++)
                <button type="button" class="carrousel-point" x-on:click="allerA({{ $i }})" x-bind:aria-current="index === {{ $i }} ? 'true' : null" aria-label="Image {{ $i + 1 }} sur {{ $nombre }}"></button>
            @endfor
        </div>
        <p class="sr-only" role="status" aria-live="polite" x-text="'Image ' + (index + 1) + ' sur ' + total"></p>
    @endif
</div>
