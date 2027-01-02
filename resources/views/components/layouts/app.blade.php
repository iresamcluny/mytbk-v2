<x-layouts.app.sidebar>
    <flux:main>
        {{-- Thème « Noël » : le traîneau file sur le bord haut de la feuille (pur décor, caché hors du thème). --}}
        <x-decor-noel.attelage lieu="toit" />
        @if (session('message'))
            <flux:callout icon="check-circle" class="mb-6" :heading="\App\Domaines\Annuaire\Fams156::phrase(session('message'))" />
        @endif
        @if (session('erreur'))
            <flux:callout variant="danger" icon="x-circle" class="mb-6" :heading="\App\Domaines\Annuaire\Fams156::phrase(session('erreur'))" />
        @endif
        {{ $slot }}
        {{-- Thème « Noël » : paysage enneigé au pied de la page (pur décor, caché hors du thème). --}}
        <x-decor-noel.paysage />
    </flux:main>
</x-layouts.app.sidebar>
