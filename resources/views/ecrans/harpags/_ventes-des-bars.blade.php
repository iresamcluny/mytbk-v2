{{-- Onglet « Ventes » du suivi des bars : un bar en détail (ses stats), ou tous les bars, repliables. --}}
<div>
    <flux:button icon="arrow-down-tray" wire:click="exporter('ventes')" data-test="exporter-ventes">{{ $bar ? 'Ventes de '.$bar->nom : 'Ventes de tous les bars' }} (CSV)</flux:button>
</div>
@if ($bar)
    @include('ecrans.stats._resultat')
@elseif ($ventesParBar->isEmpty())
    <flux:text data-test="aucune-vente">Aucune vente sur cette période.</flux:text>
@else
    <div class="flex flex-col gap-4" x-data="repliables" data-test="ventes-par-bar">
        @foreach ($ventesParBar as $id => $lignes)
            <x-repli :cle="'ventes-'.$id" :titre="$lignes->first()['bar']->nom.' : '.$m($lignes->sum('centimes'))" :compte="$lignes->count()" :ferme="! $loop->first" wire:key="ventes-{{ $id }}">
                <flux:card class="mt-2 p-0!">
                    <flux:table class="max-sm:[&_[data-flux-cell]]:px-1 max-sm:[&_[data-flux-column]]:px-1">
                        <flux:table.columns>
                            <flux:table.column class="pl-3! sm:pl-5!">Conso</flux:table.column>
                            <flux:table.column align="end">Quantité</flux:table.column>
                            <flux:table.column align="end">Litres</flux:table.column>
                            <flux:table.column align="end" class="pr-3! sm:pr-5!">Montant</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($lignes as $l)
                                <flux:table.row :key="'vente-'.$id.'-'.$loop->index">
                                    <flux:table.cell class="pl-3! sm:pl-5! font-medium max-sm:whitespace-normal">{{ $l['libelle'] }}</flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums">{{ $l['quantite'] }}</flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums">{{ $litres($l['centilitres']) }}</flux:table.cell>
                                    <flux:table.cell align="end" class="pr-3! sm:pr-5! tabular-nums">{{ $m($l['centimes']) }}</flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </flux:card>
            </x-repli>
        @endforeach
    </div>
@endif
