@php
    $m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c);
    $litres = fn (int $cl) => $cl ? \App\Domaines\Argent\TotalConsomme::formaterLitres($cl) : '—';
    $cible = 'debut,fin,barId,ouvrir,voirLeBar';
@endphp
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Suivi des bars : {{ $entite->libelle() }} <x-info tuto="suivre-les-bars">Les ventes, les stocks et l’encours (la valeur du stock) de tous les bars du compte {{ $entite->libelle() }}, à exporter pour Excel. Tu regardes sans rien modifier : chaque bar garde la main sur son stock.</x-info></flux:heading>
    </div>

    <flux:navbar class="-mb-2 border-b border-ligne">
        <flux:navbar.item wire:click="ouvrir('ensemble')" :current="$ongletOuvert === 'ensemble'" icon="squares-2x2" data-test="onglet-ensemble">Ensemble</flux:navbar.item>
        <flux:navbar.item wire:click="ouvrir('ventes')" :current="$ongletOuvert === 'ventes'" icon="chart-bar" data-test="onglet-ventes">Ventes</flux:navbar.item>
        <flux:navbar.item wire:click="ouvrir('stocks')" :current="$ongletOuvert === 'stocks'" icon="archive-box" data-test="onglet-stocks">Stocks</flux:navbar.item>
        @if ($libreService)
            <flux:navbar.item wire:click="ouvrir('micromarche')" :current="$ongletOuvert === 'micromarche'" icon="shopping-cart" data-test="onglet-micromarche">Micromarché</flux:navbar.item>
        @endif
    </flux:navbar>

    @if ($ongletOuvert !== 'micromarche')
        <flux:card class="flex flex-wrap items-end gap-4">
            @if ($ongletOuvert !== 'stocks')
                <flux:input type="date" wire:model.live="debut" label="Du" />
                <flux:input type="date" wire:model.live="fin" label="Au (inclus)" />
            @endif
            @if ($ongletOuvert !== 'ensemble')
                <flux:select wire:model.live="barId" label="Bar" class="sm:max-w-64" data-test="choix-bar">
                    <flux:select.option value="">Tous les bars</flux:select.option>
                    @foreach ($bars as $b)
                        @if ($b->actif || $ongletOuvert === 'ventes')
                            <flux:select.option :value="$b->id">{{ $b->nom }}{{ $b->actif ? '' : ' (supprimé)' }}</flux:select.option>
                        @endif
                    @endforeach
                </flux:select>
            @endif
        </flux:card>
    @endif

    @if (! $periodeValide && in_array($ongletOuvert, ['ensemble', 'ventes'], true))
        <flux:callout variant="warning" icon="exclamation-triangle" heading="Choisis une période : le premier jour doit être avant le dernier." data-test="periode-invalide" />
    @endif

    <x-squelette wire:loading.flex wire:target="{{ $cible }}" :lignes="6" />
    <div class="flex flex-col gap-6" wire:loading.remove wire:target="{{ $cible }}" wire:key="onglet-{{ $ongletOuvert }}">
        @if ($ongletOuvert === 'ensemble')
            <section class="bloc" data-test="situation">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <flux:heading>Aujourd’hui <x-info>L’encours est le montant du stock de tous les bars, au prix d’achat moyen. L’e-boutique n’est pas comptée : ses prix d’achat ne sont pas connus. À côté : l’argent que les PG ont sur leur compte, ce que les negat’ss doivent, les listes des bars qui t’attendent et les ventes hors ligne que le bar doit encore régler.</x-info></flux:heading>
                    <flux:button size="sm" icon="arrow-down-tray" wire:click="exporter('situation')" data-test="exporter-situation">Aujourd’hui (CSV)</flux:button>
                </div>
                <div class="grid grid-cols-2 gap-4 xl:grid-cols-5">
                    @foreach ($situation as $cle => $e)
                        <div @class(['max-xl:col-span-2' => $cle === 'stock']) data-test="situation-{{ $cle }}">
                            <div class="text-sm text-texte-doux">{{ $e['libelle'] }}</div>
                            <div class="text-2xl font-semibold tabular-nums">{{ $m($e['centimes']) }}</div>
                            <div class="text-sm text-texte-doux tabular-nums">{{ $e['nombre'] }} {{ match ($cle) { 'stock' => $e['nombre'] > 1 ? 'articles' : 'article', 'avoirs', 'negatss' => 'PG', default => 'en attente' } }}</div>
                        </div>
                    @endforeach
                </div>
            </section>

            @if ($periodeValide)
                <section class="flex flex-col gap-3" data-test="par-bar">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <flux:heading>Bar par bar <x-info>Les ventes sont celles de la période. L’encours est la valeur du stock d’aujourd’hui, au prix d’achat moyen. Touche un bar pour voir le détail de ses ventes.</x-info></flux:heading>
                        <flux:button size="sm" icon="arrow-down-tray" wire:click="exporter('bars')" data-test="exporter-bars">Bar par bar (CSV)</flux:button>
                    </div>
                    <flux:card class="p-0!">
                        <flux:table data-cartes="carte">
                            <flux:table.columns>
                                <flux:table.column class="pl-5!">Bar</flux:table.column>
                                <flux:table.column align="end">Buquages</flux:table.column>
                                <flux:table.column align="end">Vendu</flux:table.column>
                                <flux:table.column align="end">Servi</flux:table.column>
                                <flux:table.column align="end">Encours (stock)</flux:table.column>
                                <flux:table.column align="end" class="pr-5!">À suivre</flux:table.column>
                            </flux:table.columns>
                            <flux:table.rows>
                                @forelse ($parBar as $l)
                                    <flux:table.row :key="'bar-'.$l['bar']->id">
                                        <flux:table.cell class="pl-5!">
                                            <button type="button" class="zone-tactile text-left font-medium underline decoration-ligne underline-offset-4" wire:click="voirLeBar({{ $l['bar']->id }})" data-test="voir-bar-{{ $l['bar']->id }}">{{ $l['bar']->nom }}</button>
                                            @unless ($l['bar']->actif)
                                                <span class="text-texte-doux">(supprimé)</span>
                                            @endunless
                                        </flux:table.cell>
                                        <flux:table.cell align="end" class="tabular-nums" data-label="Buquages">{{ $l['buquages'] }}</flux:table.cell>
                                        <flux:table.cell align="end" class="font-medium tabular-nums" data-label="Vendu">{{ $m($l['centimes']) }}</flux:table.cell>
                                        <flux:table.cell align="end" class="tabular-nums" data-label="Servi">{{ $litres($l['centilitres']) }}</flux:table.cell>
                                        <flux:table.cell align="end" class="tabular-nums" data-label="Encours (stock)">{{ $m($l['stockCentimes']) }}</flux:table.cell>
                                        <flux:table.cell align="end" class="pr-5!" data-label="À suivre">
                                            @php($aSuivre = array_filter([
                                                $l['aRacheter'] ? $l['aRacheter'].' à racheter' : null,
                                                $l['listes'] ? $l['listes'].' liste'.($l['listes'] > 1 ? 's' : '').' à valider' : null,
                                                $l['horsLigne'] ? $l['horsLigne'].' vente'.($l['horsLigne'] > 1 ? 's' : '').' hors ligne' : null,
                                            ]))
                                            <span @class(['whitespace-normal', 'text-alerte' => $aSuivre !== []])>{{ $aSuivre ? implode(', ', $aSuivre) : '—' }}</span>
                                        </flux:table.cell>
                                    </flux:table.row>
                                @empty
                                    <flux:table.row>
                                        <flux:table.cell colspan="6" class="py-8 text-center text-texte-doux">Aucun bar sur ce compte.</flux:table.cell>
                                    </flux:table.row>
                                @endforelse
                                @if ($parBar->isNotEmpty())
                                    <flux:table.row key="total">
                                        <flux:table.cell class="pl-5! font-semibold">Total</flux:table.cell>
                                        <flux:table.cell align="end" class="font-semibold tabular-nums" data-label="Buquages">{{ $parBar->sum('buquages') }}</flux:table.cell>
                                        <flux:table.cell align="end" class="font-semibold tabular-nums" data-label="Vendu" data-test="total-vendu">{{ $m($parBar->sum('centimes')) }}</flux:table.cell>
                                        <flux:table.cell align="end" class="font-semibold tabular-nums" data-label="Servi">{{ $litres($parBar->sum('centilitres')) }}</flux:table.cell>
                                        <flux:table.cell align="end" class="font-semibold tabular-nums" data-label="Encours (stock)" data-test="total-stock">{{ $m($parBar->sum('stockCentimes')) }}</flux:table.cell>
                                        <flux:table.cell class="pr-5! max-sm:hidden"></flux:table.cell>
                                    </flux:table.row>
                                @endif
                            </flux:table.rows>
                        </flux:table>
                    </flux:card>
                    <flux:text size="sm">Les buquages faits par les harpag’s pour un service et les rechargements sont dans « Exports compta ».</flux:text>
                </section>
            @endif
        @elseif ($ongletOuvert === 'ventes' && $periodeValide)
            @include('ecrans.harpags._ventes-des-bars')
        @elseif ($ongletOuvert === 'stocks')
            <div class="flex flex-wrap items-center justify-between gap-3">
                <flux:text>Encours (valeur du stock) : <strong class="tabular-nums" data-test="valeur-stock">{{ $m($stocks->flatten(1)->sum('valeur')) }}</strong> (au prix d’achat moyen).</flux:text>
                <flux:button icon="arrow-down-tray" wire:click="exporter('stocks')" data-test="exporter-stocks">{{ $bar ? 'Stock de '.$bar->nom : 'Tous les stocks' }} (CSV)</flux:button>
            </div>
            @if ($stocks->isEmpty())
                <flux:text data-test="aucun-stock">{{ $bar ? $bar->nom.' ne suit pas de stock.' : 'Aucun bar ne suit son stock.' }}</flux:text>
            @endif
            <div class="flex flex-col gap-4" x-data="repliables" data-test="stocks-par-bar">
                @foreach ($stocks as $id => $lignes)
                    <x-repli :cle="'stock-'.$id" :titre="$lignes->first()['bar']->nom.' : '.$m($lignes->sum('valeur'))" :compte="$lignes->count()" :ferme="! $loop->first" wire:key="stock-{{ $id }}">
                        <flux:card class="mt-2 p-0!">
                            <flux:table data-cartes="carte">
                                <flux:table.columns>
                                    <flux:table.column class="pl-5!">Article</flux:table.column>
                                    <flux:table.column align="end">Stock</flux:table.column>
                                    <flux:table.column align="end">Seuil</flux:table.column>
                                    <flux:table.column align="end">Prix d’achat moyen</flux:table.column>
                                    <flux:table.column align="end" class="pr-5!">Valeur</flux:table.column>
                                </flux:table.columns>
                                <flux:table.rows>
                                    @foreach ($lignes as $l)
                                        <flux:table.row :key="$l['cle']">
                                            <flux:table.cell class="pl-5!">
                                                <span class="font-medium">{{ $l['nom'] }}</span>
                                                @if ($l['alerte'])
                                                    <flux:badge size="sm" color="amber" class="ml-1">à racheter</flux:badge>
                                                @endif
                                            </flux:table.cell>
                                            <flux:table.cell align="end" class="tabular-nums" data-label="Stock">{{ $l['quantite'] }} {{ $l['unite'] }}</flux:table.cell>
                                            <flux:table.cell align="end" class="tabular-nums" data-label="Seuil">{{ $l['seuil'] ?: '—' }}</flux:table.cell>
                                            <flux:table.cell align="end" class="tabular-nums" data-label="Prix d’achat moyen">{{ $l['prixAchat'] !== null ? $m($l['prixAchat']) : '—' }}</flux:table.cell>
                                            <flux:table.cell align="end" class="pr-5! tabular-nums" data-label="Valeur">{{ $m($l['valeur']) }}</flux:table.cell>
                                        </flux:table.row>
                                    @endforeach
                                </flux:table.rows>
                            </flux:table>
                        </flux:card>
                    </x-repli>
                @endforeach
            </div>
        @elseif ($ongletOuvert === 'micromarche')
            @include('ecrans.micromarche._suivi')
        @endif
    </div>
</div>
