{{--
    Une personne de l'annuaire, sur une ligne alignée :
    matricule (fam's en gros, tabagn's + prom's dessous) | buque, nom, rôles | bouton d'appel.
    $p : le PG ; $niveau : son grade dans le rôle affiché (liste d'un rôle), sinon null ;
    $sansGrade : dans un rôle rangé par grade, le grade est le titre du groupe, pas une pastille ;
    $recherche : texte à surligner.
--}}
@php
    $niveau ??= null;
    $sansGrade ??= false;
    $tel = $telephones->visible($p);
@endphp
<div class="flex items-start gap-3 py-3" data-test="{{ $niveau ? 'membre' : 'personne' }}">
    <div class="annuaire-matricule" aria-hidden="true">
        <span class="annuaire-fams"><x-surligne fams :texte="$p->fams" :recherche="$recherche" /></span>
        <span class="annuaire-promo">{{ $p->tbk }}{{ $p->promo }}</span>
    </div>

    <div class="flex min-w-0 flex-1 flex-col gap-0.5">
        <p class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <span class="text-base font-semibold"><x-surligne :texte="$p->buque" :recherche="$recherche" /></span>
            @if ($niveau && ! $sansGrade)
                <span class="annuaire-grade" @if ($niveau->est_chef) data-chef @endif data-test="grade">{{ $niveau->nom }}</span>
            @endif
            {{-- Pour les lecteurs d'écran, la fam's et la prom's sont lues ici (la colonne de gauche est masquée). --}}
            <span class="sr-only">@if ($niveau && $sansGrade){{ $niveau->nom }}, @endif fam’s {{ $p->fams }}, {{ $p->tbk }}{{ $p->promo }}</span>
        </p>
        <p class="text-sm text-texte-doux"><x-surligne :texte="$p->prenom.' '.$p->nom" :recherche="$recherche" /></p>
        @if ($tel)
            <p class="text-sm tabular-nums text-texte-doux" data-test="numero">{{ $tel }}</p>
        @endif
        @if (! $niveau && $p->appartenances->isNotEmpty())
            <ul class="mt-1.5 flex flex-wrap gap-1.5" data-test="roles-personne">
                @foreach ($p->appartenances->sortBy('role.nom') as $m)
                    <li class="annuaire-grade" @if ($m->niveau->est_chef) data-chef @endif>{{ $m->role->nom }}, {{ $m->niveau->nom }}</li>
                @endforeach
            </ul>
        @endif
    </div>

    @if ($tel)
        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $tel) }}" class="annuaire-appel appui" aria-label="Appeler {{ $p->buque }} ({{ $tel }})" data-test="telephone">
            <flux:icon.phone variant="mini" />
        </a>
    @endif
</div>
