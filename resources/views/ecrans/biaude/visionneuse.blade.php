{{-- La biaude qu'un PG montre (Livewire\Biaude\Visionneuse). --}}
<div class="flex min-h-full flex-col lg:h-full">
    @if ($installe)
        @include('ecrans.biaude._vue', ['nom' => trim($options['buque'].' '.$options['fams'].' '.$options['proms']) ?: 'Biaude partagée'])
    @else
        <p class="p-6" data-test="biaude-absente">La biaude n’est pas encore installée sur ce serveur.</p>
    @endif
</div>
