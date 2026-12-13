@php($h = fn ($instant) => \App\Domaines\Amphis\Horloge::heure($instant))
<div
    class="flex min-h-0 flex-1 flex-col"
    x-data
    x-on:keydown.window.arrow-right="$wire.suivant()"
    x-on:keydown.window.arrow-down="$wire.suivant()"
    x-on:keydown.window.page-down="$wire.suivant()"
    x-on:keydown.window.arrow-left="$wire.precedent()"
    x-on:keydown.window.arrow-up="$wire.precedent()"
    x-on:keydown.window.page-up="$wire.precedent()"
>
    <header class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-ligne px-4 py-3">
        <a href="{{ route('service.amphis.plage', $plage) }}" class="lien-action" data-test="quitter">Quitter</a>
        <div class="min-w-0 flex-1">
            <span class="font-medium">{{ $plage->amphi->nom }}</span>
            <span class="text-texte-doux tabular-nums">{{ $h($plage->debut) }} à {{ $h($plage->fin) }}</span>
        </div>
        @if ($passages->isNotEmpty())
            <span class="tabular-nums text-texte-doux" data-test="position">{{ $position + 1 }} sur {{ $passages->count() }}</span>
            <div class="flex gap-2">
                <flux:button icon="chevron-left" wire:click="precedent" :disabled="$position === 0" aria-label="Précédent" data-test="precedent">Précédent</flux:button>
                <flux:button icon-trailing="chevron-right" variant="primary" wire:click="suivant" :disabled="$position >= $passages->count() - 1" aria-label="Suivant" data-test="suivant">Suivant</flux:button>
            </div>
        @endif
    </header>

    @if ($passages->isEmpty())
        <div class="flex flex-1 items-center justify-center p-8 text-center text-texte-doux" data-test="vide">Personne n’est encore inscrit sur cette plage.</div>
    @else
        <div class="flex min-h-0 flex-1 flex-col lg:flex-row">
            <nav class="max-h-40 shrink-0 overflow-y-auto border-b border-ligne lg:max-h-none lg:w-72 lg:border-b-0 lg:border-r" aria-label="Ordre de passage" data-test="ordre">
                @foreach ($passages as $i => $p)
                    <button type="button" wire:click="aller({{ $i }})" wire:key="passage-{{ $p->id }}" @class(['flex w-full items-start gap-3 border-b border-ligne px-4 py-3 text-left', 'bg-surface-2 font-medium' => $i === $position]) @if ($i === $position) aria-current="true" @endif>
                        <span class="shrink-0 tabular-nums text-texte-doux">{{ $h($p->debut) }}</span>
                        <span class="min-w-0 flex-1 break-words">{{ $p->titre }}<span class="block text-texte-doux">{{ $p->pg->nomAffiche() }}</span></span>
                        @unless ($p->aUnPdf())<span class="shrink-0 text-texte-doux" title="Pas de PDF">sans PDF</span>@endunless
                    </button>
                @endforeach
            </nav>

            <section class="flex min-h-0 min-w-0 flex-1 flex-col" data-test="presentation" wire:key="presentation-{{ $courant->id }}">
                <div class="flex flex-wrap items-baseline gap-x-3 px-4 py-3">
                    <flux:heading size="lg" class="break-words">{{ $courant->titre }}</flux:heading>
                    <span class="text-texte-doux">{{ $courant->pg->nomAffiche() }}, <span class="tabular-nums">{{ $h($courant->debut) }} à {{ $h($courant->fin) }}</span></span>
                    @if ($courant->aUnPdf())
                        <a href="{{ route('amphis.pdf', $courant) }}" target="_blank" rel="noopener" class="lien-action ml-auto" data-test="ouvrir-dans-un-onglet">Ouvrir dans un onglet</a>
                    @endif
                </div>
                @if ($courant->aUnPdf())
                    <iframe src="{{ route('amphis.pdf', $courant) }}" title="PDF de {{ $courant->titre }}" class="min-h-0 w-full flex-1 border-0 bg-surface" data-test="pdf"></iframe>
                @else
                    <div class="flex flex-1 flex-col items-center justify-center gap-3 p-8 text-center" data-test="sans-pdf">
                        <div class="text-2xl font-medium break-words">{{ $courant->titre }}</div>
                        @if ($courant->description)<div class="max-w-2xl whitespace-pre-line break-words text-texte-doux">{{ $courant->description }}</div>@endif
                        <div class="text-texte-doux">Pas de PDF pour cette présentation.</div>
                    </div>
                @endif
            </section>
        </div>
    @endif
</div>
