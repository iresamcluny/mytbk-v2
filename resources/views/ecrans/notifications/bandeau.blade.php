<div>
    @if ($notifications->isNotEmpty())
        <flux:callout icon="bell" heading="Notifications" data-test="bandeau-notifications">
            <flux:callout.text>
                <ul class="flex flex-col gap-2">
                    @foreach ($notifications as $n)
                        <li class="flex flex-wrap items-center justify-between gap-2" data-test="notification">
                            <span>
                                <strong>{{ $n->data['titre'] ?? '' }}</strong> — {{ $n->data['texte'] ?? '' }}
                                @if (! empty($n->data['lien']))
                                    <a href="{{ $n->data['lien'] }}" class="lien-action" wire:navigate>Voir</a>
                                @endif
                            </span>
                            <flux:button size="sm" variant="ghost" wire:click="lire('{{ $n->id }}')" data-test="notification-lue">Compris</flux:button>
                        </li>
                    @endforeach
                </ul>
            </flux:callout.text>
            @if ($notifications->count() > 1)
                <x-slot name="actions">
                    <flux:button size="sm" wire:click="toutLire" data-test="tout-lire">Tout marquer comme lu</flux:button>
                </x-slot>
            @endif
        </flux:callout>
    @endif
</div>
