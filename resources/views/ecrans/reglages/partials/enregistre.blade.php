{{-- Réglage enregistré, avec « Annuler » tout de suite, sous le réglage concerné. --}}
<flux:callout icon="check-circle" data-test="reglage-enregistre">
    <flux:callout.text>Réglage « <span class="break-all">{{ $dernierChangement['cle'] }}</span> » enregistré.</flux:callout.text>
    <x-slot name="actions">
        <flux:button size="sm" wire:click="annulerDernierChangement">Annuler</flux:button>
    </x-slot>
</flux:callout>
