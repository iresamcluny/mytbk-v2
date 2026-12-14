@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <x-bouton-retour class="max-lg:hidden" />
            <flux:heading size="xl">Stats de {{ $bar->nom }}</flux:heading>
        </div>
        @if ($resultat)
            <flux:button icon="arrow-down-tray" wire:click="exporter" data-test="exporter-stats">Exporter en CSV</flux:button>
        @endif
    </div>

    <flux:card class="flex flex-wrap items-end gap-4">
        <flux:input type="date" wire:model.live="debut" label="Du" />
        <flux:input type="date" wire:model.live="fin" label="Au (inclus)" />
        <flux:select wire:model.live="classement" label="Classer par" class="max-w-48">
            <flux:select.option value="quantite">Nombre de consos</flux:select.option>
            <flux:select.option value="litres">Litres</flux:select.option>
        </flux:select>
    </flux:card>

    @unless ($periodeValide)
        <flux:callout variant="warning" icon="exclamation-triangle" heading="Choisis une période : le premier jour doit être avant le dernier." />
    @else
        <x-squelette wire:loading.flex wire:target="debut,fin,classement" :lignes="6" />
        <div class="flex flex-col gap-6" wire:loading.remove wire:target="debut,fin,classement">
        <div class="grid gap-4 sm:grid-cols-3">
            <flux:card><flux:text size="sm">Buquages</flux:text><div class="text-2xl font-semibold tabular-nums" data-test="stat-buquages">{{ $resultat['buquages'] }}</div></flux:card>
            <flux:card><flux:text size="sm">Vendu</flux:text><div class="text-2xl font-semibold tabular-nums" data-test="stat-montant">{{ $m($resultat['centimes']) }}</div></flux:card>
            <flux:card><flux:text size="sm">Servi</flux:text><div class="text-2xl font-semibold tabular-nums" data-test="stat-litres">{{ \App\Domaines\Argent\TotalConsomme::formaterLitres($resultat['centilitres']) }}</div></flux:card>
        </div>

        <flux:card class="p-0!">
            <flux:table class="max-sm:[&_[data-flux-cell]]:px-2 max-sm:[&_[data-flux-column]]:px-2">
                <flux:table.columns>
                    <flux:table.column class="pl-3! sm:pl-5!">Conso</flux:table.column>
                    <flux:table.column align="end">Quantité</flux:table.column>
                    <flux:table.column align="end">Litres</flux:table.column>
                    <flux:table.column align="end" class="pr-3! sm:pr-5!">Montant</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($resultat['produits'] as $p)
                        <flux:table.row :key="'stat-'.$loop->index">
                            <flux:table.cell class="pl-3! sm:pl-5! font-medium">{{ $p['libelle'] }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $p['quantite'] }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $p['centilitres'] ? \App\Domaines\Argent\TotalConsomme::formaterLitres($p['centilitres']) : '—' }}</flux:table.cell>
                            <flux:table.cell align="end" class="pr-3! sm:pr-5! tabular-nums">{{ $m($p['centimes']) }}</flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="4" class="py-8 text-center text-texte-doux">Aucun buquage sur cette période.</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card>

        @if ($futs->isNotEmpty())
            <flux:card class="flex flex-col gap-3" data-test="stats-futs">
                <flux:heading size="lg">Fûts <x-info>Litres servis par fût sur la période. L’écart est ce qui restait en théorie dans les fûts déclarés vides (mousse, fond de fût, fuite…).</x-info></flux:heading>
                <div class="divide-y divide-ligne text-sm">
                    @foreach ($futs as $f)
                        <div class="flex flex-wrap items-center gap-x-6 gap-y-1 py-2" wire:key="stat-fut-{{ $f['article']->id }}">
                            <span class="min-w-40 flex-1 font-medium">{{ $f['article']->nom }}</span>
                            <span class="tabular-nums">{{ \App\Domaines\Stock\Futs::formater($f['serviCl']) }} servis</span>
                            <span class="tabular-nums text-texte-doux">{{ $f['percutes'] }} percuté{{ $f['percutes'] > 1 ? 's' : '' }}</span>
                            <span class="tabular-nums text-texte-doux">{{ $f['vides'] }} déclaré{{ $f['vides'] > 1 ? 's' : '' }} vide{{ $f['vides'] > 1 ? 's' : '' }}</span>
                            <span @class(['tabular-nums', 'text-alerte' => $f['ecartCl'] > 0])>écart {{ \App\Domaines\Stock\Futs::formater($f['ecartCl']) }}</span>
                        </div>
                    @endforeach
                </div>
            </flux:card>
        @endif

        <flux:card class="flex flex-col gap-3">
            <flux:heading size="lg">Consos par heure</flux:heading>
            {{-- Chaque colonne prend toute la hauteur : sans cela, la hauteur en
                 pourcentage de la barre ne se calculait pas et elle restait vide.
                 Sur téléphone, une heure sur trois est écrite, pour que les chiffres
                 ne se chevauchent pas. --}}
            <div class="flex h-44 gap-0.5 sm:gap-1" role="img" aria-label="Nombre de consos vendues, heure par heure">
                @foreach ($resultat['heures'] as $h => $v)
                    <div class="flex h-full min-w-0 flex-1 flex-col items-center gap-1" title="{{ $h }} h : {{ $v['quantite'] }} consos" data-test="barre-heure">
                        <div class="flex min-h-0 w-full flex-1 items-end">
                            <div class="w-full rounded-t bg-texte-doux/60" style="height: {{ round($v['quantite'] / $maxHeure * 100) }}%"></div>
                        </div>
                        <span @class(['text-xs text-texte-doux tabular-nums', 'max-sm:invisible' => $h % 3 !== 0])>{{ $h }}</span>
                    </div>
                @endforeach
            </div>
        </flux:card>
        </div>
    @endunless
</div>
