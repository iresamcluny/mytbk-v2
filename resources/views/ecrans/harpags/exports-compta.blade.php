@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Exports compta : {{ $role->entite->libelle() }} <x-info tuto="exporter-la-compta">Les ventes des bars et tout ce que les harpag’s ont buqué (buquages pour un service, listes, imports) sur le compte {{ $role->entite->libelle() }}, avec leurs annulations, prêt pour Excel. Tu peux n’en garder qu’une partie avec « Quoi ». Les rechargements (liquide, chèque, virement, CB, HelloAsso) s’exportent à part, avec un bilan par moyen, et les buquages libres des trésoriers aussi, avec un bilan débits / crédits.</x-info></flux:heading>
    </div>

    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" data-test="erreur" />
    @endif

    <flux:card class="flex flex-col gap-4">
        <div class="grid gap-3 sm:grid-cols-4">
            <flux:input type="date" wire:model.live="debut" label="Du" />
            <flux:input type="date" wire:model.live="fin" label="Au" />
            <flux:select wire:model.live="source" label="Quoi" data-test="source">
                <flux:select.option value="tout">Bars + harpag’s</flux:select.option>
                <flux:select.option value="caisse">Ventes des bars</flux:select.option>
                <flux:select.option value="harpags">Buquages harpag’s</flux:select.option>
                <flux:select.option value="rechargements">Rechargements</flux:select.option>
                <flux:select.option value="libres">Buquages libres</flux:select.option>
            </flux:select>
            <flux:select wire:model.live="serviceId" label="Service" :disabled="in_array($source, ['rechargements', 'libres'], true)">
                <flux:select.option value="">Tous les services</flux:select.option>
                @foreach ($services as $s)
                    <flux:select.option :value="$s->id">{{ $s->nom }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button icon="arrow-down-tray" wire:click="exporterBilan" data-test="exporter-bilan">{{ match ($source) { 'rechargements' => 'Bilan par moyen (CSV)', 'libres' => 'Bilan débits / crédits (CSV)', default => 'Bilan par service (CSV)' } }}</flux:button>
            <flux:button icon="arrow-down-tray" wire:click="exporterMouvements" data-test="exporter-mouvements">Détail des mouvements (CSV)</flux:button>
        </div>
    </flux:card>

    @if ($source === 'libres')
    <flux:card class="p-0!" data-test="bilan-libres">
        <flux:table>
            <flux:table.columns>
                <flux:table.column class="pl-5!">Sens</flux:table.column>
                <flux:table.column align="end">Buquages</flux:table.column>
                <flux:table.column align="end">Montant</flux:table.column>
                <flux:table.column align="end">Annulé</flux:table.column>
                <flux:table.column align="end" class="pr-5!">Net</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($bilanLibres as $l)
                    <flux:table.row wire:key="libre-{{ $loop->index }}">
                        <flux:table.cell class="pl-5!">{{ $l['sens'] }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $l['nombre'] }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $m($l['montant']) }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $m($l['annule']) }}</flux:table.cell>
                        <flux:table.cell align="end" class="pr-5! font-medium tabular-nums">{{ $m($l['net']) }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </flux:card>
    @elseif ($source === 'rechargements')
    <flux:card class="p-0!" data-test="bilan-rechargements">
        <flux:table>
            <flux:table.columns>
                <flux:table.column class="pl-5!">Moyen</flux:table.column>
                <flux:table.column align="end">Rechargements</flux:table.column>
                <flux:table.column align="end">Reçu</flux:table.column>
                <flux:table.column align="end">Annulé</flux:table.column>
                <flux:table.column align="end" class="pr-5!">Net</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($bilanRechargements as $l)
                    <flux:table.row wire:key="recharge-{{ $loop->index }}">
                        <flux:table.cell class="pl-5!">{{ $l['moyen'] }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $l['nombre'] }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $m($l['recu']) }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $m($l['annule']) }}</flux:table.cell>
                        <flux:table.cell align="end" class="pr-5! font-medium tabular-nums">{{ $m($l['net']) }}</flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5" class="pl-5! text-texte-doux">Aucun rechargement sur cette période.</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>
    @else
    <flux:card class="p-0!" data-test="bilan">
        <flux:table>
            <flux:table.columns>
                <flux:table.column class="pl-5!">Service</flux:table.column>
                <flux:table.column align="end">Buquages</flux:table.column>
                <flux:table.column align="end">Buqué</flux:table.column>
                <flux:table.column align="end">Annulé</flux:table.column>
                <flux:table.column align="end" class="pr-5!">Net</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($bilan as $l)
                    <flux:table.row wire:key="bilan-{{ $loop->index }}">
                        <flux:table.cell class="pl-5!">{{ $l['service'] }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $l['nombre'] }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $m($l['buque']) }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $m($l['annule']) }}</flux:table.cell>
                        <flux:table.cell align="end" class="pr-5! font-medium tabular-nums">{{ $m($l['net']) }}</flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5" class="pl-5! text-texte-doux">Rien sur cette période.</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>
    @endif
</div>
