{{-- Confirmation d'un réglage sensible, affichée là où l'on a cliqué (et amenée à l'écran). --}}
<div x-data x-init="$nextTick(() => $el.scrollIntoView({ block: 'nearest', behavior: 'smooth' }))">
    <flux:callout icon="exclamation-triangle" variant="warning" data-test="confirmation-reglage">
        <flux:callout.heading>Confirmer ce changement sensible ?</flux:callout.heading>
        <flux:callout.text>
            <span class="break-all font-mono">{{ $enAttente['cle'] }}</span> :
            {{ \App\Livewire\Reglages\ListeReglages::afficher($enAttente['cle'], \App\Domaines\Reglages\Reglages::valeur($enAttente['cle'])) }}
            devient {{ \App\Livewire\Reglages\ListeReglages::afficher($enAttente['cle'], $enAttente['valeur']) }}.
        </flux:callout.text>
        <x-slot name="actions">
            <flux:button size="sm" variant="primary" wire:click="confirmerChangement" data-test="confirmer-reglage">Confirmer</flux:button>
            <flux:button size="sm" wire:click="abandonnerChangement">Annuler</flux:button>
        </x-slot>
    </flux:callout>
</div>
