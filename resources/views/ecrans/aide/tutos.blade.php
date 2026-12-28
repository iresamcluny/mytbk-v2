<div class="mx-auto flex w-full max-w-3xl flex-col gap-8">
    <div class="flex flex-col gap-2">
        <x-bouton-retour class="self-start max-lg:hidden" />
        <flux:heading size="xl">Aide</flux:heading>
        <p class="text-texte-doux">Un tuto par geste : quelques captures, une phrase par étape. Chaque tuto est un PDF à garder ou à imprimer. Tu les retrouves aussi sur les pages du site, derrière le « i » à côté du titre.</p>
    </div>

    @foreach ($familles as $famille => $tutos)
        <section class="flex flex-col gap-3" data-test="famille-{{ $famille }}">
            <flux:heading>{{ $titres[$famille] }}</flux:heading>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($tutos as $tuto)
                    <a href="{{ route('aide.tuto', $tuto['cle']) }}" class="lien-action" data-test="tuto-{{ $tuto['cle'] }}" data-stat="tuto">
                        <span class="flex min-w-0 flex-col gap-1 text-left">
                            <span class="min-w-0 break-words">{{ $tuto['titre'] }}</span>
                            <span class="min-w-0 break-words text-sm font-normal text-texte-doux">{{ $tuto['resume'] }}</span>
                        </span>
                        <flux:icon.arrow-down-tray class="size-5 shrink-0" />
                    </a>
                @endforeach
            </div>
        </section>
    @endforeach
</div>
