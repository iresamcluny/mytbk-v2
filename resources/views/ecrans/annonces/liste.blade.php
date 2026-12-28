<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <x-bouton-retour class="self-start max-lg:hidden" />
            <flux:heading size="xl">Annonces</flux:heading>
        </div>
        @if ($peutGerer)
            <flux:button :href="route('annonces.gestion')" icon="pencil-square" wire:navigate data-test="gerer-les-annonces">Gérer les annonces</flux:button>
        @endif
    </div>

    @forelse ($annonces as $annonce)
        @include('ecrans.annonces._liste', ['annonces' => [$annonce]])
    @empty
        <flux:text data-test="aucune-annonce">Aucune annonce pour l’instant. Quand il y en aura une, elle sera ici et sur l’accueil.</flux:text>
    @endforelse
</div>
