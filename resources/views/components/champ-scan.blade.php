{{--
    Champ de scan : une douchette USB tape le code puis Entrée ; la caméra
    (BarcodeDetector, ou ZXing sur iPhone) appelle la même méthode.
    $action : la méthode Livewire qui reçoit le code.
    $lettres : le code peut en contenir (« MMK-12 ») : clavier complet, car le
    pavé de chiffres de l'iPhone n'a ni lettres ni tiret.
--}}
@props(['action', 'label' => 'Code-barres', 'autofocus' => true, 'lettres' => false])

<div x-data="scanCamera('{{ $action }}')" class="flex flex-col gap-2">
    <form x-on:submit.prevent="if ($refs.code.value.trim() !== '') { $wire.{{ $action }}($refs.code.value); $refs.code.value = ''; }" class="flex flex-wrap items-end gap-2">
        <div class="min-w-0 flex-1 basis-full sm:basis-0"><flux:input x-ref="code" :label="$label" placeholder="Scanne ou tape le code, puis Entrée" :autofocus="$autofocus" autocomplete="off" :inputmode="$lettres ? 'text' : 'numeric'" data-test="champ-scan" /></div>
        <flux:button type="submit">Chercher</flux:button>
        <flux:button x-show="disponible && ! actif" x-cloak x-on:click="demarrer()" icon="camera">Caméra</flux:button>
        <flux:button x-show="actif" x-cloak x-on:click="arreter()" icon="x-mark">Arrêter</flux:button>
    </form>
    <p x-show="message" x-cloak x-text="message" class="text-sm text-danger" role="alert"></p>
    <video x-ref="video" x-show="actif" x-cloak playsinline muted class="max-h-64 w-full rounded-lg bg-black object-cover"></video>
</div>
