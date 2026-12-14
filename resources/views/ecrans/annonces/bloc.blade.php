<div>
    @if ($annonces->isNotEmpty())
        <section class="flex flex-col gap-5" aria-label="Annonces" data-test="annonces-accueil">
            @include('ecrans.annonces._liste', ['annonces' => $annonces])
            @if ($reste > 0)
                <flux:link :href="route('annonces')" wire:navigate data-test="toutes-les-annonces">Voir toutes les annonces ({{ $reste }} de plus)</flux:link>
            @endif
        </section>
    @endif
</div>
