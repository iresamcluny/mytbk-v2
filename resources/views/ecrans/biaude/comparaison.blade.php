{{-- Deux biaudes côte à côte, l'une sous l'autre sur téléphone (Livewire\Biaude\Comparaison). --}}
<div class="flex min-h-full flex-col lg:h-full">
    @if ($installe)
        <div class="biaude-comparaison" data-test="comparaison">
            @foreach ($biaudes as $i => $options)
                @include('ecrans.biaude._vue', ['nom' => trim($options['buque'].' '.$options['fams'].' '.$options['proms']) ?: 'Biaude '.($i + 1), 'retour' => $i === 0])
            @endforeach
        </div>
    @else
        <p class="p-6" data-test="biaude-absente">La biaude n’est pas encore installée sur ce serveur.</p>
    @endif
</div>
