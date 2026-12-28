<div class="flex flex-col gap-6" data-test="historique-commandes">
    <div>
        <x-bouton-retour class="self-start max-lg:hidden" />
        <flux:heading size="xl">Mes commandes <x-info tuto="suivre-ma-commande" /></flux:heading>
    </div>

    <flux:card>
        @forelse ($commandes as $commande)
            <x-ticket-client :commande="$commande" wire:key="commande-{{ $commande->id }}" />
        @empty
            <flux:text>Tu n’as encore rien commandé. Au service burger, c’est le comptoir qui prend ta commande : donne ta buque, et ton ticket s’affiche ici.</flux:text>
        @endforelse
    </flux:card>
</div>
