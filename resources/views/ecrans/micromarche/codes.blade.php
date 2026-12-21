<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-3 print:hidden">
        <div>
            <x-bouton-retour class="max-lg:hidden" />
            <flux:heading size="xl">
                Codes à imprimer
                <x-info tuto="imprimer-les-codes-du-micromarche">Pour les articles sans code-barres (fruits, vrac, fait maison). Imprime cette page et affiche-la sur place : le PG scanne le code comme un code-barres. Un article ajouté ou renommé apparaît ici tout de suite.</x-info>
            </flux:heading>
        </div>
        <div class="flex items-center gap-3">
            <flux:checkbox wire:model.live="tout" label="Tous les articles" data-test="tout" />
            <flux:button x-on:click="window.print()" icon="printer" variant="primary" data-test="imprimer">Imprimer</flux:button>
        </div>
    </div>

    @if ($codes->isEmpty())
        <flux:text class="print:hidden" data-test="vide">Tous les articles ont un code-barres : rien à imprimer. Coche « Tous les articles » pour une affiche complète.</flux:text>
    @else
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-3 print:grid-cols-3" data-test="codes">
            @foreach ($codes as $c)
                <div class="flex break-inside-avoid flex-col gap-2 rounded-lg border border-ligne bg-papier p-3 text-encre" wire:key="code-{{ $c['produit']->id }}" data-test="code">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-2">
                        <span class="min-w-0 break-words text-lg font-semibold">{{ $c['produit']->nom }}</span>
                        <span class="shrink-0 tabular-nums">{{ $c['produit']->prixAffiche() }}</span>
                    </div>
                    {!! $c['svg'] !!}
                    <div class="text-center font-mono text-sm tracking-wider">{{ $c['code'] }}</div>
                </div>
            @endforeach
        </div>
    @endif
</div>
