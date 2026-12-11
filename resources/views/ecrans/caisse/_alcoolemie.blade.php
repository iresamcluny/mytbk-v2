{{--
    Alcoolémie estimée du client (§ 2.7). Une estimation, jamais une preuve.
    Le serveur ne voit ni le poids ni le sexe : seulement si le calcul est
    fait avec les valeurs moyennes. Rien n'est gardé.
--}}
@php
    $a = $client['alcoolemie'] ?? null;
    $g = fn (float $v) => number_format($v, 2, ',', '');
    $duree = fn (int $m) => $m >= 60 ? intdiv($m, 60).' h '.str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT) : $m.' min';
@endphp

@if ($client['zocke'] ?? null)
    <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-alerte/15 px-4 py-3 text-[0.9375rem] font-semibold text-alerte" data-test="alcool-zocke">
        <span class="flex items-center gap-2"><flux:icon.no-symbol variant="mini" /> Alcool zocké jusqu’à {{ $client['zocke'] }}</span>
        <button type="button" x-on:click="finZockage()" class="rounded-md border border-alerte/40 px-3 py-1 text-sm font-medium transition hover:bg-alerte/10" data-test="annuler-zockage">Annuler le zockage</button>
    </div>
@elseif ($a && ($a['actuel'] > 0 || $a['picSiServi'] !== null))
    <div @class([
        'rounded-lg px-4 py-3 text-sm',
        'bg-danger/15 text-danger' => $a['seuilDepasse'],
        'border border-ligne bg-surface text-texte-doux' => ! $a['seuilDepasse'],
    ]) data-test="alcoolemie">
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
            <span class="flex flex-wrap items-baseline gap-x-2">
                <span class="font-semibold {{ $a['seuilDepasse'] ? '' : 'text-texte' }}">Alcoolémie estimée {{ $g($a['actuel']) }} g/L {{ ['hausse' => '↗', 'baisse' => '↘', 'stable' => '→'][$a['tendance']] }}</span>
                @if ($a['picSiServi'] !== null)
                    <span>· après ce service : {{ $g($a['picSiServi']) }} g/L dans {{ $duree($a['minutesVersPicSiServi']) }}</span>
                @elseif ($a['minutesVersPic'] > 0)
                    <span>· pic {{ $g($a['pic']) }} g/L dans {{ $duree($a['minutesVersPic']) }}</span>
                @endif
                @if ($a['minutesAvantConduite'] > 0)
                    <span>· conduite possible dans {{ $duree($a['minutesAvantConduite']) }}</span>
                @endif
            </span>
            @unless ($a['profilComplet'])
                <span class="text-xs opacity-80" title="Ce PG n’a pas renseigné son poids et son sexe : valeurs moyennes.">valeurs moyennes</span>
            @endunless
        </div>

        @if ($a['seuilDepasse'])
            <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                <span class="font-semibold">Seuil de {{ $g($a['seuil']) }} g/L dépassé{{ $a['picSiServi'] !== null ? ' après ce service' : '' }}.</span>
                <button type="button" x-on:click="zocker()" class="rounded-md bg-danger px-3 py-1.5 text-sm font-semibold text-white transition hover:opacity-90" data-test="zocker-alcool">Zocker l’alcool jusqu’à la fin de la soirée</button>
            </div>
        @endif
    </div>
@endif
