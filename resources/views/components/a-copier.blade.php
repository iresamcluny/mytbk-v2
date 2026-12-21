{{--
    Une valeur à copier d'un appui (mot de passe partagé, identifiant) : toute
    la ligne se touche, « Copié » s'affiche. Rien si la valeur est vide.
    Script : resources/js/copier.js.
    Usage : <x-a-copier libelle="Mot de passe" :valeur="$motDePasse" test="qveur-mot-de-passe" />
--}}
@props(['libelle', 'valeur' => null, 'test'])
@if (filled($valeur))
    <div x-data="copier">
        <button type="button" x-on:click="copier()" class="appui flex min-h-12 w-full flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-tuile bg-surface-2 px-4 py-2 text-left">
            <span class="min-w-0 flex-1">
                <span class="block text-sm text-texte-doux">{{ $libelle }}</span>
                <span class="block break-all font-mono text-texte" x-ref="valeur" data-test="{{ $test }}">{{ $valeur }}</span>
            </span>
            <span class="flex shrink-0 items-center gap-1.5 text-sm font-semibold text-repere">
                <flux:icon.clipboard-document class="size-5 shrink-0" x-show="etat === 'Copier'" />
                <flux:icon.check class="size-5 shrink-0" x-show="etat === 'Copié'" x-cloak />
                <span x-text="etat">Copier</span>
            </span>
        </button>
        <span class="sr-only" role="status" x-text="etat === 'Copier' ? '' : etat"></span>
    </div>
@endif
