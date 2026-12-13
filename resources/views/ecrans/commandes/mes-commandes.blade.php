{{-- Le bloc « Mes commandes » de l'accueil : vide tant que le PG n'a rien commandé récemment. --}}
<div wire:poll.{{ $enCours ? '5s' : '60s' }}>
    @if ($suivi->isNotEmpty())
        <flux:card data-test="mes-commandes">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <flux:heading>Mes commandes</flux:heading>
                <flux:link :href="route('commandes.mes')" wire:navigate class="text-sm" data-test="lien-mes-commandes">Tout voir</flux:link>
            </div>
            <div role="status" aria-live="polite" class="mt-2">
                @foreach ($suivi as $commande)
                    <x-ticket-client :commande="$commande" wire:key="suivi-{{ $commande->id }}" />
                @endforeach
            </div>
        </flux:card>
    @endif
</div>
