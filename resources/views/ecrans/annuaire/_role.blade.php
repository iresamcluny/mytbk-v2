{{--
    Un rôle repliable (x-repli maison : en-tête aligné sur la colonne « matricule »).
    $role : le rôle et ses membres triés ; $ouvert : déplié au départ ; $recherche : texte à surligner.
--}}
@php $cle = 'role-'.$role->id; @endphp
<section x-init="enregistrer('{{ $cle }}', @js(! $ouvert))" data-test="role">
    <button
        type="button"
        class="appui flex min-h-14 w-full items-center gap-3 rounded-md py-2 text-left"
        x-on:click="basculer('{{ $cle }}')"
        x-bind:aria-expanded="estOuvert('{{ $cle }}')"
        aria-expanded="{{ $ouvert ? 'true' : 'false' }}"
        aria-controls="repli-{{ $cle }}"
    >
        <span class="annuaire-matricule items-end" aria-hidden="true">
            <flux:icon.user-group variant="mini" class="mt-0.5 text-repere" />
        </span>
        <span class="flex min-w-0 flex-1 flex-col">
            <span class="text-base font-semibold"><x-surligne :texte="$role->nom" :recherche="$recherche" /></span>
            <span class="text-sm text-texte-doux tabular-nums">{{ $role->membres->count() }} {{ $role->membres->count() > 1 ? 'membres' : 'membre' }}</span>
        </span>
        <flux:icon.chevron-right variant="micro" class="me-3 shrink-0 text-texte-doux transition-transform duration-200" x-bind:class="estOuvert('{{ $cle }}') && 'rotate-90'" />
    </button>

    <div id="repli-{{ $cle }}" class="repli" @if ($ouvert) data-ouvert @endif x-bind:data-ouvert="estOuvert('{{ $cle }}') ? '' : null" x-bind:inert="!estOuvert('{{ $cle }}')">
        <div>
            @if ($role->description)
                <p class="pb-1 ps-[4.25rem] text-sm text-texte-doux">{{ $role->description }}</p>
            @endif
            <div class="flex flex-col divide-y divide-ligne">
                @forelse ($role->membres as $m)
                    @include('ecrans.annuaire._personne', ['p' => $m->pg, 'niveau' => $m->niveau])
                @empty
                    <p class="py-3 ps-[4.25rem] text-sm text-texte-doux">Personne dans ce rôle.</p>
                @endforelse
            </div>
        </div>
    </div>
</section>
