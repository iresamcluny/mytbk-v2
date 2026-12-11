<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Réglages</flux:heading>
        <flux:text class="mt-1">Chaque changement est noté dans l’historique. Les montants sont en centimes.</flux:text>
    </div>

    @if ($dernierChangement)
        <flux:callout icon="check-circle" data-test="reglage-enregistre">
            <flux:callout.text>Réglage « {{ $dernierChangement['cle'] }} » enregistré.</flux:callout.text>
            <x-slot name="actions">
                <flux:button size="sm" wire:click="annulerDernierChangement">Annuler</flux:button>
            </x-slot>
        </flux:callout>
    @endif

    <div class="flex flex-col divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
        @foreach ($reglages as $cle => $reglage)
            @php($champ = \App\Livewire\Reglages\ListeReglages::champ($cle))
            <form wire:submit="enregistrer('{{ $cle }}')" class="flex flex-col gap-3 p-4 md:flex-row md:items-end md:justify-between" data-test="reglage-{{ $cle }}">
                <div class="min-w-0 md:max-w-xl">
                    <div class="flex items-center gap-2">
                        <span class="font-mono text-sm font-medium">{{ $cle }}</span>
                        @if ($reglage['sensible'] ?? false)
                            <flux:badge size="sm" color="amber">sensible</flux:badge>
                        @endif
                    </div>
                    <flux:text class="mt-1">{{ $reglage['explication'] }}</flux:text>
                    <flux:text class="mt-1 text-xs">
                        Par défaut : {{ $reglage['defaut'] ?? 'vide' }}@isset($reglage['min']) · entre {{ $reglage['min'] }} et {{ $reglage['max'] }}@endisset
                    </flux:text>
                </div>
                <div class="flex shrink-0 flex-wrap items-end gap-2 max-md:w-full">
                    <flux:input wire:model="valeurs.{{ $champ }}" :type="$reglage['type'] === 'date' ? 'date' : 'text'" :inputmode="in_array($reglage['type'], ['entier', 'centimes'], true) ? 'numeric' : null" :class="$reglage['type'] === 'texte' ? 'w-full md:w-72' : 'w-40'" aria-label="{{ $cle }}" />
                    <flux:button type="submit" variant="primary" size="sm">Enregistrer</flux:button>
                    <flux:button size="sm" variant="ghost" wire:click="remettreParDefaut('{{ $cle }}')">Défaut</flux:button>
                </div>
                @error($champ)
                    <flux:text class="text-red-600 md:basis-full dark:text-red-400">{{ $message }}</flux:text>
                @enderror
            </form>
        @endforeach
    </div>
</div>
