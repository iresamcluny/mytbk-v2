<div wire:poll.30s data-test="futs-en-perce">
    @if ($futs->isNotEmpty())
        <div class="flex flex-wrap items-center gap-x-5 gap-y-1 border-b border-ligne bg-surface px-4 py-1.5 text-xs lg:px-5">
            @foreach ($futs as $l)
                <div class="flex flex-wrap items-center gap-x-2" wire:key="fut-{{ $l['article']->id }}" data-test="fut-{{ $l['article']->id }}" data-etat="{{ $l['etat'] }}">
                    <span class="font-medium text-texte">{{ $l['article']->nom }}</span>
                    @if ($l['etat'] === 'aucun')
                        <span class="text-texte-doux">à percuter · {{ $l['enReserve'] }} en réserve</span>
                    @else
                        {{-- Un clic sur la jauge : « fût vide » (la caisse ouvre la validation). --}}
                        <button type="button" class="-my-1 flex items-center gap-2 rounded-md px-1.5 py-1 hover:bg-surface-2" title="Le fût est vide ? Cliquer pour le déclarer" x-on:click="demanderFutVide({{ $l['article']->id }}, @js($l['article']->nom), {{ $l['enReserve'] }})" data-test="fut-clic-{{ $l['article']->id }}">
                        <span class="h-1.5 w-16 overflow-hidden rounded-full bg-surface-3" aria-hidden="true">
                            <span @class([
                                'block h-full rounded-full',
                                'bg-succes' => $l['etat'] === 'ok',
                                'bg-alerte' => $l['etat'] === 'bas',
                                'bg-danger' => $l['etat'] === 'vide',
                            ]) style="width: {{ $l['pourcent'] }}%"></span>
                        </span>
                        <span @class([
                            'tabular-nums',
                            'text-texte-doux' => $l['etat'] === 'ok',
                            'font-medium text-alerte' => $l['etat'] === 'bas',
                            'font-medium text-danger' => $l['etat'] === 'vide',
                        ])>
                            @if ($l['etat'] === 'vide')
                                à changer{{ $l['enReserve'] > 0 ? ' · '.$l['enReserve'].' en réserve' : '' }}
                            @else
                                {{ \App\Domaines\Stock\Futs::formater($l['restantCl']) }}{{ $l['etat'] === 'bas' ? ' · bientôt vide' : '' }}{{ $l['enReserve'] > 0 ? ' · '.$l['enReserve'].' en réserve' : '' }}
                            @endif
                        </span>
                        </button>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
