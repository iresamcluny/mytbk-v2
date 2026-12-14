{{-- Réglage enregistré, avec « Annuler » tout de suite, sous le réglage concerné. --}}
<flux:callout icon="check-circle" data-test="reglage-enregistre">
    <flux:callout.text class="break-words">Réglage « {{ $dernierChangement['cle'] }} » enregistré.</flux:callout.text>
    <x-slot name="actions">
        <flux:button size="sm" wire:click="annulerDernierChangement">Annuler</flux:button>
    </x-slot>
</flux:callout>
