{{-- Aperçu d'une tuile de caisse, tel qu'elle s'affichera (gestion des consos). --}}
@props(['nom', 'prix', 'couleur' => null, 'touche' => null, 'favori' => false, 'image' => null])

<div {{ $attributes->class('relative flex h-16 w-44 shrink-0 flex-col justify-between overflow-hidden rounded-tuile border border-ligne bg-tuile py-2 pr-2 pl-3 text-left') }}>
    <span class="absolute inset-y-0 left-0 w-1" style="background-color: {{ $couleur ?: 'transparent' }}"></span>
    @if ($image)
        <x-image-tuile :src="$image" class="right-2 size-10" data-test="apercu-image" />
    @endif
    {{-- La place à droite suit l'image, ou les repères affichés (étoile, touche), pour que le nom ne passe pas dessous. --}}
    <span class="line-clamp-1 text-sm leading-tight font-semibold" style="padding-right: {{ $image ? 2.75 : 0.5 + ($favori ? 1 : 0) + ($touche ? 2 : 0) }}rem" title="{{ $nom }}">{{ $nom }}</span>
    <span class="text-xs text-texte-doux tabular-nums">{{ $prix }}</span>
    <span @class(['absolute top-1.5 right-1.5 flex items-center gap-1', 'rounded bg-tuile' => $image])>
        @if ($favori)
            <flux:icon.star variant="micro" class="text-texte-doux" />
        @endif
        @if ($touche)
            <kbd class="rounded border border-ligne px-1 text-[0.625rem] leading-4 text-texte-doux">{{ $touche }}</kbd>
        @endif
    </span>
</div>
