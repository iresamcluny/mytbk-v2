<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Demandes d’effacement <x-info tuto="traiter-une-demande-d-effacement" /></flux:heading>
        <flux:text class="mt-1">Réponse due sous un mois. Anonymiser efface l’identité du PG ; ses mouvements restent dans la comptabilité, sans nom.</flux:text>
    </div>

    @if ($erreur)
        <div class="message-action" role="status">
            <flux:callout variant="warning" icon="exclamation-triangle"><flux:callout.text>{{ $erreur }}</flux:callout.text></flux:callout>
        </div>
    @endif

    @forelse ($demandes as $ligne)
        @php($d = $ligne['demande'])
        <flux:card data-test="demande-{{ $d->id }}">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <a href="{{ route('admin.pg.fiche', $d->pg) }}" class="font-medium underline" wire:navigate>{{ $d->pg->nomAffiche() }}</a>
                    <p class="text-sm text-texte-doux">Demandée le {{ $d->demandee_le->format('d/m/Y') }}@if ($d->demandee_le->lt(now()->subDays(25))), <span class="text-alerte">à traiter vite</span>@endif</p>
                </div>
                @if ($ligne['empechement'])
                    <flux:badge color="amber">Pas encore possible</flux:badge>
                @endif
            </div>
            @if ($ligne['empechement'])
                <flux:text class="mt-3 text-sm">{{ $ligne['empechement'] }}</flux:text>
            @endif
            <div class="mt-4 flex flex-wrap items-end gap-2">
                <flux:input wire:model="reponses.{{ $d->id }}" label="Réponse au PG (si refus)" class="w-full max-w-72" />
                <flux:button variant="danger" wire:click="anonymiser({{ $d->id }})" wire:confirm="Anonymiser ce compte ? C’est irréversible." :disabled="(bool) $ligne['empechement']">Anonymiser</flux:button>
                <flux:button wire:click="refuser({{ $d->id }})">Répondre sans effacer</flux:button>
            </div>
        </flux:card>
    @empty
        <flux:text>Aucune demande en attente.</flux:text>
    @endforelse
</div>
