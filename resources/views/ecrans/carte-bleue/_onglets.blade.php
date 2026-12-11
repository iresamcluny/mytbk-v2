@if (app(\App\Domaines\CarteBleue\CarteBleue::class)->peutGerer(auth()->user()))
    <div class="flex flex-wrap gap-2 text-sm" data-test="onglets-carte-bleue">
        <flux:button size="sm" :variant="request()->routeIs('service.carte-bleue') ? 'filled' : 'ghost'" :href="route('service.carte-bleue')" wire:navigate>Dépenses</flux:button>
        <flux:button size="sm" :variant="request()->routeIs('service.carte-bleue.releve') ? 'filled' : 'ghost'" :href="route('service.carte-bleue.releve')" wire:navigate>Relevé bancaire</flux:button>
        <flux:button size="sm" :variant="request()->routeIs('service.carte-bleue.budgets') ? 'filled' : 'ghost'" :href="route('service.carte-bleue.budgets')" wire:navigate>Budgets</flux:button>
    </div>
@endif
