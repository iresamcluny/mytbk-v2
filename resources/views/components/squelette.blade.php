{{-- Squelette de chargement : barres grises à la place du contenu qui se recharge.
     Caché tant que Livewire ne charge rien : on lui donne wire:loading et
     wire:target (les champs qui rechargent la liste) ; mettre le vrai contenu
     dans un bloc wire:loading.remove avec le même wire:target.
     Usage : <x-squelette wire:loading.flex wire:target="recherche,etat" :lignes="5" /> --}}
@props(['lignes' => 4])
<div {{ $attributes->class('flex flex-col gap-4 py-2') }} role="status" aria-live="polite" aria-label="Chargement" style="display: none">
    @for ($i = 0; $i < $lignes; $i++)
        <div class="squelette-ligne" style="width: {{ [100, 85, 92, 70, 96][$i % 5] }}%"></div>
    @endfor
</div>
