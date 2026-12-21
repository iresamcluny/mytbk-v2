@php
    // Une liste « plus utilisés » (10 premiers) et « moins utilisés » (10 derniers, hors doublons).
    $listes = [
        ['titre' => 'Pages', 'aide' => 'Pages ouvertes (nom de la route). Une page jamais ouverte apparaît avec 0.', 'test' => 'pages', 'donnees' => $pages],
        ['titre' => 'Clics', 'aide' => 'Liens du menu (menu:…) et raccourcis de l’accueil (raccourci:…).', 'test' => 'clics', 'donnees' => $clics],
        ['titre' => 'Choix dans Mon accueil', 'aide' => 'Raccourcis ajoutés et blocs cachés.', 'test' => 'choix', 'donnees' => $choix],
    ];
@endphp
<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <x-bouton-retour class="max-lg:hidden" />
            <flux:heading size="xl">Usage du site <x-info tuto="lire-l-usage-du-site" /></flux:heading>
            <flux:text class="mt-1">Anonyme : on compte, on ne sait jamais qui. Pour savoir quoi mettre en avant ou en retrait.</flux:text>
        </div>
        <flux:select wire:model.live="jours" label="Période" class="max-w-48" data-test="periode">
            <flux:select.option value="7">7 derniers jours</flux:select.option>
            <flux:select.option value="30">30 derniers jours</flux:select.option>
            <flux:select.option value="90">90 derniers jours</flux:select.option>
            <flux:select.option value="365">12 derniers mois</flux:select.option>
        </flux:select>
    </div>

    <flux:card class="flex flex-col gap-3">
        <flux:heading>Pages ouvertes par semaine</flux:heading>
        @if ($semaines === [])
            <flux:text>Rien de compté sur cette période.</flux:text>
        @else
            @php($maxSemaine = max($semaines))
            <ul class="flex flex-col gap-1" data-test="semaines">
                @foreach ($semaines as $lundi => $total)
                    <li class="flex items-center gap-3 text-sm">
                        <span class="w-28 shrink-0 text-texte-doux">Semaine du {{ \Illuminate\Support\Carbon::parse($lundi)->format('d/m') }}</span>
                        <span class="barre-degrade h-2 rounded" style="width: {{ max(2, round(100 * $total / $maxSemaine)) }}%" aria-hidden="true"></span>
                        <span class="tabular-nums">{{ $total }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </flux:card>

    @foreach ($listes as $liste)
        <div class="grid gap-4 lg:grid-cols-2" data-test="usage-{{ $liste['test'] }}">
            @foreach ([['Les plus utilisés', array_slice($liste['donnees'], 0, 10, true)], ['Les moins utilisés', array_slice(array_reverse($liste['donnees'], true), 0, 10, true)]] as [$sousTitre, $lignes])
                <flux:card class="flex flex-col gap-2">
                    <div>
                        <flux:heading>{{ $liste['titre'] }} : {{ mb_strtolower($sousTitre) }}</flux:heading>
                        <flux:text size="sm">{{ $liste['aide'] }}</flux:text>
                    </div>
                    @forelse ($lignes as $cle => $total)
                        <div class="flex items-center justify-between gap-3 text-sm">
                            <code class="min-w-0 truncate">{{ $cle }}</code>
                            <span class="tabular-nums">{{ $total }}</span>
                        </div>
                    @empty
                        <flux:text>Rien de compté sur cette période.</flux:text>
                    @endforelse
                </flux:card>
            @endforeach
        </div>
    @endforeach
</div>
