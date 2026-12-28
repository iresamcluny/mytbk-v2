<div class="mx-auto flex w-full max-w-2xl flex-col gap-8">
    <div>
        <flux:heading size="xl">Sans alcool <x-info tuto="imposer-le-sans-alcool" /></flux:heading>
        <flux:text>Mets quelqu’un en « sans alcool » pour une durée. Il ne peut pas l’enlever lui-même ; tu peux le lever à tout moment, comme un admin iresam ou la personne de confiance.</flux:text>
    </div>

    <x-message-action />

    <flux:card class="flex flex-col gap-4" data-test="imposer">
        <flux:heading>Mettre quelqu’un en sans alcool</flux:heading>
        @if ($cible)
            <div class="flex items-center justify-between gap-3 rounded-lg border border-ligne p-2 ">
                <span class="min-w-0 break-words font-medium">{{ $cible->nomAffiche() }}</span>
                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="changerCible">Changer</flux:button>
            </div>
        @else
            <flux:input wire:model.live.debounce.300ms="recherche" label="Qui ?" placeholder="Buque, fam's, nom…" icon="magnifying-glass" />
            @foreach ($resultats as $r)
                <button type="button" wire:click="choisirCible({{ $r->id }})" class="rounded-lg border border-ligne p-2 text-left hover:bg-surface-2">
                    {{ $r->nomAffiche() }}{{ $r->avec_alcool ? '' : ' (déjà sans alcool)' }}
                </button>
            @endforeach
            <x-personne-de-trouve :$resultats :$recherche>parmi les comptes actifs (ni ZK, ni désactivé)</x-personne-de-trouve>
        @endif

        <flux:input type="number" wire:model="dureeJours" label="Durée, en jours ({{ $duree['min'] }} à {{ $duree['max'] }})" min="{{ $duree['min'] }}" max="{{ $duree['max'] }}" class="max-w-48" />
        @include('ecrans.sans-alcool._choix-personne')
        @if ($erreur)<flux:text class="text-danger">{{ $erreur }}</flux:text>@endif
        <div><flux:button variant="primary" wire:click="imposer" wire:confirm="Mettre cette personne en « sans alcool » ? Elle ne pourra pas l’enlever elle-même.">Mettre en sans alcool</flux:button></div>
    </flux:card>

    <div data-test="imposes">
        <flux:heading>Déjà en sans alcool (imposé)</flux:heading>
        @forelse ($imposes as $p)
            <div class="mt-2 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-ligne p-3 ">
                <div>
                    <p class="font-medium">{{ $p->nomAffiche() }}</p>
                    <p class="text-sm text-texte-doux">{{ $p->sans_alcool_jusqu_au ? 'Jusqu’au '.$p->sans_alcool_jusqu_au->format('d/m/Y') : 'Sans date de fin' }}</p>
                </div>
                <flux:button size="sm" wire:click="lever({{ $p->id }})" wire:confirm="Lever le « sans alcool » de {{ $p->nomAffiche() }} ?">Lever</flux:button>
            </div>
        @empty
            <flux:text class="mt-2">Personne pour l’instant.</flux:text>
        @endforelse
    </div>
</div>
