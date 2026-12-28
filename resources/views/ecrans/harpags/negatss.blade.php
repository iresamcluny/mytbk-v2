@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <x-bouton-retour class="max-lg:hidden" />
            <flux:heading size="xl">Negat’ss {{ $role->entite->libelle() }} <x-info tuto="suivre-les-negatss" /></flux:heading>
            <flux:text>
                <span data-test="nombre">{{ $lignes->count() }}</span> compte(s) en négatif, pour
                <strong class="tabular-nums" data-test="total">{{ $m($total) }}</strong> au total.
            </flux:text>
        </div>
        <flux:button icon="arrow-down-tray" wire:click="exporter" data-test="exporter">Exporter en CSV</flux:button>
    </div>

    <div class="grid gap-3 sm:grid-cols-4">
        <flux:input wire:model.live.debounce.300ms="recherche" placeholder="Buque, fam’s, nom…" icon="magnifying-glass" class="sm:col-span-2" />
        <flux:select wire:model.live="promo">
            <flux:select.option value="">Toutes les prom’s</flux:select.option>
            @foreach ($filtres['promos'] as $p)
                <flux:select.option :value="$p">{{ $p }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="tbk">
            <flux:select.option value="">Tous les tabagn’s</flux:select.option>
            @foreach ($filtres['tbks'] as $t)
                <flux:select.option :value="$t">{{ $t }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>
    <flux:select wire:model.live="tri" class="sm:max-w-64">
        @foreach ($tris as $cle => $libelle)
            <flux:select.option :value="$cle">Tri : {{ $libelle }}</flux:select.option>
        @endforeach
    </flux:select>

    <flux:card class="p-0!">
        <flux:table data-cartes="carte">
            <flux:table.columns>
                <flux:table.column class="pl-5!">PG</flux:table.column>
                <flux:table.column>Prom’s</flux:table.column>
                <flux:table.column>État</flux:table.column>
                <flux:table.column align="end" class="pr-5!">Solde</flux:table.column>
            </flux:table.columns>
            <flux:table.rows data-test="negatss">
                @forelse ($lignes as $l)
                    <flux:table.row wire:key="negatss-{{ $l['pg']->id }}">
                        <flux:table.cell class="pl-5!">{{ $l['pg']->nomAffiche() }}</flux:table.cell>
                        <flux:table.cell data-label="Prom’s">{{ $l['pg']->tbk }}{{ $l['pg']->promo }}</flux:table.cell>
                        <flux:table.cell data-label="État">{{ $l['pg']->libelleEtat($role->entite) }}</flux:table.cell>
                        <flux:table.cell align="end" class="pr-5! tabular-nums text-danger" data-label="Solde">{{ $m($l['solde']) }}</flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="4" class="pl-5! text-texte-doux">Aucun negat’ss.</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>
</div>
