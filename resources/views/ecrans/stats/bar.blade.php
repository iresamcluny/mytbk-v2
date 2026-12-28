<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <x-bouton-retour class="max-lg:hidden" />
            <flux:heading size="xl">Stats de {{ $bar->nom }} <x-info tuto="lire-les-stats" /></flux:heading>
        </div>
        @if ($resultat)
            <flux:button icon="arrow-down-tray" wire:click="exporter" data-test="exporter-stats">Exporter en CSV</flux:button>
        @endif
    </div>

    <flux:card class="flex flex-wrap items-end gap-4">
        <flux:input type="date" wire:model.live="debut" label="Du" />
        <flux:input type="date" wire:model.live="fin" label="Au (inclus)" />
        <flux:select wire:model.live="classement" label="Classer par" class="max-w-48">
            <flux:select.option value="quantite">Nombre de consos</flux:select.option>
            <flux:select.option value="litres">Litres</flux:select.option>
        </flux:select>
    </flux:card>

    @unless ($periodeValide)
        <flux:callout variant="warning" icon="exclamation-triangle" heading="Choisis une période : le premier jour doit être avant le dernier." />
    @else
        <x-squelette wire:loading.flex wire:target="debut,fin,classement" :lignes="6" />
        <div class="flex flex-col gap-6" wire:loading.remove wire:target="debut,fin,classement">
            @include('ecrans.stats._resultat')
        </div>
    @endunless
</div>
