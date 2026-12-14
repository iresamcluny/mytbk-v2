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
                <div class="flex items-center gap-3 rounded-lg border border-ligne py-1 pr-1 pl-1">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-md bg-marque text-sm font-semibold text-marque-texte">{{ collect(preg_split('/\s+/', trim($client['nom'])))->take(2)->map(fn ($mot) => mb_strtoupper(mb_substr($mot, 0, 1)))->join('') }}</span>
                    <div class="min-w-0 flex-1 leading-tight">
                        <div class="text-[0.9375rem] font-semibold break-words">{{ $client['nom'] }}</div>
                        @if ($client['solde'] !== null)
                            <div @class(['text-sm font-medium tabular-nums', 'text-danger' => $client['solde'] < 0, 'text-texte-doux' => $client['solde'] >= 0])>Solde {{ $m($client['solde']) }}</div>
                        @endif
                    </div>
                    <button type="button" wire:click="retirerClient" class="zone-tactile flex size-8 items-center justify-center rounded-md text-texte-doux transition hover:bg-surface-2" aria-label="Changer de client" data-test="changer-client">
                        <flux:icon.x-mark variant="micro" />
                    </button>
                </div>
            @else
                <label class="relative block">
                    <flux:icon.magnifying-glass class="pointer-events-none absolute top-1/2 left-4 size-5 -translate-y-1/2 text-texte-doux" />
                    <input wire:model.live.debounce.250ms="recherche" type="search" placeholder="Buque, fam’s ou nom" autocomplete="off" aria-label="Chercher le client" class="h-12 w-full rounded-lg border border-ligne bg-surface pr-4 pl-12 text-[1.0625rem] text-texte placeholder:text-texte-doux focus:ring-2 focus:ring-marque focus:outline-none" data-test="recherche-client" />
                </label>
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
                        <div class="text-xs font-medium text-texte-doux">{{ $groupe }}</div>
                    @endif
                    <div class="grid grid-cols-[repeat(auto-fill,minmax(8.5rem,1fr))] gap-2.5">
                        @foreach ($produits as $produit)
                            @php($qteDansLaCommande = collect($lignesAffichees)->where('produit.id', $produit->id)->sum('qte'))
                            <button type="button" wire:click="ajouter({{ $produit->id }})" wire:key="produit-{{ $produit->id }}" @disabled(! $ouvert)
                                @class(['relative flex h-[5.5rem] flex-col justify-between overflow-hidden rounded-tuile border border-ligne bg-tuile py-2.5 pr-2.5 pl-3.5 text-left transition duration-100 hover:bg-surface-2 active:scale-[0.97] disabled:opacity-50', 'border-texte ring-1 ring-texte' => $qteDansLaCommande > 0]) data-test="tuile-produit">
                                @if ($produit->couleur)
                                    <span class="absolute inset-y-0 left-0 w-1" style="background-color: {{ $produit->couleur }}"></span>
                                @endif
                                <span class="line-clamp-2 pr-6 text-[0.9375rem] leading-tight font-semibold">{{ $produit->nom }}</span>
                                <span class="text-sm tabular-nums text-texte-doux">{{ $produit->prixAffiche() }}</span>
                                @if ($qteDansLaCommande > 0)
                                    <span class="absolute top-2 right-2 flex min-w-6 items-center justify-center rounded-md bg-texte px-1.5 text-[0.8125rem] leading-6 font-bold text-fond tabular-nums">{{ $qteDansLaCommande }}</span>
                                @endif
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
                            <span class="block text-[0.9375rem] font-medium">{{ $l['produit']->nom }}</span>
                            @if ($l['choisies']->isNotEmpty())
                                <span class="block text-sm text-texte-doux">{{ $l['choisies']->pluck('nom')->join(', ') }}</span>
                            @elseif ($options->isNotEmpty())
                                <span class="block text-sm text-texte-doux">Options…</span>
                            @endif
                        </button>
                        <span class="shrink-0 text-[0.9375rem] font-medium tabular-nums">{{ $m($l['prix'] * $l['qte']) }}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <div class="flex items-center rounded-md border border-ligne">
                            <button type="button" wire:click="changerQuantite('{{ $l['cle'] }}', -1)" class="flex size-11 items-center justify-center rounded-md text-lg text-texte-doux transition hover:bg-surface-2" aria-label="Une de moins">−</button>
                            <span class="w-6 text-center font-semibold tabular-nums" data-test="quantite">{{ $l['qte'] }}</span>
                            <button type="button" wire:click="changerQuantite('{{ $l['cle'] }}', 1)" class="flex size-11 items-center justify-center rounded-md text-lg text-texte-doux transition hover:bg-surface-2" aria-label="Une de plus">+</button>
                        </div>
                        <button type="button" wire:click="retirer('{{ $l['cle'] }}')" class="zone-tactile ml-auto flex size-11 items-center justify-center rounded-md text-texte-doux transition hover:bg-surface-2" aria-label="Retirer la ligne" data-test="retirer-ligne">
                            <flux:icon.x-mark variant="micro" />
                        </button>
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
                <div class="flex items-end justify-between pt-1">
                    <span class="text-sm text-texte-doux">Total</span>
                    <span class="text-[1.75rem] leading-none font-semibold tabular-nums" data-test="total">{{ $m($total) }}</span>
                </div>
                @if ($soldeApres !== null)
                    <div class="flex items-baseline justify-between text-sm">
                        <span class="text-texte-doux">Solde après</span>
                        <span class="tabular-nums {{ $soldeApres < 0 ? 'text-alerte' : '' }}" data-test="solde-apres">{{ $m($soldeApres) }}@if ($soldeApres < 0) <span class="sr-only">(compte à découvert)</span>@endif</span>
                    </div>
                @endif
            @endif

            <div class="flex gap-2 pt-1">
                <button type="button" wire:click="commander" wire:loading.attr="disabled" wire:target="commander" @disabled(! $ouvert || $lignesAffichees === []) class="flex h-14 flex-1 items-center justify-center rounded-lg bg-marque text-[1.0625rem] font-semibold text-marque-texte transition duration-100 active:scale-[0.99] disabled:opacity-40" data-test="commander">Commander{{ $lignesAffichees !== [] ? ' '.$m($total) : '' }}</button>
                @if ($lignesAffichees !== [])
                    <flux:button wire:click="viderLaCommande" class="min-h-12" data-test="vider">Vider</flux:button>
                @endif
            </div>
        </flux:card>
    </div>
</div>
