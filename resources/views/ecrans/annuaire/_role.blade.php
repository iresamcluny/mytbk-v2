{{--
    Un rôle repliable (x-repli maison : en-tête aligné sur la colonne « matricule »).
    Déplié, on doit toujours savoir où on est : l'en-tête du rôle reste collé en haut de
    l'écran tant qu'on fait défiler ses membres, les membres sont en retrait le long d'un
    filet de couleur, et rangés en groupes titrés (par grade, ou par prom's selon le tri).
    $role : le rôle et ses membres triés ; $ouvert : déplié au départ ; $recherche : texte à surligner ;
    $tri : le tri choisi ; $repertoire : le domaine (range les membres en groupes).
--}}
@php
    $cle = 'role-'.$role->id;
    $groupes = $repertoire->groupes($role, $tri);
@endphp
<section class="annuaire-role" x-init="enregistrer('{{ $cle }}', @js(! $ouvert))" @if ($ouvert) data-ouvert @endif x-bind:data-ouvert="estOuvert('{{ $cle }}') ? '' : null" data-test="role">
    <button
        type="button"
        class="annuaire-role-titre appui flex min-h-14 w-full items-center gap-3 rounded-md py-2 text-left"
        x-on:click="basculer('{{ $cle }}')"
        x-bind:aria-expanded="estOuvert('{{ $cle }}')"
        aria-expanded="{{ $ouvert ? 'true' : 'false' }}"
        aria-controls="repli-{{ $cle }}"
    >
        <span class="annuaire-matricule items-end" aria-hidden="true">
            <span class="annuaire-role-icone"><flux:icon.user-group variant="mini" /></span>
        </span>
        <span class="flex min-w-0 flex-1 flex-col">
            <span class="annuaire-role-nom"><x-surligne :texte="$role->nom" :recherche="$recherche" /></span>
            <span class="text-sm text-texte-doux tabular-nums">{{ $role->membres->count() }} {{ $role->membres->count() > 1 ? 'membres' : 'membre' }}</span>
        </span>
        <flux:icon.chevron-right variant="micro" class="me-3 shrink-0 text-texte-doux transition-transform duration-200" x-bind:class="estOuvert('{{ $cle }}') && 'rotate-90'" />
    </button>

    <div id="repli-{{ $cle }}" class="repli" @if ($ouvert) data-ouvert @endif x-bind:data-ouvert="estOuvert('{{ $cle }}') ? '' : null" x-bind:inert="!estOuvert('{{ $cle }}')">
        <div>
            <div class="annuaire-membres" data-test="membres">
                @if ($role->description)
                    <p class="pb-2 ps-3 text-sm text-texte-doux">{{ $role->description }}</p>
                @endif
                @forelse ($groupes as $groupe)
                    <section data-test="groupe">
                        <h3 class="annuaire-groupe">
                            @if ($groupe['par_grade'])
                                <span class="annuaire-grade" @if ($groupe['chef']) data-chef @endif data-test="grade">{{ $groupe['titre'] }}</span>
                            @else
                                <span data-test="groupe-promo">{{ $groupe['titre'] }}</span>
                            @endif
                            @if ($groupe['membres']->count() > 1)
                                <span class="tabular-nums" aria-hidden="true">{{ $groupe['membres']->count() }}</span>
                            @endif
                        </h3>
                        <div class="flex flex-col divide-y divide-ligne">
                            @foreach ($groupe['membres'] as $m)
                                @include('ecrans.annuaire._personne', ['p' => $m->pg, 'niveau' => $m->niveau, 'sansGrade' => $groupe['par_grade']])
                            @endforeach
                        </div>
                    </section>
                @empty
                    <p class="py-3 ps-3 text-sm text-texte-doux">Personne dans ce rôle.</p>
                @endforelse
            </div>
        </div>
    </div>
</section>
