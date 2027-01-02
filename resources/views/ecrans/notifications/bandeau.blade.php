<div>
    @if ($notifications->isNotEmpty())
        <flux:callout icon="bell" heading="Notifications" data-test="bandeau-notifications">
            <flux:callout.text>
                {{-- Un cadre par notification : on voit où l'une finit et où l'autre commence. --}}
                <ul class="flex flex-col gap-3">
                    @foreach ($notifications as $n)
                        <li class="flex flex-col gap-3 rounded-tuile border border-ligne bg-surface p-4" wire:key="notification-{{ $n->id }}" data-test="notification">
                            <div>
                                <p class="font-semibold text-texte">{{ \App\Domaines\Annuaire\Fams156::phrase($n->data['titre'] ?? '') }}</p>
                                <p class="text-texte-doux">{{ \App\Domaines\Annuaire\Fams156::phrase($n->data['texte'] ?? '') }}</p>
                            </div>
                            {{-- Sur téléphone, les deux boutons se partagent la largeur, sur une seule ligne. --}}
                            <div class="flex gap-2">
                                @if (! empty($n->data['lien']) && ! $iciMeme($n->data['lien']))
                                    <flux:button variant="primary" :href="$n->data['lien']" wire:navigate class="min-h-11! flex-1 sm:flex-none" data-test="notification-voir">Voir</flux:button>
                                @endif
                                <flux:button wire:click="lire('{{ $n->id }}')" class="min-h-11! flex-1 text-danger! sm:flex-none" data-test="notification-lue">Effacer</flux:button>
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if ($total > $notifications->count())
                    <flux:button size="sm" variant="ghost" class="mt-3 min-h-11!" wire:click="voirPlus" data-test="notifications-voir-plus">Voir plus ({{ $total - $notifications->count() }})</flux:button>
                @endif
            </flux:callout.text>
            @if ($total > 1)
                <x-slot name="actions">
                    <flux:button size="sm" wire:click="toutLire" data-test="tout-lire">Tout effacer{{ $total > $notifications->count() ? " ($total)" : '' }}</flux:button>
                </x-slot>
            @endif
        </flux:callout>
    @endif
</div>
