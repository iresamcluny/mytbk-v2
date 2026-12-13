{{-- Sur téléphone la bulle prend la largeur de l'écran (marge de 1 rem) au lieu de dépasser.
     Petite bulle « i » : explique en deux phrases ce que fait une fonction, sans
     alourdir l'écran. Un clic ouvre, un clic ailleurs ou Échap ferme.
     Usage : <flux:heading>Titre <x-info>Explication courte.</x-info></flux:heading> --}}
@props(['droite' => false])
<span
    x-data="{ ouvert: false }"
    x-on:keydown.escape.window="ouvert = false"
    x-on:click.outside="ouvert = false"
    class="relative inline-flex align-middle"
    data-test="info"
>
    <button
        type="button"
        x-on:click="ouvert = ! ouvert"
        x-bind:aria-expanded="ouvert"
        aria-label="Explication"
        class="zone-tactile inline-flex size-5 items-center justify-center rounded-full border border-ligne text-xs font-semibold text-texte-doux transition hover:bg-surface-2 hover:text-texte"
    >i</button>
    <span
        x-show="ouvert"
        x-cloak
        x-transition.opacity.duration.100ms
        role="note"
        @class([
            'absolute top-full z-30 mt-2 w-64 rounded-panneau border border-ligne bg-surface p-3 text-left text-sm font-normal leading-snug text-texte shadow-flottant max-sm:fixed max-sm:inset-x-4 max-sm:top-auto max-sm:w-auto',
            'right-0' => $droite,
            'left-0' => ! $droite,
        ])
    >{{ $slot }}</span>
</span>
