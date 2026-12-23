{{-- L'arbre des galons, au survol du bouton « Galons » (PC) : les épaulettes, puis les autres places. --}}
@php($places = \App\Domaines\Biaude\Galons::PLACES)
<ul class="biaude-zones">
    @foreach (['' => ['epaule' => $places['epaule']], 'Petites bandes' => \Illuminate\Support\Arr::except($places, 'epaule')] as $groupe => $siennes)
        <li>
            @if ($groupe)
                <span class="font-semibold">{{ $groupe }}</span>
            @endif
            <ul>
                @foreach ($siennes as $cle => $nom)
                    <li>
                        <button type="button" class="biaude-zone" x-on:click="choisirLaPlace('{{ $cle }}')" x-bind:aria-pressed="bulle === 'galons' && galon.id && galon.place === '{{ $cle }}'" data-test="arbre-galon-{{ $cle }}">
                            <span class="biaude-point" x-bind:style="{ background: aUnGalon('{{ $cle }}') ? 'var(--mytbk-repere)' : '' }" aria-hidden="true"></span>{{ $nom }}
                        </button>
                    </li>
                @endforeach
            </ul>
        </li>
    @endforeach
</ul>
