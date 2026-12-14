{{-- Menu du profil (PC et téléphone) : ce qui est personnel, le reste est dans le menu latéral. --}}
<flux:menu class="w-[220px]">
    <flux:menu.item :href="route('mon-pin')" icon="key" wire:navigate>Mon PIN serveur</flux:menu.item>
    <flux:menu.item :href="route('settings.compte')" icon="cog" wire:navigate>Mon compte</flux:menu.item>
    <flux:menu.separator />
    <form method="POST" action="{{ route('logout') }}" class="w-full">
        @csrf
        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">Se déconnecter</flux:menu.item>
    </form>
</flux:menu>
