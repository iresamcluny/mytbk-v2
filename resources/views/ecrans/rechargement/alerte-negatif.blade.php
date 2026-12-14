@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div>
    @if ($alerte)
        <flux:callout :variant="$alerte['bloque'] ? 'danger' : 'warning'" icon="exclamation-triangle" data-test="alerte-negatif">
            <flux:callout.heading>
                @foreach ($alerte['comptes'] as $c)
                    Ton compte {{ $c['entite']->libelle() }} est à <span class="tabular-nums">{{ $m($c['solde']) }}</span>.
                @endforeach
            </flux:callout.heading>
            <flux:callout.text>
                @if ($alerte['bloque'])
                    Il a été bloqué (ZK) à {{ $alerte['heure'] }} h parce qu’il était encore négatif. Il se débloque tout seul dès qu’il repasse à 0 €.
                @else
                    Recharge avant {{ $alerte['heure'] }} h : un compte encore négatif à cette heure est bloqué (ZK) jusqu’à ce qu’il repasse à 0 €.
                @endif
                @if (collect($alerte['comptes'])->contains(fn ($c) => $c['entite'] === \App\Domaines\Argent\Entite::Mp))
                    Le compte MP se recharge en liquide, au bar MP.
                @endif
            </flux:callout.text>
            @if ($enLigne && collect($alerte['comptes'])->contains(fn ($c) => $c['entite'] === \App\Domaines\Argent\Entite::Asso))
                <x-slot name="actions">
                    <flux:button size="sm" variant="primary" icon="credit-card" :href="route('recharger')" wire:navigate data-test="alerte-recharger">Recharger</flux:button>
                </x-slot>
            @endif
        </flux:callout>
    @endif
</div>
