{{-- Choix d'une personne de confiance : variables $confiance (?Pg) et $resultatsConfiance. --}}
<div class="flex flex-col gap-2" data-test="choix-confiance">
    <flux:label>Personne de confiance (facultatif)</flux:label>
    <flux:text class="text-sm">Elle pourra lever le « sans alcool » avant la fin de la durée. Sans personne de confiance, seul un admin iresam le peut.</flux:text>
    @if ($confiance)
        <div class="flex items-center justify-between gap-3 rounded-lg border border-ligne p-2 ">
            <span class="min-w-0 break-words font-medium">{{ $confiance->nomAffiche() }}</span>
            <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="retirerConfiance">Changer</flux:button>
        </div>
    @else
        <flux:input wire:model.live.debounce.300ms="rechercheConfiance" placeholder="Buque, fam's, nom…" icon="magnifying-glass" />
        @foreach ($resultatsConfiance as $r)
            <button type="button" wire:click="choisirConfiance({{ $r->id }})" class="rounded-lg border border-ligne p-2 text-left hover:bg-surface-2">
                {{ $r->nomAffiche() }}
            </button>
        @endforeach
        <x-personne-de-trouve :resultats="$resultatsConfiance" :recherche="$rechercheConfiance">parmi les comptes actifs (ni ZK, ni désactivé)</x-personne-de-trouve>
    @endif
</div>
