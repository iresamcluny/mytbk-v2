<div>
    @if ($annonce)
        <p class="text-sm font-medium text-texte-doux" data-test="avancement">
            Annonce importante @if ($total > 1) (encore {{ $total }} à lire) @endif
        </p>

        <div class="mt-3" wire:key="a-lire-{{ $annonce->id }}">
            <x-annonce
                :titre="$annonce->titre"
                :html="$annonce->texteHtml()"
                :images="$annonce->images->map->pourAffichage()->all()"
                :importante="true"
                :grand="true"
                :date="'Publiée le '.\App\Domaines\Amphis\Horloge::afficher($annonce->debut_le ?? $annonce->publiee_le, 'd/m/Y')"
            />
        </div>

        <div class="mt-8 flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <flux:button type="submit" variant="ghost" size="sm">Se déconnecter</flux:button>
            </form>
            <flux:button variant="primary" wire:click="jaiLu({{ $annonce->id }})" wire:loading.attr="disabled" data-test="jai-lu">J’ai lu</flux:button>
        </div>
        <p class="mt-3 text-xs text-texte-doux">Cette annonce ne s’affiche qu’une fois. Tu la retrouves ensuite sur l’accueil et dans « Annonces ».</p>
    @endif
</div>
