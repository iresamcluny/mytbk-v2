<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Réglages <x-info>Chaque réglage a une valeur par défaut, des bornes, et chaque changement est gardé dans l’historique en bas de page, avec un bouton pour revenir en arrière. Les réglages « sensibles » (argent, alcoolémie) demandent une confirmation.</x-info></flux:heading>
        <flux:text class="mt-1">Les montants se tapent en centimes (5000 = 50,00 €).</flux:text>
    </div>

    @if ($enAttente)
        @php($reglageAttente = config('mytbk.reglages')[$enAttente['cle']])
        <flux:callout icon="exclamation-triangle" variant="warning" data-test="confirmation-reglage">
            <flux:callout.heading>Confirmer ce changement sensible ?</flux:callout.heading>
            <flux:callout.text>
                <span class="font-mono">{{ $enAttente['cle'] }}</span> :
                {{ \App\Livewire\Reglages\ListeReglages::afficher($enAttente['cle'], \App\Domaines\Reglages\Reglages::valeur($enAttente['cle'])) }}
                devient {{ \App\Livewire\Reglages\ListeReglages::afficher($enAttente['cle'], $enAttente['valeur']) }}.
                {{ $reglageAttente['explication'] }}
            </flux:callout.text>
            <x-slot name="actions">
                <flux:button size="sm" variant="primary" wire:click="confirmerChangement">Confirmer</flux:button>
                <flux:button size="sm" wire:click="abandonnerChangement">Annuler</flux:button>
            </x-slot>
        </flux:callout>
    @endif

    @if ($dernierChangement)
        <flux:callout icon="check-circle" data-test="reglage-enregistre">
            <flux:callout.text>Réglage « {{ $dernierChangement['cle'] }} » enregistré.</flux:callout.text>
            <x-slot name="actions">
                <flux:button size="sm" wire:click="annulerDernierChangement">Annuler</flux:button>
            </x-slot>
        </flux:callout>
    @endif

    <flux:input wire:model.live.debounce.300ms="recherche" type="search" icon="magnifying-glass" placeholder="Chercher un réglage (découvert, PIN, alcoolémie…)" aria-label="Chercher un réglage" />

    @forelse ($groupes as $titre => $reglages)
        <section class="flex flex-col gap-2" data-test="groupe-reglages">
            <flux:heading size="lg">{{ $titre }}</flux:heading>
            <div class="flex flex-col divide-y divide-ligne rounded-lg border border-ligne">
                @foreach ($reglages as $cle => $reglage)
                    @php($champ = \App\Livewire\Reglages\ListeReglages::champ($cle))
                    <form wire:submit="enregistrer('{{ $cle }}')" class="flex flex-col gap-3 p-4 md:flex-row md:items-end md:justify-between" data-test="reglage-{{ $cle }}">
                        <div class="min-w-0 md:max-w-xl">
                            <div class="flex items-center gap-2">
                                <span class="break-all font-mono text-sm font-medium">{{ $cle }}</span>
                                @if ($reglage['sensible'] ?? false)
                                    <flux:badge size="sm" color="amber">sensible</flux:badge>
                                @endif
                            </div>
                            <flux:text class="mt-1">{{ $reglage['explication'] }}</flux:text>
                            <flux:text class="mt-1 text-xs">
                                Par défaut : {{ \App\Livewire\Reglages\ListeReglages::afficher($cle, $reglage['defaut'] ?? null) }}@isset($reglage['min']), entre {{ $reglage['min'] }} et {{ $reglage['max'] }}@endisset
                            </flux:text>
                        </div>
                        <div class="flex shrink-0 flex-wrap items-end gap-2 max-md:w-full">
                            <flux:input wire:model="valeurs.{{ $champ }}" :type="$reglage['type'] === 'date' ? 'date' : 'text'" :inputmode="in_array($reglage['type'], ['entier', 'centimes'], true) ? 'numeric' : null" :class="$reglage['type'] === 'texte' ? 'w-full md:w-72' : 'w-40'" aria-label="{{ $cle }}" />
                            <flux:button type="submit" variant="primary" size="sm">Enregistrer</flux:button>
                            <flux:button size="sm" variant="ghost" wire:click="remettreParDefaut('{{ $cle }}')">Défaut</flux:button>
                        </div>
                        @error($champ)
                            <flux:text class="text-danger md:basis-full">{{ $message }}</flux:text>
                        @enderror
                    </form>
                @endforeach
            </div>
        </section>
    @empty
        <flux:text data-test="aucun-reglage">Aucun réglage ne correspond à cette recherche.</flux:text>
    @endforelse

    <section class="flex flex-col gap-2" data-test="historique-reglages">
        <flux:heading size="lg">Historique <x-info>Les 30 derniers changements. « Rétablir » remet la valeur d’avant ; c’est un nouveau changement, lui-même annulable.</x-info></flux:heading>
        @forelse ($historique as $ligne)
            <div class="flex flex-col gap-2 border-b border-ligne py-2 md:flex-row md:items-center md:justify-between">
                <div class="min-w-0">
                    <span class="break-all font-mono text-sm">{{ $ligne->cle }}</span>
                    <flux:text class="text-sm">{{ $ligne->ancienne }} → {{ $ligne->nouvelle }}</flux:text>
                    <flux:text class="text-xs">{{ $ligne->auteur }}, {{ $ligne->quand }}</flux:text>
                </div>
                <flux:button size="sm" variant="ghost" wire:click="retablir({{ $ligne->id }})">Rétablir</flux:button>
            </div>
        @empty
            <flux:text>Aucun changement pour l’instant.</flux:text>
        @endforelse
    </section>
</div>
