{{--
    Page plein écran avec le menu latéral (caisse en mode service).
    La page est dans <flux:main> : Flux range alors le menu et la page côte
    à côte, sans que l'un recouvre l'autre.
--}}
<x-layouts.app.sidebar :plein="true">
    <flux:main class="h-full min-h-0 min-w-0 overflow-hidden p-0!">
        {{ $slot }}
    </flux:main>
</x-layouts.app.sidebar>
