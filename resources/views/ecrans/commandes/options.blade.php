{{-- Les options de la carte d'un service de commandes (§ 5) : « sans oignon », « + bacon ».
     Logique : App\Domaines\Commandes\OptionsDeCarte. --}}
<div class="flex flex-col gap-6" data-test="options-de-la-carte">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <x-bouton-retour class="max-lg:hidden" />
            <flux:heading size="xl">Options de {{ $service->nom }}
                <x-info tuto="regler-la-carte-burger">Les options s’ajoutent à n’importe quelle conso du service, avec un supplément éventuel. Les burgers eux-mêmes se gèrent dans « Consos et tuiles ».</x-info>
            </flux:heading>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="nouvelle" data-test="nouvelle-option">Nouvelle option</flux:button>
    </div>

    @if (session('message'))
        <div class="message-action" role="status">
            <flux:callout icon="check-circle" data-test="message">
                <flux:callout.heading>{{ session('message') }}</flux:callout.heading>
                @if ($derniereMasquee)
                    <x-slot name="actions">
                        <flux:button size="sm" wire:click="reafficher({{ $derniereMasquee }})" data-test="annuler-masquage">Annuler</flux:button>
                    </x-slot>
                @endif
            </flux:callout>
        </div>
    @endif

    @if ($formulaire)
        <flux:card class="flex flex-col gap-3" id="formulaire-option" data-test="formulaire-option">
            <flux:heading>{{ $optionEditee ? 'Modifier l’option' : 'Nouvelle option' }}</flux:heading>
            @if ($erreur)
                <flux:callout variant="danger" icon="x-circle" :heading="$erreur" data-test="erreur" />
            @endif
            <flux:input wire:model="nom" label="Nom" placeholder="Sans oignon" maxlength="60" data-test="champ-nom" />
            <flux:input wire:model="groupe" label="Titre du paquet" placeholder="Retraits, Cuisson, Suppléments" maxlength="40" list="titres-de-paquets" data-test="champ-groupe" />
            <datalist id="titres-de-paquets">
                @foreach ($paquets->keys()->reject(fn ($t) => $t === 'Sans titre') as $titre)
                    <option value="{{ $titre }}"></option>
                @endforeach
            </datalist>
            <flux:input wire:model="supplement" label="Supplément" placeholder="0,50 (vide = gratuit)" inputmode="decimal" data-test="champ-supplement" />
            <div class="flex gap-2">
                <flux:button variant="primary" wire:click="enregistrer" wire:loading.attr="disabled" data-test="enregistrer-option">Enregistrer</flux:button>
                <flux:button wire:click="fermer">Annuler</flux:button>
            </div>
        </flux:card>
    @endif

    @forelse ($paquets as $titre => $options)
        <flux:card class="flex flex-col gap-1" data-test="paquet">
            <flux:heading>{{ $titre }}</flux:heading>
            <div class="divide-y divide-ligne">
                @foreach ($options as $option)
                    <div class="flex flex-wrap items-center gap-3 py-2 {{ $option->actif ? '' : 'text-texte-doux' }}" wire:key="option-{{ $option->id }}" data-test="ligne-option">
                        <div class="flex flex-col">
                            <flux:button size="xs" variant="subtle" icon="chevron-up" wire:click="deplacer({{ $option->id }}, -1)" :disabled="$loop->first" aria-label="Monter" class="zone-tactile" />
                            <flux:button size="xs" variant="subtle" icon="chevron-down" wire:click="deplacer({{ $option->id }}, 1)" :disabled="$loop->last" aria-label="Descendre" class="zone-tactile" />
                        </div>
                        <div class="min-w-40 flex-1">
                            <span class="text-[0.9375rem] font-semibold">{{ $option->nom }}</span>
                            @if ($option->supplement_centimes > 0)
                                <span class="tabular-nums text-texte-doux">{{ $option->supplementAffiche() }}</span>
                            @endif
                            @unless ($option->actif)
                                <span class="text-sm">(masquée)</span>
                            @endunless
                            @if ($option->en_rupture)
                                <span class="text-sm text-alerte">en rupture</span>
                            @endif
                        </div>
                        <flux:button size="sm" wire:click="editer({{ $option->id }})" data-test="modifier-option">Modifier</flux:button>
                        @if ($option->actif)
                            <flux:button size="sm" wire:click="masquer({{ $option->id }})" icon="eye-slash" data-test="masquer-option">Masquer</flux:button>
                        @else
                            <flux:button size="sm" wire:click="reafficher({{ $option->id }})" icon="eye" data-test="reafficher-option">Réafficher</flux:button>
                        @endif
                    </div>
                @endforeach
            </div>
        </flux:card>
    @empty
        <flux:text data-test="vide">Aucune option pour l’instant. Ajoute « Sans oignon », « Bacon + 0,50 »… ce que le comptoir doit pouvoir cocher.</flux:text>
    @endforelse
</div>
