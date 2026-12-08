{{--
    Champ de scan : une douchette USB tape le code puis Entrée ; la caméra
    (si le navigateur sait lire les codes-barres) appelle la même méthode.
    $action : la méthode Livewire qui reçoit le code.
--}}
@props(['action', 'label' => 'Code-barres'])

<div x-data="scanCamera('{{ $action }}')" class="flex flex-col gap-2">
    <form x-on:submit.prevent="if ($refs.code.value.trim() !== '') { $wire.{{ $action }}($refs.code.value); $refs.code.value = ''; }" class="flex items-end gap-2">
        <div class="min-w-0 flex-1"><flux:input x-ref="code" :label="$label" placeholder="Scanne avec la douchette, ou tape le code puis Entrée" autofocus autocomplete="off" inputmode="numeric" data-test="champ-scan" /></div>
        <flux:button type="submit">OK</flux:button>
        <flux:button x-show="disponible && ! actif" x-cloak x-on:click="demarrer()" icon="camera">Caméra</flux:button>
        <flux:button x-show="actif" x-cloak x-on:click="arreter()" icon="x-mark">Arrêter</flux:button>
    </form>
    <video x-ref="video" x-show="actif" x-cloak playsinline muted class="max-h-64 w-full rounded-lg bg-black object-cover"></video>
</div>
