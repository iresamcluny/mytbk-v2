@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour :repli="route('service.tableau')" class="max-lg:hidden" />
        <flux:heading size="xl">Budgets de la carte bleue</flux:heading>
        <flux:text>Une enveloppe par service ou projet. Les dépenses qu’on y rattache s’additionnent.</flux:text>
    </div>

    @include('ecrans.carte-bleue._onglets')

    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" data-test="erreur" />
    @endif

    <flux:card class="flex flex-col gap-3">
        <flux:heading size="lg">{{ $enEdition ? 'Modifier le budget' : 'Nouveau budget' }}</flux:heading>
        <form wire:submit="enregistrer" class="grid gap-3 sm:grid-cols-4">
            <flux:input wire:model="intitule" label="Nom" placeholder="Gala 2027" class="sm:col-span-2" data-test="intitule" />
            <flux:input wire:model="montant" label="Prévu (€)" placeholder="500,00" inputmode="decimal" data-test="montant-budget" />
            <div></div>
            <flux:input type="date" wire:model="debut" label="Du (facultatif)" />
            <flux:input type="date" wire:model="fin" label="Au (facultatif)" />
            <div class="flex items-end gap-2 sm:col-span-2">
                <flux:button type="submit" variant="primary" data-test="enregistrer-budget">{{ $enEdition ? 'Enregistrer' : 'Créer' }}</flux:button>
                @if ($enEdition)
                    <flux:button wire:click="annuler">Annuler</flux:button>
                @endif
            </div>
        </form>
    </flux:card>

    <div class="flex flex-col gap-3" data-test="budgets">
        @forelse ($bilan as $l)
            @php($b = $l['budget'])
            @php($part = $b->montant_centimes > 0 ? min(100, (int) round($l['consomme'] * 100 / $b->montant_centimes)) : 0)
            <flux:card data-cadre class="flex flex-col gap-2 {{ $b->actif ? '' : 'opacity-60' }}" wire:key="budget-{{ $b->id }}" data-test="budget">
                <div class="flex flex-wrap items-center gap-3">
                    <div class="min-w-48 flex-1">
                        <div class="font-medium">{{ $b->intitule }}{{ $b->actif ? '' : ' (fermé)' }}</div>
                        <div class="text-sm text-texte-doux">{{ $b->debut || $b->fin ? ($b->debut?->format('d/m/Y') ?? '…').' → '.($b->fin?->format('d/m/Y') ?? '…') : 'Sans dates' }}</div>
                    </div>
                    <flux:button size="xs" variant="ghost" wire:click="modifier({{ $b->id }})">Modifier</flux:button>
                    <flux:button size="xs" variant="ghost" wire:click="basculer({{ $b->id }})">{{ $b->actif ? 'Fermer' : 'Rouvrir' }}</flux:button>
                </div>
                <div class="h-2 overflow-hidden rounded-full bg-surface-2"><div class="h-full {{ $l['depasse'] ? 'bg-danger' : 'bg-texte-doux' }}" style="width: {{ $part }}%"></div></div>
                <div class="flex flex-wrap gap-x-6 text-sm tabular-nums">
                    <span>Prévu : {{ $m($b->montant_centimes) }}</span>
                    <span>Dépensé : {{ $m($l['consomme']) }}</span>
                    <span class="{{ $l['depasse'] ? 'text-danger' : '' }}" data-test="reste">Reste : {{ $m($l['reste']) }}</span>
                </div>
            </flux:card>
        @empty
            <flux:card><flux:text>Aucun budget pour l’instant.</flux:text></flux:card>
        @endforelse
    </div>
</div>
