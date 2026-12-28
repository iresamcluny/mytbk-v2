@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Buquages pour {{ $service->nom }}</flux:heading>
        <flux:text>Ce que les harpag’s ont débité au nom de ton service. Un montant qui ne va pas : conteste, le trésorier répond.</flux:text>
    </div>

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle" :heading="session('message')" data-test="message" />
    @endif
    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" data-test="erreur" />
    @endif

    <flux:card class="divide-y divide-ligne" data-test="buquages">
        @forelse ($buquages as $b)
            <div class="flex flex-col gap-2 py-3 text-sm" wire:key="buquage-{{ $b->id }}" data-test="buquage">
                <div class="flex items-start gap-3">
                    <span class="min-w-0 flex-1">{{ \App\Domaines\Amphis\Horloge::afficher($b->effectue_le, 'd/m H:i') }}, {{ $b->pg->nomAffiche() }}, {{ $b->motif }}{{ $b->operateur ? ', par '.$b->operateur->nomAffiche() : '' }}</span>
                    <span class="shrink-0 tabular-nums">{{ $m(-$b->montant_centimes) }}</span>
                </div>
                @if ($b->deja_conteste)
                    <div class="text-texte-doux">Déjà contesté.</div>
                @else
                    <div class="flex flex-wrap items-end gap-2">
                        <div class="min-w-48 flex-1"><flux:input size="sm" wire:model="motifs.{{ $b->id }}" placeholder="Pourquoi contester ?" aria-label="Pourquoi contester ?" maxlength="300" /></div>
                        <flux:button size="sm" wire:click="contester({{ $b->id }})" data-test="contester">Contester</flux:button>
                    </div>
                @endif
            </div>
        @empty
            <div class="py-4 text-sm text-texte-doux">Aucun buquage récent pour ce service.</div>
        @endforelse
    </flux:card>
</div>
