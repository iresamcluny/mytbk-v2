{{-- Choix d'une personne de confiance : variables $confiance (?Pg) et $resultatsConfiance. --}}
<div class="flex flex-col gap-2" data-test="choix-confiance">
    <flux:label>Personne de confiance (facultatif)</flux:label>
    <flux:text class="text-sm">Elle pourra lever le « sans alcool » avant la fin de la durée. Sans personne de confiance, seul un admin iresam le peut.</flux:text>
    @if ($confiance)
        <div class="flex items-center justify-between gap-3 rounded-lg border border-zinc-200 p-2 dark:border-zinc-700">
            <span class="font-medium">{{ $confiance->nomAffiche() }}</span>
            <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="retirerConfiance">Changer</flux:button>
        </div>
    @else
        <flux:input wire:model.live.debounce.300ms="rechercheConfiance" placeholder="Buque, fam's, nom…" icon="magnifying-glass" />
        @foreach ($resultatsConfiance as $r)
            <button type="button" wire:click="choisirConfiance({{ $r->id }})" class="rounded-lg border border-zinc-200 p-2 text-left hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800">
                {{ $r->nomAffiche() }}
            </button>
        @endforeach
    @endif
</div>
