{{-- Une biaude à regarder en 3D, sans pouvoir la modifier ($options : PageBiaude::pourVoir). $nom : à qui elle est. --}}
@assets
    @vite('resources/js/biaude.js')
@endassets
<div
    wire:ignore
    x-data="biaude(@js($options))"
    x-on:keydown.escape.window="echapper()"
    x-on:resize.window.debounce.150ms="replacer()"
    x-bind:data-rendu="rendu"
    x-bind:data-sans-boutons="sansBoutons"
    class="biaude"
    data-sans-glissement
    data-sans-rafraichir
    data-test="biaude"
>
    <div class="biaude-scene">
        <canvas x-ref="scene" x-on:click="cacherLesBoutons()" x-on:pointerdown="vueChoisie = null" tabindex="0" role="img" aria-label="Biaude de {{ $nom }} en 3D. Glisse, ou utilise les flèches du clavier, pour la tourner."></canvas>
    </div>
    <p class="biaude-chargement" role="status" x-show="chargement" x-text="chargement"></p>
    <header class="biaude-entete" x-ref="entete">
        @if ($retour ?? true)
            <x-bouton-retour class="max-lg:hidden" />
        @endif
        <h1 class="biaude-titre" data-test="titre">{{ $nom }}</h1>
    </header>
    <div class="biaude-bas" x-ref="bas">
        @include('ecrans.biaude._admirer')
        <div class="biaude-boutons biaude-vues sans-barre" role="group" aria-label="Vues" x-show="vues.length">
            <template x-for="vue in vues" x-bind:key="vue.nom">
                <button type="button" class="biaude-bouton" x-on:click="choisirLaVue(vue)" x-bind:aria-pressed="vueChoisie === vue.nom" x-text="vue.nom"></button>
            </template>
        </div>
    </div>
</div>
