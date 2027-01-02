{{--
    Prendre une commande au comptoir du service burger (§ 5, point 1).
    Même mise en page que la caisse (ecrans/caisse/buquage.blade.php) : le
    client en haut, des onglets de groupes, des tuiles, le panier à droite
    (barre du bas et feuille glissante sur téléphone). Le panier vit côté
    serveur (Livewire) ; Alpine ne garde que l'onglet et la feuille ouverte.
    Logique : App\Domaines\Commandes\Commandes. Un PG ne passe pas commande
    lui-même : c'est le comptoir qui saisit, le client suit son ticket sur MyTBK.
--}}
@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
@php($nombreArticles = collect($lignesAffichees)->sum('qte'))
<div
    x-data="{ groupe: 'tout', panierOuvert: false, rechercheOuverte: false }"
    class="ecran-caisse relative isolate z-0 flex min-h-full flex-col overflow-x-clip bg-fond text-texte lg:h-full lg:overflow-hidden"
    data-test="prise-de-commande"
    data-sans-rafraichir
>
    {{-- ============ En-tête : le service, puis le client ou sa recherche ============ --}}
    <header class="relative z-20 flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-ligne bg-surface px-4 py-3 lg:px-5">
        <div class="min-w-0 lg:max-w-52">
            <h1 class="text-[0.9375rem] font-semibold break-words">Commande {{ $service->nom }}</h1>
            <div class="text-xs text-texte-doux break-words">Prise de commande, compte {{ $service->entite->libelle() }}</div>
        </div>

        {{-- La liste ne s'ouvre qu'en touchant la recherche : ouverte d'office, elle cachait le numéro du ticket qu'on vient de prendre. --}}
        <div class="min-w-0 flex-1 basis-48 lg:relative" x-on:focusin="rechercheOuverte = true" x-on:focusout="rechercheOuverte = $el.contains($event.relatedTarget)" data-test="client">
            @if ($client)
                <div class="flex items-center gap-3 rounded-lg border border-ligne py-1 pr-1 pl-1">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-md bg-marque text-sm font-semibold text-marque-texte">{{ collect(preg_split('/\s+/', trim($client['nom'])))->take(2)->map(fn ($mot) => mb_strtoupper(mb_substr($mot, 0, 1)))->join('') }}</span>
                    <div class="min-w-0 flex-1 leading-tight">
                        <div class="text-[0.9375rem] font-semibold break-words">{{ \App\Domaines\Annuaire\Fams156::phrase($client['nom']) }}</div>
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
                    <input wire:model.live.debounce.250ms="recherche" type="search" autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="go" placeholder="Buque, fam’s ou nom" aria-label="Chercher le client"
                        class="h-12 w-full rounded-lg border border-ligne bg-surface pr-4 pl-12 text-[1.0625rem] text-texte placeholder:text-texte-doux focus:ring-2 focus:ring-marque focus:outline-none" data-test="recherche-client" />
                </label>

                @if ($resultats->isNotEmpty() || trim($recherche) !== '')
                    <div x-show="rechercheOuverte || $wire.recherche.trim() !== ''" x-cloak class="apparition absolute inset-x-0 top-full z-30 mt-1 max-h-[min(24rem,55dvh)] overflow-y-auto overscroll-contain rounded-panneau border border-ligne bg-surface shadow-flottant" data-test="resultats">
                        @forelse ($resultats as $pg)
                            @php($centimes = $soldes[$pg->id] ?? null)
                            <button type="button" wire:click="choisirClient({{ $pg->id }})" wire:key="client-{{ $pg->id }}" x-on:mousedown.prevent x-on:click="rechercheOuverte = false" class="flex min-h-12 w-full items-baseline gap-x-2.5 px-4 py-3 text-left transition-colors hover:bg-surface-2" data-test="resultat-client">
                                <span class="min-w-0 truncate text-base font-medium">{{ $pg->nomEnHtml() }}</span>
                                <span class="shrink-0 text-sm whitespace-nowrap text-texte-doux">{{ \App\Domaines\Annuaire\Fams156::fams($pg->fams) }} {{ $pg->promo }}</span>
                                <span @class(['ml-auto shrink-0 text-base font-semibold tabular-nums', 'text-danger' => $centimes !== null && $centimes < 0, 'text-texte-doux' => $centimes === null]) data-test="resultat-solde">{{ $centimes !== null ? $m($centimes) : '—' }}</span>
                            </button>
                        @empty
                            <div class="px-4 py-4 text-sm text-texte-doux">Personne ne correspond. Essaie la buque ou la fam’s.</div>
                        @endforelse
                    </div>
                @endif
            @endif
        </div>
    </header>

    <div class="flex min-h-0 flex-1">
        {{-- ============ La carte ============ --}}
        <main class="flex min-w-0 flex-1 flex-col lg:overflow-y-auto" data-test="carte">
            <div class="space-y-3 px-4 pt-3 lg:px-5">
                @unless ($ouvert)
                    <flux:callout variant="warning" icon="lock-closed" heading="Le service est fermé : plus de commande pour le moment." data-test="service-ferme" />
                @endunless

                @if ($message)
                    <div class="message-action" role="status">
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

                {{-- Groupes de la carte : des onglets simples, comme à la caisse. --}}
                @if ($carte->count() > 1)
                    <div class="flex items-center gap-2 sans-barre overflow-x-auto pb-1" data-sans-glissement>
                        <div class="inline-flex shrink-0 gap-1">
                            <button type="button" x-on:click="groupe = 'tout'" :class="groupe === 'tout' ? 'bg-texte text-fond border-texte' : 'text-texte hover:bg-surface-2'" class="h-9 rounded-lg border border-ligne px-3.5 text-sm font-medium transition">Tout</button>
                            @foreach ($carte->keys() as $nomGroupe)
                                <button type="button" wire:key="onglet-{{ $loop->index }}" x-on:click="groupe = {{ $loop->index }}" :class="groupe === {{ $loop->index }} ? 'bg-texte text-fond border-texte' : 'text-texte hover:bg-surface-2'" class="h-9 rounded-lg border border-ligne px-3.5 text-sm font-medium whitespace-nowrap transition">{{ $nomGroupe }}</button>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            <div class="flex-1 px-4 pt-2 pb-28 lg:min-h-48 lg:overflow-y-auto lg:px-5 lg:pb-5">
                <div class="grid grid-cols-[repeat(auto-fill,minmax(8.5rem,1fr))] gap-2.5">
                    @foreach ($carte as $nomGroupe => $produits)
                        @foreach ($produits as $produit)
                            @php($qteDansLaCommande = collect($lignesAffichees)->where('produit.id', $produit->id)->sum('qte'))
                            <button type="button" wire:click="ajouter({{ $produit->id }})" wire:key="produit-{{ $produit->id }}" @disabled(! $ouvert)
                                x-show="groupe === 'tout' || groupe === {{ $loop->parent->index }}"
                                @class(['group @container relative flex h-[5.5rem] flex-col justify-between overflow-hidden rounded-tuile border border-ligne bg-tuile py-2.5 pr-2.5 pl-3.5 text-left transition duration-100 hover:bg-surface-2 active:scale-[0.97] disabled:opacity-50', 'border-texte ring-1 ring-texte' => $qteDansLaCommande > 0]) data-test="tuile-produit">
                                @if ($produit->couleur)
                                    <span class="absolute inset-y-0 left-0 w-1" style="background-color: {{ $produit->couleur }}"></span>
                                @endif
                                @if ($produit->image)
                                    <x-image-tuile :src="$produit->adresseImage()" class="right-2.5 size-10 @[9.5rem]:size-12" data-test="image-tuile" />
                                @endif
                                <span @class(['line-clamp-2 text-[0.9375rem] leading-tight font-semibold', $produit->image ? 'pr-12 hyphens-auto [overflow-wrap:anywhere] @[9.5rem]:pr-14' : 'pr-6'])>{{ $produit->nom }}</span>
                                <span class="text-sm text-texte-doux tabular-nums">{{ $produit->prixAffiche() }}</span>
                                @if ($qteDansLaCommande > 0)
                                    <span class="absolute top-2 right-2 flex min-w-6 items-center justify-center rounded-md bg-texte px-1.5 text-[0.8125rem] leading-6 font-bold text-fond tabular-nums">{{ $qteDansLaCommande }}</span>
                                @endif
                            </button>
                        @endforeach
                    @endforeach
                </div>

                @if ($carte->isEmpty())
                    <div class="flex flex-col items-center justify-center gap-2 py-16 text-center text-texte-doux">
                        <flux:icon.squares-plus class="size-10 opacity-60" />
                        <div class="text-[0.9375rem]">Rien à commander pour l’instant : la carte est vide ou tout est en rupture.</div>
                        <div class="text-sm">Les consos se gèrent dans « Consos et tuiles ».</div>
                    </div>
                @endif
            </div>
        </main>

        {{-- ============ La commande (colonne à droite, feuille du bas sur téléphone) ============ --}}
        <div x-show="panierOuvert" x-transition.opacity class="fixed inset-0 z-30 bg-black/50 lg:hidden" x-on:click="panierOuvert = false" x-cloak></div>

        <aside
            :class="panierOuvert ? 'translate-y-0' : 'translate-y-full lg:translate-y-0'"
            class="fixed inset-x-0 bottom-0 z-40 flex max-h-[85dvh] flex-col rounded-t-panneau border-t border-ligne bg-surface shadow-flottant transition-transform duration-300 ease-ressort lg:static lg:z-auto lg:max-h-none lg:w-80 lg:max-w-[45%] lg:rounded-none lg:border-t-0 lg:border-l lg:shadow-none xl:w-96"
            data-test="commande"
        >
            <div class="touch-none py-3 lg:hidden" x-on:click="panierOuvert = false">
                <div class="mx-auto h-1.5 w-10 rounded-full bg-surface-3"></div>
            </div>

            <div class="flex items-center justify-between px-5 pt-1 pb-2">
                <div class="flex items-baseline gap-2">
                    <h2 class="text-lg font-semibold">Commande</h2>
                    @if ($nombreArticles > 0)
                        <span class="text-sm text-texte-doux">{{ $nombreArticles }} {{ $nombreArticles > 1 ? 'articles' : 'article' }}</span>
                    @endif
                </div>
                @if ($lignesAffichees !== [])
                    <button type="button" wire:click="viderLaCommande" class="flex items-center gap-1.5 rounded-md px-2 py-1 text-sm text-texte-doux transition hover:bg-surface-2 hover:text-texte" data-test="vider">Vider</button>
                @endif
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto px-3">
                @forelse ($lignesAffichees as $l)
                    <div class="ligne-arrive flex flex-col gap-2 border-b border-ligne px-2 py-2 last:border-b-0" wire:key="ligne-{{ $l['cle'] }}" data-test="ligne-commande">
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
                                @foreach ($options as $groupeOptions => $liste)
                                    <div class="flex flex-wrap items-center gap-2">
                                        @if ($options->count() > 1)
                                            <span class="w-full text-sm text-texte-doux">{{ $groupeOptions }}</span>
                                        @endif
                                        @foreach ($liste as $option)
                                            @php($choisie = in_array($option->id, $l['options'], true))
                                            <button type="button" wire:click="basculerOption('{{ $l['cle'] }}', {{ $option->id }})" wire:key="option-{{ $l['cle'] }}-{{ $option->id }}" aria-pressed="{{ $choisie ? 'true' : 'false' }}"
                                                class="zone-tactile min-h-11 rounded-tuile border px-3 py-2 text-sm {{ $choisie ? 'border-marque bg-marque text-marque-texte' : 'border-ligne hover:bg-surface-2' }}" data-test="option">
                                                @if ($choisie)<flux:icon.check class="mr-1 inline size-4" />@endif{{ $option->nom }}@if ($option->supplement_centimes > 0) <span class="tabular-nums">{{ $option->supplementAffiche() }}</span>@endif
                                            </button>
                                        @endforeach
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="flex flex-col items-center gap-2 px-6 py-10 text-center text-sm text-texte-doux">
                        <flux:icon.shopping-bag class="size-8 opacity-50" />
                        <span>Touche une conso de la carte pour la commander.</span>
                    </div>
                @endforelse
            </div>

            <div class="space-y-3 border-t border-ligne p-5">
                <div class="flex items-end justify-between">
                    <span class="text-sm text-texte-doux">Total</span>
                    <span class="text-[1.75rem] leading-none font-semibold tabular-nums" data-test="total">{{ $m($total) }}</span>
                </div>
                @if ($soldeApres !== null && $lignesAffichees !== [])
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-texte-doux">Solde après</span>
                        <span class="font-semibold tabular-nums {{ $soldeApres < 0 ? 'text-alerte' : '' }}" data-test="solde-apres">{{ $m($soldeApres) }}@if ($soldeApres < 0) <span class="sr-only">(compte à découvert)</span>@endif</span>
                    </div>
                @endif
                <button type="button" x-on:click="panierOuvert = false" wire:click="commander" wire:loading.attr="disabled" wire:target="commander" @disabled(! $ouvert || $lignesAffichees === [])
                    @class(['flex h-14 w-full items-center justify-center rounded-lg text-[1.0625rem] font-semibold transition duration-100 active:scale-[0.99] disabled:opacity-40', 'bg-marque text-marque-texte' => $client, 'bg-surface-2 text-texte' => ! $client]) data-test="commander">
                    {{ $client ? 'Commander '.$m($total) : 'Choisir le client' }}
                </button>
            </div>
        </aside>
    </div>

    {{-- Barre de la commande sur téléphone --}}
    <div class="fixed inset-x-0 bottom-0 z-20 p-3 lg:hidden" x-show="! panierOuvert" data-test="barre-panier">
        <div class="flex items-center gap-2 rounded-panneau border border-ligne bg-surface p-2 shadow-flottant">
            <button type="button" x-on:click="panierOuvert = true" class="flex min-w-0 flex-1 items-center gap-3 rounded-lg px-3 py-2 text-left">
                <span class="flex size-9 items-center justify-center rounded-md bg-surface-2 font-semibold tabular-nums">{{ $nombreArticles }}</span>
                <span class="min-w-0">
                    <span class="block text-xs text-texte-doux">Commande</span>
                    <span class="block font-semibold tabular-nums">{{ $m($total) }}</span>
                </span>
            </button>
            <button type="button" x-on:click="panierOuvert = false" wire:click="commander" wire:loading.attr="disabled" wire:target="commander" @disabled(! $ouvert || $lignesAffichees === [])
                @class(['h-12 rounded-lg px-5 font-semibold transition disabled:opacity-40', 'bg-marque text-marque-texte' => $client, 'bg-surface-2 text-texte' => ! $client])>{{ $client ? 'Commander' : 'Client ?' }}</button>
        </div>
    </div>
</div>
