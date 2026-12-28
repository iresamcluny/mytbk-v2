<div class="flex flex-col gap-8">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">
            Suivi du {{ $bar->nom }}
            <x-info tuto="suivre-le-micromarche">En libre-service, l’écart entre le stock théorique et le stock compté, c’est ce qui n’a pas été scanné : oublis ou vols. Compte régulièrement (Inventaire) : si le taux monte, renforce le rappel affiché sur place et les inventaires.</x-info>
        </flux:heading>
        @unless ($ouvert)
            <flux:text data-test="ferme">Le micromarché est fermé aux achats (réglage « Micromarché » des réglages avancés).</flux:text>
        @endunless
    </div>

    <div class="flex flex-wrap gap-2">
        <flux:button :href="route('service.stock.reception')" wire:navigate icon="truck">Réception</flux:button>
        <flux:button :href="route('service.stock.inventaire')" wire:navigate icon="clipboard-document-check" variant="primary">Faire l’inventaire</flux:button>
        <flux:button :href="route('service.stock')" wire:navigate icon="archive-box">
            Stock @if ($aRacheter > 0)<span class="ml-1 text-alerte" data-test="a-racheter">({{ $aRacheter }} à racheter)</span>@endif
        </flux:button>
        @if ($peutImprimer)
            <flux:button :href="route('service.micromarche.codes')" wire:navigate icon="printer" data-test="lien-codes">Codes à imprimer</flux:button>
        @endif
    </div>

    @include('ecrans.micromarche._suivi')
</div>
