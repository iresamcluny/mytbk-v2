{{--
    Section repliable : un titre qui est un bouton, et son contenu qui glisse
    (classe .repli de app.css). À mettre dans un parent x-data="repliables"
    (resources/js/repli.js). Le contenu replié est inerte : ni focus clavier,
    ni lecteur d'écran.
    Usage : <x-repli cle="masquees" titre="Masquées" :compte="3" ferme> … </x-repli>
    Un petit complément à côté du titre (bulle « i », case « Tout »…) : <x-slot:info>.
    Un compteur calculé par Alpine : :compte-js="'…expression JS…'" (sinon :compte).
--}}
@props(['cle', 'titre', 'compte' => null, 'compteJs' => null, 'ferme' => false, 'info' => null])

<section {{ $attributes }} x-init="enregistrer('{{ $cle }}', @js($ferme))" data-repli="{{ $cle }}">
    <div class="flex items-center gap-2">
        <button
            type="button"
            class="appui -mx-2 flex min-h-11 flex-1 items-center gap-2 rounded-md px-2 text-left font-medium"
            x-on:click="basculer('{{ $cle }}')"
            x-bind:aria-expanded="estOuvert('{{ $cle }}')"
            aria-controls="repli-{{ $cle }}"
            aria-expanded="{{ $ferme ? 'false' : 'true' }}"
            data-test="repli-{{ $cle }}"
        >
            <flux:icon.chevron-right variant="micro" class="shrink-0 text-texte-doux transition-transform duration-200" x-bind:class="estOuvert('{{ $cle }}') && 'rotate-90'" />
            <span>{{ $titre }}</span>
            @if ($compte !== null)
                <span class="font-normal text-texte-doux tabular-nums">({{ $compte }})</span>
            @elseif ($compteJs !== null)
                {{-- compteur calculé dans le navigateur (ex. « 2 / 5 » cochées) --}}
                <span class="font-normal text-texte-doux tabular-nums" x-text="{{ $compteJs }}"></span>
            @endif
        </button>
        {{ $info }}
    </div>

    <div id="repli-{{ $cle }}" class="repli" @unless ($ferme) data-ouvert @endunless x-bind:data-ouvert="estOuvert('{{ $cle }}') ? '' : null" x-bind:inert="!estOuvert('{{ $cle }}')">
        <div>{{ $slot }}</div>
    </div>
</section>
