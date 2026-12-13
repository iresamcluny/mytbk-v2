{{-- Écran de la salle : les numéros prêts en très gros, ceux qu'on prépare en plus petit.
     Aucun nom, aucun montant. Rafraîchi toutes les 5 secondes. --}}
<div class="flex min-h-dvh flex-col gap-8 p-6 sm:p-10" wire:poll.5s data-test="ecran-public">
    <h1 class="text-3xl font-bold tracking-tight">{{ $service->nom }}</h1>

    <section aria-labelledby="titre-pretes" class="flex flex-col gap-4">
        <h2 id="titre-pretes" class="text-2xl font-semibold text-succes">Prêtes : à retirer au comptoir</h2>
        <div class="flex flex-wrap gap-4" role="status" aria-live="polite" data-test="pretes">
            @forelse ($numeros['pretes'] as $ticket)
                <span class="rounded-panneau border-2 border-succes px-6 py-3 text-6xl font-bold tabular-nums sm:text-7xl" wire:key="prete-{{ $ticket }}">{{ $ticket }}</span>
            @empty
                <span class="text-xl text-texte-doux">Aucune pour l’instant.</span>
            @endforelse
        </div>
    </section>

    <section aria-labelledby="titre-en-cours" class="flex flex-col gap-3">
        <h2 id="titre-en-cours" class="text-xl font-semibold text-texte-doux">En préparation</h2>
        <div class="flex flex-wrap gap-3" data-test="en-preparation">
            @forelse ($numeros['en_preparation'] as $ticket)
                <span class="rounded-panneau border border-ligne px-4 py-2 text-3xl tabular-nums" wire:key="prepa-{{ $ticket }}">{{ $ticket }}</span>
            @empty
                <span class="text-xl text-texte-doux">Rien en préparation.</span>
            @endforelse
        </div>
    </section>
</div>
