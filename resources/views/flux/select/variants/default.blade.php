{{--
    Liste déroulante de MyTBK : remplace le menu natif du navigateur (gris, surlignage
    bleu, différent sur chaque appareil) par une liste au style du site.

    Tout <flux:select> du site passe par ici, sans rien changer dans les écrans :
        <flux:select wire:model.live="entite" label="Quel compte ?">
            <flux:select.option value="asso">Compte Asso</flux:select.option>
        </flux:select>

    Le vrai <select> reste dans la page (caché une fois la liste prête) : c'est lui
    que Livewire lit (wire:model, wire:change) et que les tests ciblent (data-test).
    La liste visible ne fait que le piloter : resources/js/liste.js, styles dans
    app.css (« Listes déroulantes »). Sans JavaScript, le <select> natif reste affiché.
--}}
@props([
    'name' => $attributes->whereStartsWith('wire:model')->first(),
    'placeholder' => null,
    'invalid' => null,
    'size' => null,
])

@php
    $invalid ??= ($name && $errors->has($name));
    $taille = in_array($size, ['sm', 'xs'], true) ? $size : 'base';
@endphp

{{-- wire:ignore.self : le serveur ne retire pas « data-prete », posé par le navigateur. --}}
<div
    wire:ignore.self
    x-data="liste"
    x-id="['liste-bouton', 'liste-panneau', 'liste-option', 'liste-libelle']"
    x-on:listes-relire.window="lire()"
    {{ $attributes->only('class')->class('liste') }}
    data-liste
    data-taille="{{ $taille }}"
>
    <select
        {{ $attributes->except('class')->class('liste-native') }}
        x-ref="natif"
        tabindex="-1"
        aria-hidden="true"
        @if ($invalid) aria-invalid="true" data-invalid @endif
        @isset ($name) name="{{ $name }}" @endisset
        data-flux-control
        data-flux-select-native
        data-flux-group-target
    >
        <?php if ($placeholder): ?>
            <option value="" disabled selected class="placeholder">{{ $placeholder }}</option>
        <?php endif; ?>

        {{ $slot }}
    </select>

    {{-- wire:ignore : c'est le navigateur qui tient ce bouton et cette liste à jour, pas le serveur. --}}
    <button
        type="button"
        wire:ignore
        x-ref="bouton"
        class="liste-bouton"
        role="combobox"
        aria-haspopup="listbox"
        x-bind:id="$id('liste-bouton')"
        x-bind:aria-expanded="ouvert ? 'true' : 'false'"
        x-bind:aria-controls="$id('liste-panneau')"
        x-bind:aria-activedescendant="ouvert && actif >= 0 ? $id('liste-option') + '-' + actif : null"
        x-bind:aria-invalid="invalide ? 'true' : null"
        x-bind:disabled="desactive"
        x-on:click="basculer()"
        x-on:keydown="touche($event)"
        data-liste-bouton
    >
        <span class="liste-valeur" x-text="libelle" x-bind:data-vide="indice < 0 || vide"></span>
        <flux:icon.chevrons-up-down variant="micro" class="liste-chevron" aria-hidden="true" />
    </button>

    <div
        wire:ignore
        x-ref="panneau"
        popover="manual"
        role="listbox"
        tabindex="-1"
        class="liste-panneau"
        x-bind:id="$id('liste-panneau')"
        x-bind:data-ouvert="ouvert"
        x-bind:data-en-haut="enHaut"
        data-liste-panneau
    >
        <template x-for="o in options" x-bind:key="o.i">
            <div
                role="option"
                class="liste-option"
                x-bind:id="$id('liste-option') + '-' + o.i"
                x-bind:aria-selected="o.i === indice ? 'true' : 'false'"
                x-bind:aria-disabled="o.inactif ? 'true' : null"
                x-bind:data-actif="o.i === actif"
                x-on:click="choisir(o.i)"
                x-on:pointermove="survoler(o.i)"
            >
                <span class="liste-option-texte" x-text="o.texte"></span>
                <flux:icon.check variant="micro" class="liste-coche" aria-hidden="true" />
            </div>
        </template>
    </div>
</div>
