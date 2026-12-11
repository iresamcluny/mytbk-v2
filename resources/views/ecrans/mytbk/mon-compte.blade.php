<section class="w-full">
    @include('partials.settings-heading')

    <x-settings.layout heading="Mon compte" subheading="Tes informations. Pour corriger ton prénom ou ton nom, va dans « Mes données ».">
        <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
            <dt class="text-zinc-500">Nom</dt><dd>{{ $pg->prenom }} {{ $pg->nom }}</dd>
            <dt class="text-zinc-500">Buque</dt><dd>{{ $pg->nomAffiche() }}</dd>
            <dt class="text-zinc-500">Mail</dt><dd>{{ $pg->email }}</dd>
            <dt class="text-zinc-500">État</dt><dd>{{ $pg->etat->libelle() }}</dd>
            <dt class="text-zinc-500">Alcool</dt><dd>{{ $pg->avec_alcool ? 'Avec alcool' : 'Sans alcool' }}</dd>
        </dl>

        <flux:separator class="my-6" />

        <div class="flex flex-col gap-6">
            @if ($absences)
                <div data-test="mode-absence">
                    <flux:heading>Mode absence</flux:heading>
                    <flux:text class="mb-3">Tu pars (stage, vacances…) ? Bloque les débits de chaque compte : plus aucune conso ni aucun envoi ne passe. Ton solde ne bouge pas, et tu débloques toi-même quand tu reviens.</flux:text>
                    <div class="flex flex-col gap-2">
                        @foreach ($absences as $a)
                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                                <div>
                                    <p class="font-medium">Compte {{ $a['entite']->value }} · {{ $a['entite']->libelle() }}</p>
                                    <p class="text-sm text-zinc-500">{{ $a['actif'] ? 'Débits bloqués' : 'Débits possibles' }}</p>
                                </div>
                                @if ($a['actif'])
                                    <flux:button size="sm" variant="primary" icon="play" wire:click="changerModeAbsence({{ $a['entite']->value }}, false)">Débloquer</flux:button>
                                @else
                                    <flux:button size="sm" icon="pause" wire:click="changerModeAbsence({{ $a['entite']->value }}, true)" wire:confirm="Bloquer tous les débits de ton compte {{ $a['entite']->libelle() }} ?">Bloquer les débits</flux:button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($pg->avec_alcool)
                <div>
                    <flux:heading>Passer en « sans alcool »</flux:heading>
                    <flux:text class="mb-2">La caisse et le micromarché refuseront les produits alcoolisés. Pour revenir en arrière, il faudra passer par l’I-Resam.</flux:text>
                    <flux:button wire:click="passerSansAlcool" wire:confirm="Passer ton compte en « sans alcool » ? Seul l’I-Resam pourra revenir en arrière.">Passer en sans alcool</flux:button>
                </div>
            @endif

            @unless ($bloque)
                <div>
                    <flux:heading>Bloquer mon compte</flux:heading>
                    <flux:text class="mb-2">En cas de perte, ou pour te limiter. Plus aucun buquage en caisse. Pour débloquer, passe par l’I-Resam.</flux:text>
                    <flux:button variant="danger" wire:click="seBloquer" wire:confirm="Bloquer ton compte ?">Bloquer mon compte</flux:button>
                </div>
            @endunless
        </div>
    </x-settings.layout>
</section>
