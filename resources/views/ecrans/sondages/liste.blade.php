@php($service = app(\App\Domaines\Sondages\Sondages::class))
<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading size="xl">Sondages <x-info tuto="voter-a-un-sondage" /></flux:heading>
        @if ($peutGerer)
            <a href="{{ route('sondages.gestion') }}" class="lien-action" wire:navigate data-test="lien-gestion">Gérer les sondages <flux:icon.chevron-right class="size-4" /></a>
        @endif
    </div>

    @if ($bloquant)
        <flux:callout variant="danger" icon="lock-closed" heading="Tu ne peux plus consommer tant que tu n’as pas voté" data-test="bloque">
            <flux:callout.text>Sondage obligatoire : « {{ $bloquant->titre }} ». Vote ci-dessous, tu es débloqué tout de suite.</flux:callout.text>
        </flux:callout>
    @endif

    <section class="bloc" data-test="a-voter">
        <flux:heading>À voter <x-info>Un sondage obligatoire bloque la conso de ceux qui n’ont pas voté une fois la clôture passée. Le blocage tombe dès que tu votes.</x-info></flux:heading>
        {{-- Le contenu principal de la page : chaque sondage à voter est une grande ligne à cadre dégradé. --}}
        <div class="flex flex-col gap-3">
            @forelse ($aVoter as $s)
                <a href="{{ route('sondages.voir', $s) }}" class="lien-action py-3" wire:navigate wire:key="a-voter-{{ $s->id }}" data-test="sondage-a-voter">
                    <span class="flex min-w-0 flex-col gap-1">
                        <span class="break-words text-base">{{ $s->titre }}</span>
                        <span class="flex flex-wrap items-center gap-2 text-sm font-normal text-texte-doux">
                            @if ($s->obligatoire)
                                <flux:badge size="sm" color="amber">Obligatoire</flux:badge>
                            @endif
                            {{ $s->estClos() ? 'clos le' : 'jusqu’au' }} {{ $s->afficherDate($s->cloture_le) }}
                        </span>
                    </span>
                    <span class="flex shrink-0 items-center gap-1 text-sm">Voter <flux:icon.arrow-right class="size-5" /></span>
                </a>
            @empty
                <div class="py-3 text-sm text-texte-doux">Rien à voter pour l’instant.</div>
            @endforelse
        </div>
    </section>

    @if ($enCours->isNotEmpty())
        <section class="bloc" data-test="en-cours">
            <flux:heading>En cours, tu as voté</flux:heading>
            <div class="divide-y divide-ligne">
                @foreach ($enCours as $s)
                    <a href="{{ route('sondages.voir', $s) }}" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3 hover:bg-surface-2" wire:navigate wire:key="en-cours-{{ $s->id }}">
                        <span class="min-w-0 flex-1 break-words">{{ $s->titre }}</span>
                        <span class="text-sm text-texte-doux">jusqu’au {{ $s->afficherDate($s->cloture_le) }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    <section class="bloc" data-test="termines">
        <flux:heading>Terminés</flux:heading>
        <div class="divide-y divide-ligne">
            @forelse ($termines as $s)
                <a href="{{ route('sondages.voir', $s) }}" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3 hover:bg-surface-2" wire:navigate wire:key="termine-{{ $s->id }}" data-test="sondage-termine">
                    <span class="min-w-0 flex-1 break-words">{{ $s->titre }}</span>
                    <span class="flex flex-wrap items-center gap-2 text-sm text-texte-doux">
                        @if (! in_array($s->id, $aVote, true))
                            <span>pas voté</span>
                        @endif
                        clos le {{ $s->afficherDate($s->cloture_le) }}
                    </span>
                </a>
            @empty
                <div class="py-3 text-sm text-texte-doux">Aucun sondage terminé.</div>
            @endforelse
        </div>
    </section>
</div>
