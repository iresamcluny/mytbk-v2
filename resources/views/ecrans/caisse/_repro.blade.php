{{--
    Repro rapide en caisse : format, couleur, recto/verso, puis quantité.
    La grille vient du zident (service/repro) ; chaque ligne est une vraie conso,
    donc l'ajout au panier suit le chemin normal (Buqueur). État : caisse.js (repro*).
--}}
@php
    $choix = [
        ['format', \App\Domaines\Repro\Repro::FORMATS],
        ['couleur', \App\Domaines\Repro\Repro::COULEURS],
        ['faces', \App\Domaines\Repro\Repro::FACES],
    ];
@endphp
<div class="flex-1 px-4 pt-2 pb-28 lg:min-h-48 lg:overflow-y-auto lg:px-5 lg:pb-5" x-show="groupe === 'repro' && filtre === ''" x-cloak data-test="repro">
    <div class="flex max-w-xl flex-col gap-4">
        @foreach ($choix as [$champ, $valeurs])
            <div class="flex gap-2" role="radiogroup">
                @foreach ($valeurs as $cle => $libelle)
                    <button type="button" role="radio" x-on:click="reproChoix.{{ $champ }} = '{{ $cle }}'" :aria-checked="reproChoix.{{ $champ }} === '{{ $cle }}'" :class="reproChoix.{{ $champ }} === '{{ $cle }}' ? 'bg-texte text-fond border-texte' : 'text-texte hover:bg-surface-2'" class="h-12 flex-1 rounded-lg border border-ligne px-3 text-[0.9375rem] font-semibold transition active:scale-[0.97]" data-test="repro-{{ $champ }}-{{ $cle }}">{{ $libelle }}</button>
                @endforeach
            </div>
        @endforeach

        <div class="flex items-center gap-3">
            <button type="button" x-on:click="reproQte(-1)" class="zone-tactile flex h-12 w-12 items-center justify-center rounded-lg border border-ligne text-xl font-semibold hover:bg-surface-2" aria-label="Moins une feuille">−</button>
            <input type="number" min="1" max="999" inputmode="numeric" x-model.number="reproChoix.qte" x-on:blur="reproChoix.qte = Math.min(999, Math.max(1, parseInt(reproChoix.qte, 10) || 1))" class="h-12 w-24 rounded-lg border border-ligne bg-fond text-center text-lg font-semibold tabular-nums" aria-label="Nombre de feuilles" data-test="repro-quantite">
            <button type="button" x-on:click="reproQte(1)" class="zone-tactile flex h-12 w-12 items-center justify-center rounded-lg border border-ligne text-xl font-semibold hover:bg-surface-2" aria-label="Plus une feuille">+</button>
            <div class="flex gap-1.5">
                @foreach ([10, 50, 100] as $n)
                    <button type="button" x-on:click="reproChoix.qte = {{ $n }}" class="h-12 rounded-lg border border-ligne px-3 text-sm font-medium hover:bg-surface-2">{{ $n }}</button>
                @endforeach
            </div>
        </div>

        <button type="button" x-on:click="reproAjouter()" x-bind:disabled="!reproLigne()" class="flex h-14 items-center justify-between rounded-lg bg-marque px-4 text-base font-semibold text-marque-texte transition active:scale-[0.98] disabled:opacity-40" data-test="repro-ajouter">
            <span x-text="reproLigne() ? `Ajouter ${reproChoix.qte} feuille${reproChoix.qte > 1 ? 's' : ''}` : 'Pas vendu dans ce format'"></span>
            <span class="tabular-nums" x-show="reproLigne()" x-text="montant(reproTotal())"></span>
        </button>

        <div class="flex flex-wrap gap-2" data-test="repro-options">
            @foreach (\App\Domaines\Repro\Repro::OPTIONS as $cle => $libelle)
                <template x-if="repro['option-{{ $cle }}']">
                    <button type="button" x-on:click="reproAjouter('option-{{ $cle }}')" class="h-12 rounded-lg border border-ligne px-4 text-[0.9375rem] font-medium hover:bg-surface-2 active:scale-[0.97]" data-test="repro-option-{{ $cle }}">
                        + {{ $libelle }} <span class="text-texte-doux tabular-nums" x-text="montant(repro['option-{{ $cle }}'].prix)"></span>
                    </button>
                </template>
            @endforeach
        </div>
    </div>
</div>
