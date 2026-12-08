<x-layouts.app.sidebar>
    <flux:main>
        @if (session('message'))
            <flux:callout icon="check-circle" class="mb-6" :heading="session('message')" />
        @endif
        {{ $slot }}
    </flux:main>
</x-layouts.app.sidebar>
