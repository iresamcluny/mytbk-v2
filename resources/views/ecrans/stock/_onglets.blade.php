{{-- Les trois pages du stock. --}}
<flux:navbar class="-mb-2 border-b border-ligne">
    <flux:navbar.item :href="route('service.stock')" :current="request()->routeIs('service.stock')" wire:navigate icon="archive-box">État</flux:navbar.item>
    <flux:navbar.item :href="route('service.stock.reception')" :current="request()->routeIs('service.stock.reception')" wire:navigate icon="truck">Réception</flux:navbar.item>
    <flux:navbar.item :href="route('service.stock.inventaire')" :current="request()->routeIs('service.stock.inventaire')" wire:navigate icon="clipboard-document-check">Inventaire</flux:navbar.item>
</flux:navbar>
