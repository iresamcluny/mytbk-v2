{{-- L'arbre des zones grises : au survol du bouton « Remplir le gris » (PC), et en haut de sa bulle. --}}
<ul class="biaude-zones">
    @foreach (\App\Domaines\Biaude\Zones::GROUPES as $groupe => $zones)
        <li>
            <span class="font-semibold">{{ $groupe }}</span>
            <ul>
                @foreach ($zones as $cle => $nom)
                    <li>
                        <button type="button" class="biaude-zone" x-on:click="choisirLaZone('{{ $cle }}')" x-on:mouseenter="designerLaZone('{{ $cle }}')" x-on:mouseleave="designerLaZone(null)" x-bind:aria-pressed="bulle === 'gris' && zone === '{{ $cle }}'" data-test="{{ $test }}-{{ $cle }}">
                            <span class="biaude-point" x-bind:style="pointDeLaZone('{{ $cle }}')" aria-hidden="true"></span>{{ $nom }}
                        </button>
                    </li>
                @endforeach
            </ul>
        </li>
    @endforeach
</ul>
