{{--
    Prendre une commande au comptoir du service burger (§ 5, point 1).
    Logique : App\Domaines\Commandes\Commandes. Un PG ne passe pas commande
    lui-même : c'est le comptoir qui saisit, le client suit son ticket sur MyTBK.
--}}
@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6" data-test="prise-de-commande">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <x-bouton-retour class="max-lg:hidden" />
            <flux:heading size="xl">Commande {{ $service->nom }}</flux:heading>
        </div>
    </div>

    @unless ($ouvert)
        <flux:callout variant="warning" icon="lock-closed" heading="Le service est fermé : plus de commande pour le moment." data-test="service-ferme" />
    @endunless

    @if ($message)
        <div role="status">
            <flux:callout :variant="$message['type'] === 'succes' ? 'success' : 'danger'" :icon="$message['type'] === 'succes' ? 'check-circle' : 'x-circle'" data-test="message-{{ $message['type'] }}">
                <flux:callout.heading>{{ $message['texte'] }}</flux:callout.heading>
                @if ($message['type'] === 'succes' && $peutAnnuler)
                    <x-slot name="actions">
                        <flux:button size="sm" wire:click="annulerLaDerniere" wire:loading.attr="disabled" data-test="annuler-derniere">Annuler</flux:button>
                    </x-slot>
                @endif
            </flux:callout>
        </div>
    @endif

    <div class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_24rem] lg:items-start">
        {{-- ===== Le client ===== --}}
        <flux:card class="flex flex-col gap-3 lg:col-start-2 lg:row-start-1" data-test="client">
            <flux:heading>Client</flux:heading>
            @if ($client)
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="font-medium">{{ $client['nom'] }}</div>
                        @if ($client['solde'] !== null)
                            <div class="text-sm tabular-nums text-texte-doux">Solde {{ $m($client['solde']) }}</div>
                        @endif
                    </div>
                    <flux:button size="sm" wire:click="retirerClient" data-test="changer-client">Changer</flux:button>
                </div>
            @else
                <flux:input wire:model.live.debounce.250ms="recherche" type="search" placeholder="Buque, fam’s ou nom" autocomplete="off" aria-label="Chercher le client" data-test="recherche-client" />
                <div class="flex flex-col" data-test="resultats">
                    @forelse ($resultats as $pg)
                        <button type="button" wire:click="choisirClient({{ $pg->id }})" wire:key="client-{{ $pg->id }}" class="zone-tactile flex min-h-12 items-center gap-3 border-b border-ligne py-2 text-left last:border-b-0 hover:bg-surface-2" data-test="resultat-client">
                            @php($centimes = $soldes[$pg->id] ?? null)
                            <span class="min-w-0 truncate">{{ $pg->nomAffiche() }}</span>
                            <span class="shrink-0 text-sm whitespace-nowrap text-texte-doux">{{ trim($pg->fams.' '.$pg->promo) }}</span>
                            {{-- Le solde à droite, comme à la caisse ; en rouge s'il est négatif. --}}
                            <span @class(['ml-auto shrink-0 text-base font-semibold tabular-nums', 'text-danger' => $centimes !== null && $centimes < 0, 'text-texte-doux' => $centimes === null]) data-test="resultat-solde">{{ $centimes !== null ? $m($centimes) : '—' }}</span>
                        </button>
                    @empty
                        <flux:text class="py-2">{{ trim($recherche) === '' ? 'Tape un buque, une fam’s ou un nom.' : 'Personne ne correspond. Essaie le buque ou la fam’s.' }}</flux:text>
                    @endforelse
                </div>
            @endif
        </flux:card>

        {{-- ===== La carte ===== --}}
        <flux:card class="flex flex-col gap-5 lg:col-start-1 lg:row-span-2 lg:row-start-1" data-test="carte">
            <flux:heading>Carte</flux:heading>
            @forelse ($carte as $groupe => $produits)
                <div class="flex flex-col gap-2" wire:key="groupe-{{ $groupe }}">
                    @if ($carte->count() > 1)
                        <flux:text class="font-medium">{{ $groupe }}</flux:text>
                    @endif
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        @foreach ($produits as $produit)
                            <button type="button" wire:click="ajouter({{ $produit->id }})" wire:key="produit-{{ $produit->id }}" @disabled(! $ouvert)
                                class="flex min-h-16 flex-col justify-between gap-1 rounded-panneau border border-ligne p-3 text-left transition hover:bg-surface-2 disabled:opacity-50" data-test="tuile-produit">
                                <span class="font-medium">{{ $produit->nom }}</span>
                                <span class="text-sm tabular-nums text-texte-doux">{{ $produit->prixAffiche() }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
            @empty
                <flux:text>Rien à commander pour l’instant : la carte est vide ou tout est en rupture. Les consos se gèrent dans « Consos et tuiles ».</flux:text>
            @endforelse
        </flux:card>

        {{-- ===== La commande ===== --}}
        <flux:card class="flex flex-col gap-3 lg:col-start-2 lg:row-start-2" data-test="commande">
            <flux:heading>Commande</flux:heading>

            @forelse ($lignesAffichees as $l)
                <div class="flex flex-col gap-2 border-b border-ligne pb-3 last:border-b-0" wire:key="ligne-{{ $l['cle'] }}" data-test="ligne-commande">
                    <div class="flex items-start gap-2">
                        <button type="button" wire:click="ouvrir('{{ $l['cle'] }}')" class="min-w-0 flex-1 text-left" aria-expanded="{{ $ouverte === $l['cle'] ? 'true' : 'false' }}" data-test="ouvrir-options">
                            <span class="block font-medium">{{ $l['produit']->nom }}</span>
                            @if ($l['choisies']->isNotEmpty())
                                <span class="block text-sm text-texte-doux">{{ $l['choisies']->pluck('nom')->join(', ') }}</span>
                            @elseif ($options->isNotEmpty())
                                <span class="block text-sm text-texte-doux">Options…</span>
                            @endif
                        </button>
                        <span class="shrink-0 tabular-nums">{{ $m($l['prix'] * $l['qte']) }}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <flux:button size="sm" icon="minus" wire:click="changerQuantite('{{ $l['cle'] }}', -1)" aria-label="Une de moins" />
                        <span class="min-w-8 text-center tabular-nums" data-test="quantite">{{ $l['qte'] }}</span>
                        <flux:button size="sm" icon="plus" wire:click="changerQuantite('{{ $l['cle'] }}', 1)" aria-label="Une de plus" />
                        <flux:button size="sm" variant="subtle" icon="x-mark" wire:click="retirer('{{ $l['cle'] }}')" aria-label="Retirer la ligne" class="ml-auto" data-test="retirer-ligne" />
                    </div>
                    @if ($ouverte === $l['cle'] && $options->isNotEmpty())
                        <div class="flex flex-col gap-2" data-test="options">
                            @foreach ($options as $groupe => $liste)
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($options->count() > 1)
                                        <span class="w-full text-sm text-texte-doux">{{ $groupe }}</span>
                                    @endif
                                    @foreach ($liste as $option)
                                        @php($choisie = in_array($option->id, $l['options'], true))
                                        <button type="button" wire:click="basculerOption('{{ $l['cle'] }}', {{ $option->id }})" wire:key="option-{{ $l['cle'] }}-{{ $option->id }}" aria-pressed="{{ $choisie ? 'true' : 'false' }}"
                                            class="zone-tactile min-h-11 rounded-panneau border px-3 py-2 text-sm {{ $choisie ? 'border-marque bg-marque text-marque-texte' : 'border-ligne hover:bg-surface-2' }}" data-test="option">
                                            @if ($choisie)<flux:icon.check class="mr-1 inline size-4" />@endif{{ $option->nom }}@if ($option->supplement_centimes > 0) <span class="tabular-nums">{{ $option->supplementAffiche() }}</span>@endif
                                        </button>
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @empty
                <flux:text>Touche une conso de la carte pour la commander.</flux:text>
            @endforelse

            @if ($lignesAffichees !== [])
                <div class="flex items-baseline justify-between pt-1">
                    <span>Total</span>
                    <span class="text-xl font-semibold tabular-nums" data-test="total">{{ $m($total) }}</span>
                </div>
                @if ($soldeApres !== null)
                    <div class="flex items-baseline justify-between text-sm">
                        <span class="text-texte-doux">Solde après</span>
                        <span class="tabular-nums {{ $soldeApres < 0 ? 'text-alerte' : '' }}" data-test="solde-apres">{{ $m($soldeApres) }}@if ($soldeApres < 0) <span class="sr-only">(compte à découvert)</span>@endif</span>
                    </div>
                @endif
            @endif

            <div class="flex gap-2 pt-1">
                <flux:button variant="primary" class="min-h-12 flex-1" wire:click="commander" wire:loading.attr="disabled" wire:target="commander" :disabled="! $ouvert" data-test="commander">Commander</flux:button>
                @if ($lignesAffichees !== [])
                    <flux:button wire:click="viderLaCommande" class="min-h-12" data-test="vider">Vider</flux:button>
                @endif
            </div>
        </flux:card>
    </div>
</div>
