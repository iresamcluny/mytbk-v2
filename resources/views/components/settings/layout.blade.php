<div class="flex items-start max-lg:flex-col">
    <div class="w-full shrink-0 pb-4 lg:mr-10 lg:w-56">
        <flux:navlist>
            <flux:navlist.item href="{{ route('settings.compte') }}" wire:navigate>Mon compte</flux:navlist.item>
            <flux:navlist.item href="{{ route('settings.donnees') }}" wire:navigate>Mes données</flux:navlist.item>
            <flux:navlist.item href="{{ route('settings.password') }}" wire:navigate>Mot de passe</flux:navlist.item>
            <flux:navlist.item href="{{ route('settings.appearance') }}" wire:navigate>Apparence</flux:navlist.item>
            <flux:navlist.item href="{{ route('settings.accueil') }}" wire:navigate data-test="menu-mon-accueil">Mon accueil</flux:navlist.item>
        </flux:navlist>
    </div>

    <flux:separator class="lg:hidden" />

    <div class="min-w-0 flex-1 self-stretch max-lg:pt-6">
        <flux:heading>{{ $heading ?? '' }}</flux:heading>
        <flux:subheading>{{ $subheading ?? '' }}</flux:subheading>

        <div class="mt-5 w-full max-w-lg">
            {{ $slot }}
        </div>
    </div>
</div>
