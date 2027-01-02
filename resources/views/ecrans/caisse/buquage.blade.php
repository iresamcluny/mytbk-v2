{{--
    Écran de buquage (§ 7.1), commun au PC du bar ($kiosque = PIN demandé)
    et au mode service. Trois zones : le client (en haut), les tuiles, le
    panier (à droite, ou en feuille du bas sur téléphone).

    Sur grand écran, la caisse tient dans l'écran et seules les tuiles
    défilent. Sur téléphone, c'est la page entière qui défile, comme une
    page normale : pas de zone interne qui se bloque avec le clavier.

    Le panier et le clavier sont dans resources/js/caisse.js. Les couleurs,
    rayons et ombres viennent des jetons de style de resources/css/app.css.
--}}
<div
    x-data="caisse({ bar: @js($bar->id), produits: @js($donneesProduits), pinRequis: @js($kiosque), decouvert: @js($decouvert), longueurPin: @js($longueurPin), repro: @js($repro), horsLigne: @js($horsLigne) })"
    data-serveur="{{ $jetonServeur }}"
    x-on:serveur-identifie.window="serveurJeton = $event.detail.jeton"
    x-on:keydown.window="touche($event)"
    @class([
        'ecran-caisse relative isolate',
        // Panneau « Buquages récents » ouvert : la caisse passe au-dessus de l'en-tête du téléphone (sinon il le recouvre à moitié et son « Retour » mène aux Outils).
        'z-0' => ! $voirRecents,
        'z-20' => $voirRecents,
        'flex min-h-full flex-col overflow-x-clip bg-fond text-texte lg:h-full lg:overflow-hidden',
    ])
    data-test="ecran-caisse"
>
    {{-- ============ En-tête : le bar, puis le client ou sa recherche ============ --}}
    <header class="relative z-20 flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-ligne bg-surface px-4 py-3 lg:px-5">
        <div class="hidden min-w-0 sm:block lg:max-w-52">
            <div class="text-[0.9375rem] font-semibold break-words">{{ $bar->nom }}</div>
            <div class="text-xs text-texte-doux break-words">{{ $caisse?->nom ?? 'Mode service' }}, compte {{ $bar->entite->libelle() }}</div>
        </div>

        {{-- basis-48 : à court de place (grande police), la recherche passe sur sa propre ligne au lieu de s'écraser. --}}
        {{-- Sur téléphone la liste de résultats se cale sur l'en-tête (pleine largeur) ; dès lg, sur la colonne de recherche. --}}
        {{-- Sans réseau : la recherche se fait dans la copie gardée sur l'appareil. --}}
        @include('ecrans.caisse._recherche-hors-ligne')

        <div class="min-w-0 flex-1 basis-48 lg:relative" x-show="!horsLigne" x-on:click.outside="listeOuverte = false" x-on:keydown.escape="listeOuverte = false">
            @if ($client)
                {{-- Client choisi : sa fiche, et la recherche devient celle des consos. --}}
                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex min-w-0 items-center gap-3 rounded-lg border border-ligne py-1 pr-1 pl-1">
                        <span @class([
                            'flex size-9 shrink-0 items-center justify-center rounded-md text-sm font-semibold',
                            'bg-danger text-white' => $client['refus'],
                            'bg-marque text-marque-texte' => ! $client['refus'],
                        ])>{{ $client['initiales'] }}</span>
                        <div class="min-w-0 leading-tight">
                            <div @class(['break-words text-[0.9375rem] font-semibold', 'text-danger' => $client['solde'] < 0]) data-test="client-choisi">{{ \App\Domaines\Annuaire\Fams156::phrase($client['nom']) }}</div>
                            <div @class(['text-sm font-medium tabular-nums', 'text-danger' => $client['solde'] < 0, 'text-texte-doux' => $client['solde'] >= 0]) data-test="solde-client">
                                Solde {{ \App\Domaines\Argent\Montant::formater($client['solde']) }}
                            </div>
                        </div>
                        <button type="button" x-on:click="retirerClient()" class="zone-tactile flex size-8 items-center justify-center rounded-md text-texte-doux transition hover:bg-surface-2" aria-label="Changer de client">
                            <flux:icon.x-mark variant="micro" />
                        </button>
                    </div>

                    <label class="relative hidden min-w-36 flex-1 md:block">
                        <flux:icon.magnifying-glass variant="mini" class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-texte-doux" />
                        <input
                            x-ref="filtre"
                            data-test="filtre-consos"
                            x-model="filtre"
                            type="search"
                            autocomplete="off"
                            placeholder="Chercher une conso"
                            class="h-11 w-full rounded-lg border border-ligne bg-surface pr-4 pl-10 text-[0.9375rem] text-texte placeholder:text-texte-doux focus:ring-2 focus:ring-marque focus:outline-none"
                        />
                    </label>
                </div>
            @else
                <label class="relative block">
                    <flux:icon.magnifying-glass class="pointer-events-none absolute top-1/2 left-4 size-5 -translate-y-1/2 text-texte-doux" />
                    <input
                        x-ref="recherche"
                        wire:model.live.debounce.150ms="recherche"
                        x-on:input="surligne = 0; listeOuverte = true"
                        x-on:focus="rechercheOuverte = true; listeOuverte = true"
                        x-on:click="listeOuverte = true"
                        x-on:blur="rechercheOuverte = false"
                        type="search"
                        autocomplete="off"
                        autocapitalize="off"
                        spellcheck="false"
                        enterkeyhint="go"
                        placeholder="Buque, fam’s ou nom"
                        class="h-12 w-full rounded-lg border border-ligne bg-surface pr-4 pl-12 text-[1.0625rem] text-texte placeholder:text-texte-doux focus:ring-2 focus:ring-marque focus:outline-none"
                        data-test="recherche-client"
                        data-soixante-et-onze
                    />
                </label>

                {{-- Résultats : flèches pour choisir, Entrée pour valider. --}}
                @if ($resultats->isNotEmpty() || trim($recherche) !== '')
                    {{-- La liste défile seule (au-dessus du clavier du téléphone). --}}
                    <div class="apparition absolute inset-x-0 top-full z-30 mt-1 max-h-[min(24rem,55dvh)] overflow-y-auto overscroll-contain rounded-panneau border border-ligne bg-surface shadow-flottant" x-show="listeOuverte" data-test="resultats-client">
                        @forelse ($resultats as $i => $pg)
                            <button
                                type="button"
                                wire:key="resultat-{{ $pg->id }}"
                                data-resultat
                                {{-- mousedown.prevent : le champ garde la main, le clavier ne se
                                     ferme pas avant le choix (sinon la page bouge sous le doigt). --}}
                                x-on:mousedown.prevent
                                x-on:click="choisir({{ $pg->id }})"
                                x-on:pointermove="if ($event.pointerType === 'mouse') surligne = {{ $i }}"
                                :class="surligne === {{ $i }} ? 'bg-surface-2' : ''"
                                class="flex min-h-12 w-full items-baseline gap-x-2.5 px-4 py-3 text-left transition-colors"
                            >
                                {{-- Une ligne : buque, fam's et prom's, solde. Pas de photo. --}}
                                @php($estNegatss = in_array($pg->id, $negatss, true))
                                <span @class(['min-w-0 truncate text-base font-medium', 'text-danger' => $estNegatss])>{{ $pg->buque ?: $pg->prenom.' '.$pg->nom }}</span>
                                <span class="shrink-0 text-sm whitespace-nowrap text-texte-doux">{{ \App\Domaines\Annuaire\Fams156::fams($pg->fams) }} {{ $pg->promsAvecTbk() }}</span>
                                @if ($pg->etat !== \App\Domaines\Annuaire\EtatCompte::Actif)
                                    <span class="shrink-0 rounded-md bg-surface-2 px-2 py-0.5 text-xs text-texte-doux">désactivé</span>
                                @elseif ($pg->estZk($bar->entite))
                                    <span class="shrink-0 rounded-md bg-danger/15 px-2 py-0.5 text-xs font-semibold text-danger">ZK</span>
                                @endif
                                <span @class(['ml-auto shrink-0 text-base font-semibold tabular-nums', 'text-danger' => $estNegatss, 'text-texte-doux' => ! isset($soldes[$pg->id])]) data-test="resultat-solde"@if ($estNegatss) data-negatss @endif>{{ isset($soldes[$pg->id]) ? \App\Domaines\Argent\Montant::formater($soldes[$pg->id]) : '—' }}</span>
                                <x-touche-clavier x-show="surligne === {{ $i }}">⏎</x-touche-clavier>
                            </button>
                        @empty
                            <div class="px-4 py-4 text-sm text-texte-doux">Personne ne correspond. Essaie la fam’s ou le nom.</div>
                        @endforelse
                    </div>
                @endif
            @endif
        </div>

        @if ($horsLigne)
            {{-- Sur téléphone, la bouée ne sert à rien (pas de clé USB) et ferait passer l'en-tête à la ligne : elle n'y apparaît que s'il reste une vente à envoyer. --}}
            <button type="button" x-on:click="secoursOuvert = true" x-show="!horsLigne" :class="ventes.length > 0 && 'max-md:flex'" class="relative hidden h-11 md:flex shrink-0 items-center gap-2 rounded-lg border border-ligne px-3.5 text-sm font-medium text-texte transition hover:bg-surface-2" aria-label="Hors ligne et secours" data-test="bouton-secours">
                <flux:icon.lifebuoy variant="mini" class="text-texte-doux" />
                <span x-show="ventes.length > 0" x-cloak x-text="ventes.length" class="rounded-md bg-alerte/15 px-1.5 font-semibold text-alerte tabular-nums"></span>
            </button>
        @endif

        <button
            type="button"
            x-show="!horsLigne"
            wire:click="$toggle('voirRecents')"
            class="flex h-11 shrink-0 items-center gap-2 rounded-lg border border-ligne px-3.5 text-sm font-medium text-texte transition hover:bg-surface-2"
            aria-label="Récents"
            data-test="bouton-recents"
        >
            <flux:icon.clock variant="mini" class="text-texte-doux" />
            <span class="hidden sm:inline">Récents</span>
        </button>

        {{-- Rechargement par QR code HelloAsso (mode service, bars du compte Asso, si ouvert dans les Réglages). --}}
        @if (! $kiosque && app(\App\Domaines\Rechargement\RechargementsEnLigne::class)->qrEnCaisseOuvert($bar))
            <a
                href="{{ route('service.recharger-qr', $client ? ['pg' => $client['id']] : []) }}"
                wire:navigate
                class="flex h-11 shrink-0 items-center gap-2 rounded-lg border border-ligne px-3.5 text-sm font-medium text-texte transition hover:bg-surface-2"
                data-test="bouton-recharger-qr"
            >
                <flux:icon.qr-code variant="mini" class="text-texte-doux" />
                <span class="hidden sm:inline">Recharger</span>
                <span class="sr-only sm:hidden">Recharger par QR code</span>
            </a>
        @endif
    </header>

    @if ($horsLigne)
        @include('ecrans.caisse._hors-ligne')
    @endif

    {{-- Les fûts en perce du bar (étape 4) : discret, pour préparer le changement. --}}
    <div x-show="!horsLigne">
        <livewire:caisse.futs-en-perce :bar-id="$bar->id" />
    </div>

    <div class="flex min-h-0 flex-1">
        {{-- ============ Les tuiles ============ --}}
        {{-- Sur grand écran seules les tuiles défilent ; si le haut (client, alcoolémie, groupes) prend toute la place (grande police), la colonne entière défile. --}}
        <main class="flex min-w-0 flex-1 flex-col lg:overflow-y-auto">
            <div class="space-y-3 px-4 pt-3 lg:px-5">
                <div class="space-y-3" x-show="!horsLigne">
                @if ($client)
                    {{-- Ce qu'il faut savoir sur le client, en un coup d'œil. --}}
                    @if ($client['refus'])
                        <div class="flex items-center gap-2 rounded-lg bg-danger/15 px-4 py-3 text-[0.9375rem] font-semibold text-danger">
                            <flux:icon.no-symbol variant="mini" /> {{ $client['refus'] }}
                        </div>
                    @elseif ($client['absence'])
                        <div class="flex items-center gap-2 rounded-lg bg-alerte/15 px-4 py-3 text-[0.9375rem] font-semibold text-alerte">
                            <flux:icon.pause-circle variant="mini" /> Ce PG a mis son compte en pause (mode absence) : pas de buquage.
                        </div>
                    @endif

                    @include('ecrans.caisse._alcoolemie', ['client' => $client])

                    <div class="flex flex-wrap items-center gap-2 md:hidden">
                        <label class="relative min-w-0 flex-1">
                            <flux:icon.magnifying-glass variant="mini" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-texte-doux" />
                            <input x-model="filtre" type="search" placeholder="Chercher une conso" class="h-10 w-full rounded-lg border border-ligne bg-surface pr-3 pl-9 text-sm text-texte placeholder:text-texte-doux focus:ring-2 focus:ring-marque focus:outline-none" />
                        </label>
                    </div>

                    @if ($client['habitude'] !== [])
                        <button
                            type="button"
                            x-on:click="commeDHabitude()"
                            class="inline-flex max-w-full items-center gap-2 rounded-lg border border-ligne bg-surface px-3.5 py-2 text-sm font-semibold transition hover:bg-surface-2"
                            data-test="comme-d-habitude"
                        >
                            <flux:icon.arrow-path variant="micro" class="shrink-0" />
                            <span class="shrink-0">Comme d’habitude</span>
                            <span class="truncate font-normal opacity-80">
                                {{ collect($client['habitude'])->map(fn ($l) => $l['qte'].' '.($produits->firstWhere('id', $l['id'])?->nom))->join(', ') }}
                            </span>
                        </button>
                    @endif
                @elseif ($recents->isNotEmpty())
                    {{-- Recherche vide : les clients servis dans l'heure, pour les resservir d'un geste. --}}
                    <div class="flex items-center gap-2 sans-barre overflow-x-auto pb-1" data-sans-glissement>
                        <span class="shrink-0 text-xs font-medium text-texte-doux">À l’instant</span>
                        @foreach ($recents as $pg)
                            <button type="button" wire:key="recent-{{ $pg->id }}" x-on:click="choisir({{ $pg->id }})" @class(['flex shrink-0 items-center gap-2 rounded-lg border border-ligne bg-surface py-1 pr-3 pl-1 text-sm font-medium transition hover:bg-surface-2', 'text-danger' => in_array($pg->id, $negatss, true)])>
                                <span class="flex size-7 items-center justify-center rounded-md bg-surface-2 text-xs font-semibold">{{ $pg->initiales() }}</span>
                                {{ $pg->buque ?: $pg->prenom }}
                            </button>
                        @endforeach
                    </div>
                @endif

                </div>

                {{-- Sans réseau, le filtre des consos reste là sur tous les écrans. --}}
                <label class="relative block" x-show="horsLigne" x-cloak>
                    <input x-model="filtre" type="search" autocomplete="off" placeholder="Chercher une conso" class="h-10 w-full rounded-lg border border-ligne bg-surface px-3 text-sm text-texte placeholder:text-texte-doux focus:ring-2 focus:ring-marque focus:outline-none" />
                </label>

                {{-- Groupes de tuiles : des onglets simples. --}}
                <div class="flex items-center gap-2 sans-barre overflow-x-auto pb-1" data-sans-glissement x-show="filtre === ''">
                    <div class="inline-flex shrink-0 gap-1">
                        @if ($produits->contains('favori', true))
                            <button type="button" x-on:click="groupe = 'favoris'; sousGroupe = null" :class="groupe === 'favoris' ? 'bg-texte text-fond border-texte' : 'text-texte hover:bg-surface-2'" class="flex h-9 items-center gap-1.5 rounded-lg border border-ligne px-3.5 text-sm font-medium transition">
                                <flux:icon.star variant="micro" /> Favoris
                            </button>
                        @endif
                        <button type="button" x-on:click="groupe = 'tout'; sousGroupe = null" :class="groupe === 'tout' ? 'bg-texte text-fond border-texte' : 'text-texte hover:bg-surface-2'" class="h-9 rounded-lg border border-ligne px-3.5 text-sm font-medium transition">Tout</button>
                        @foreach ($groupes as $g)
                            <button type="button" wire:key="groupe-{{ $g->id }}" x-on:click="groupe = {{ $g->id }}; sousGroupe = null" :class="groupe === {{ $g->id }} ? 'bg-texte text-fond border-texte' : 'text-texte hover:bg-surface-2'" class="h-9 rounded-lg border border-ligne px-3.5 text-sm font-medium whitespace-nowrap transition">{{ $g->nom }}</button>
                        @endforeach
                        @if ($repro !== [])
                            <button type="button" x-on:click="groupe = 'repro'; sousGroupe = null" :class="groupe === 'repro' ? 'bg-texte text-fond border-texte' : 'text-texte hover:bg-surface-2'" class="flex h-9 items-center gap-1.5 rounded-lg border border-ligne px-3.5 text-sm font-medium transition" data-test="onglet-repro">
                                <flux:icon.printer variant="micro" /> Repro
                            </button>
                        @endif
                    </div>
                </div>

                @foreach ($groupes->filter(fn ($g) => $g->sousGroupes->isNotEmpty()) as $g)
                    <div class="flex gap-2 sans-barre overflow-x-auto pb-1" data-sans-glissement x-show="groupe === {{ $g->id }} && filtre === ''" x-cloak wire:key="sous-groupes-{{ $g->id }}">
                        @foreach ($g->sousGroupes as $sg)
                            <button type="button" x-on:click="sousGroupe = sousGroupe === {{ $sg->id }} ? null : {{ $sg->id }}" :class="sousGroupe === {{ $sg->id }} ? 'border-texte text-texte font-semibold' : 'border-transparent text-texte-doux hover:text-texte'" class="h-8 shrink-0 border-b-2 px-2 text-[0.8125rem] font-medium transition">{{ $sg->nom }}</button>
                        @endforeach
                    </div>
                @endforeach

                @if ($enCeMoment !== [])
                    <div class="flex items-center gap-2 sans-barre overflow-x-auto pb-1" data-sans-glissement x-show="groupe === 'tout' && filtre === ''">
                        <span class="shrink-0 text-xs font-medium text-texte-doux">En ce moment</span>
                        @foreach ($enCeMoment as $id)
                            @php($p = $produits->firstWhere('id', $id))
                            <button type="button" wire:key="moment-{{ $id }}" x-on:click="ajouter({{ $id }})" class="shrink-0 rounded-lg border border-ligne px-3 py-1.5 text-[0.8125rem] font-medium transition hover:bg-surface-2">{{ $p->nom }}</button>
                        @endforeach
                    </div>
                @endif
            </div>

            @if ($repro !== [])
                @include('ecrans.caisse._repro')
            @endif
            <div class="flex-1 px-4 pt-2 pb-28 lg:min-h-48 lg:overflow-y-auto lg:px-5 lg:pb-5" x-show="groupe !== 'repro'">
                <div class="grid grid-cols-[repeat(auto-fill,minmax(8.5rem,1fr))] gap-2.5">
                    @foreach ($produits as $p)
                        <button
                            type="button"
                            wire:key="tuile-{{ $p->id }}"
                            x-show="visible({{ $p->id }})"
                            x-on:click="ajouter({{ $p->id }})"
                            :class="{ 'opacity-35': refuse({{ $p->id }}), 'border-texte ring-1 ring-texte': quantite({{ $p->id }}) > 0 }"
                            class="group @container relative flex h-[5.5rem] flex-col justify-between overflow-hidden rounded-tuile border border-ligne bg-tuile py-2.5 pr-2.5 pl-3.5 text-left transition duration-100 hover:bg-surface-2 active:scale-[0.97]"
                            data-test="tuile"
                        >
                            @if ($p->couleur)
                                <span class="absolute inset-y-0 left-0 w-1" style="background-color: {{ $p->couleur }}"></span>
                            @endif
                            {{-- Avec une image (logo de la bière) : elle est à droite, le nom lui laisse la place ; la quantité se pose sur son coin. --}}
                            @if ($p->image)
                                <x-image-tuile :src="$p->adresseImage()" class="right-2.5 size-10 @[9.5rem]:size-12" data-test="image-tuile" />
                            @endif
                            <span @class(['line-clamp-2 text-[0.9375rem] leading-tight font-semibold', $p->image ? 'pr-12 hyphens-auto [overflow-wrap:anywhere] @[9.5rem]:pr-14' : 'pr-6'])>{{ $p->nom }}</span>
                            <span class="text-sm text-texte-doux tabular-nums">{{ $p->prixAffiche() }}</span>

                            <span @class(['absolute top-2 right-2', 'rounded-md bg-tuile' => $p->image])>
                                <span x-show="quantite({{ $p->id }}) > 0" x-text="quantite({{ $p->id }})" x-effect="quantite({{ $p->id }}); rejouer($el, 'gonfle')" class="flex min-w-6 items-center justify-center rounded-md bg-texte px-1.5 text-[0.8125rem] leading-6 font-bold text-fond tabular-nums"></span>
                                @if ($p->touche)
                                    <x-touche-clavier x-show="quantite({{ $p->id }}) === 0">{{ $p->touche }}</x-touche-clavier>
                                @endif
                            </span>

                            <span x-show="refusRecent === {{ $p->id }}" x-transition.opacity class="absolute inset-0 flex items-center justify-center bg-danger/90 p-2 text-center text-[0.8125rem] font-semibold text-white">Refusé pour ce compte</span>
                        </button>
                    @endforeach
                </div>

                @if ($produits->isEmpty())
                    <div class="flex h-full flex-col items-center justify-center gap-2 py-16 text-center text-texte-doux">
                        <flux:icon.squares-plus class="size-10 opacity-60" />
                        <div class="text-[0.9375rem]">Aucune conso en vente pour {{ $bar->nom }}.</div>
                        <div class="text-sm">Le zident les ajoute dans la gestion des consos.</div>
                    </div>
                @endif
            </div>
        </main>

        {{-- ============ Le panier (colonne à droite, feuille du bas sur téléphone) ============ --}}
        <div x-show="panierOuvert" x-transition.opacity class="fixed inset-0 z-30 bg-black/50 lg:hidden" x-on:click="panierOuvert = false" x-cloak></div>

        <aside
            :class="panierOuvert ? 'translate-y-0' : 'translate-y-full lg:translate-y-0'"
            class="fixed inset-x-0 bottom-0 z-40 flex max-h-[85dvh] flex-col rounded-t-panneau border-t border-ligne bg-surface shadow-flottant transition-transform duration-300 ease-ressort lg:static lg:z-auto lg:max-h-none lg:w-80 lg:max-w-[45%] lg:rounded-none lg:border-t-0 lg:border-l lg:shadow-none xl:w-96"
            data-test="panier"
        >
            {{-- Poignée : on glisse vers le bas (au pouce) pour fermer ; un appui ferme aussi. --}}
            <div class="touch-none py-3 lg:hidden" x-on:touchstart.passive="debutGlisse($event)" x-on:touchend="finGlisse($event, false)" x-on:click="panierOuvert = false" data-test="poignee-panier">
                <div class="mx-auto h-1.5 w-10 rounded-full bg-surface-3"></div>
            </div>

            <div class="flex items-center justify-between px-5 pt-1 pb-2">
                <div class="flex items-baseline gap-2">
                    <h2 class="text-lg font-semibold">Panier</h2>
                    <span class="text-sm text-texte-doux" x-show="nombreArticles > 0" x-text="nombreArticles + (nombreArticles > 1 ? ' articles' : ' article')"></span>
                </div>
                <div class="flex items-center gap-2">
                    <span x-show="multiplicateur !== ''" x-cloak class="rounded-md bg-texte px-2 py-0.5 text-sm font-bold text-fond tabular-nums" x-text="'× ' + multiplicateur"></span>
                    <button type="button" x-show="precedent" x-cloak x-on:click="retablir()" class="flex items-center gap-1.5 rounded-md px-2 py-1 text-sm font-medium text-texte transition hover:bg-surface-2" data-test="retablir-panier">
                        <flux:icon.arrow-uturn-left variant="micro" /> Rétablir <x-touche-clavier>Ctrl Z</x-touche-clavier>
                    </button>
                    <button type="button" x-show="panier.length > 0" x-on:click="vider()" class="flex items-center gap-1.5 rounded-md px-2 py-1 text-sm text-texte-doux transition hover:bg-surface-2 hover:text-texte">
                        Vider <x-touche-clavier>Échap</x-touche-clavier>
                    </button>
                </div>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto px-3">
                <template x-for="(ligne, index) in lignes" :key="ligne.id">
                    <div class="ligne-arrive flex items-center gap-3 rounded-lg px-2 py-2">
                        <div class="flex items-center rounded-md border border-ligne">
                            <button type="button" x-on:click="moins(index)" class="flex size-11 items-center justify-center rounded-md text-lg text-texte-doux transition hover:bg-surface-2" aria-label="Un de moins">−</button>
                            <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="3" :value="ligne.qte" x-on:focus="$el.select()" x-on:change="fixerQuantite(index, $el.value); $el.value = panier[index]?.qte ?? ''" x-on:keydown.enter.prevent="$el.blur()" x-effect="ligne.qte; rejouer($el, 'gonfle')" class="h-11 w-11 bg-transparent text-center font-semibold tabular-nums" aria-label="Quantité (toucher pour la taper)" data-test="panier-quantite">
                            <button type="button" x-on:click="plus(index)" class="flex size-11 items-center justify-center rounded-md text-lg text-texte-doux transition hover:bg-surface-2" aria-label="Un de plus">+</button>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-[0.9375rem] font-medium" x-text="ligne.produit.nom"></div>
                            <div class="text-xs text-texte-doux tabular-nums" x-text="montant(ligne.produit.prix) + ' l’unité'" x-show="ligne.qte > 1"></div>
                        </div>
                        <div class="text-[0.9375rem] font-medium tabular-nums" x-text="montant(ligne.qte * ligne.produit.prix)"></div>
                        <button type="button" x-on:click="retirer(index)" class="zone-tactile flex size-7 items-center justify-center rounded-md text-texte-doux transition hover:bg-surface-2" aria-label="Retirer">
                            <flux:icon.x-mark variant="micro" />
                        </button>
                    </div>
                </template>

                <div x-show="panier.length === 0" class="flex flex-col items-center gap-2 px-6 py-10 text-center text-sm text-texte-doux">
                    <flux:icon.shopping-bag class="size-8 opacity-50" />
                    <span>Touche une conso pour l’ajouter.</span>
                    <span class="hidden lg:block">« 12 » puis une tuile : 12 fois. <x-touche-clavier class="lg:inline-flex">+</x-touche-clavier> <x-touche-clavier class="lg:inline-flex">−</x-touche-clavier> : la dernière ligne.</span>
                </div>
            </div>

            <div class="space-y-3 border-t border-ligne p-5">
                <div class="flex items-end justify-between">
                    <span class="text-sm text-texte-doux">Total</span>
                    <span class="text-[1.75rem] leading-none font-semibold tabular-nums" x-text="montant(total)" x-effect="total; rejouer($el, 'gonfle')" data-test="total"></span>
                </div>
                <div class="flex items-center justify-between text-sm" x-show="client !== null" x-cloak>
                    <span class="text-texte-doux">Solde après</span>
                    <span class="font-semibold tabular-nums" :class="soldeInsuffisant ? 'text-danger' : (soldeApres < 0 ? 'text-alerte' : 'text-texte')" x-text="soldeApres === null ? '' : montant(soldeApres)"></span>
                </div>
                <div x-show="soldeInsuffisant" x-cloak class="rounded-lg bg-danger/15 px-3 py-2 text-sm font-medium text-danger">Solde insuffisant : découvert maximum {{ \App\Domaines\Argent\Montant::formater(-$decouvert) }}.</div>
                <div x-show="carteChangee && panier.length > 0" x-cloak class="rounded-lg bg-alerte/15 px-3 py-2 text-sm font-medium text-alerte" data-test="carte-changee">La carte vient de changer (prix ou conso retirée) : vérifie le panier.</div>

                <button
                    type="button"
                    x-on:click="valider()"
                    :disabled="envoi || panier.length === 0"
                    :class="client ? 'bg-marque text-marque-texte' : 'bg-surface-2 text-texte'"
                    class="flex h-14 w-full items-center justify-center gap-3 rounded-lg text-[1.0625rem] font-semibold transition duration-100 active:scale-[0.99] disabled:opacity-40"
                    data-test="bouton-buquer"
                >
                    <span x-text="client ? 'Buquer ' + montant(total) : 'Choisir le client'"></span>
                    <x-touche-clavier class="border-current/30 text-current/80">⏎</x-touche-clavier>
                </button>
            </div>
        </aside>
    </div>

    {{-- Barre du panier sur téléphone --}}
    {{-- Pendant la recherche du client, la barre s'efface : au-dessus du
         clavier, elle couvrait la liste des noms (on ne pouvait plus ni
         toucher ni faire défiler les derniers). --}}
    <div class="fixed inset-x-0 bottom-0 z-20 p-3 lg:hidden" x-on:touchstart.passive="debutGlisse($event)" x-on:touchend="finGlisse($event, true)" x-show="!panierOuvert && !rechercheOuverte" data-test="barre-panier">
        <div class="flex items-center gap-2 rounded-panneau border border-ligne bg-surface p-2 shadow-flottant">
            <button type="button" x-on:click="panierOuvert = true" class="flex min-w-0 flex-1 items-center gap-3 rounded-lg px-3 py-2 text-left">
                <span class="flex size-9 items-center justify-center rounded-md bg-surface-2 font-semibold tabular-nums" x-text="nombreArticles"></span>
                <span class="min-w-0">
                    <span class="block text-xs text-texte-doux">Panier</span>
                    <span class="block font-semibold tabular-nums" x-text="montant(total)"></span>
                </span>
            </button>
            <button type="button" x-on:click="valider()" :disabled="envoi || panier.length === 0" :class="client ? 'bg-marque text-marque-texte' : 'bg-surface-2 text-texte'" class="h-12 rounded-lg px-5 font-semibold transition disabled:opacity-40" x-text="client ? 'Buquer' : 'Client ?'"></button>
        </div>
    </div>

    {{-- ============ Message dans la page (vert OK, orange alerte, rouge refus) ============ --}}
    @if ($message)
        <div
            wire:key="message-{{ $message['id'] }}"
            x-data="{ visible: true, debut: Date.now() }"
            x-init="const minuteur = setInterval(() => {
                {{-- Le message reste tant que le bouton « Annuler » est utilisable. --}}
                if (Date.now() - debut > {{ $message['type'] === 'erreur' ? 7000 : 5000 }} && ! annulationPossible) {
                    clearInterval(minuteur); visible = false; $wire.fermerMessage();
                }
            }, 500)"
            x-show="visible && !(rechercheOuverte && surTelephone())"
            x-transition.opacity.duration.200ms
            class="pointer-events-none fixed inset-x-0 bottom-24 z-60 flex justify-center px-4 lg:top-20 lg:bottom-auto"
            role="status"
            data-test="message"
        >
            <div @class([
                'apparition pointer-events-auto flex max-w-2xl items-center gap-3 rounded-lg py-2 pr-2 pl-4 shadow-flottant',
                'bg-succes text-sur-couleur' => $message['type'] === 'succes',
                'bg-alerte text-sur-couleur' => $message['type'] === 'alerte',
                'bg-danger text-white' => $message['type'] === 'erreur',
            ])>
                @if ($message['type'] === 'succes')
                    <svg class="coche size-6 shrink-0" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="12" cy="12" r="11" fill="currentColor" fill-opacity="0.22" />
                        <path d="M6.5 12.5l4 4 7-8" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                @elseif ($message['type'] === 'alerte')
                    <flux:icon.exclamation-triangle variant="solid" class="size-6 shrink-0" />
                @else
                    <flux:icon.no-symbol variant="solid" class="size-6 shrink-0" />
                @endif
                <span class="min-w-0 text-sm font-semibold sm:text-[0.9375rem]">{{ \App\Domaines\Annuaire\Fams156::phrase($message['texte']) }}</span>

                @if ($dernier && $message['type'] !== 'erreur')
                    <button
                        type="button"
                        x-show="annulationPossible"
                        wire:click="annulerDernier"
                        class="relative flex h-10 shrink-0 items-center gap-2 rounded-md bg-black/15 pr-4 pl-2 text-sm font-semibold transition"
                        data-test="annuler-dernier"
                    >
                        <svg viewBox="0 0 36 36" class="size-7 -rotate-90">
                            <circle cx="18" cy="18" r="15" fill="none" stroke="currentColor" stroke-opacity="0.25" stroke-width="3" />
                            <circle cx="18" cy="18" r="15" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-dasharray="94.25" :stroke-dashoffset="94.25 * (1 - resteAnnulation)" />
                        </svg>
                        Annuler
                    </button>
                @endif
                <button type="button" wire:click="fermerMessage" class="zone-tactile flex size-8 shrink-0 items-center justify-center rounded-md opacity-70 hover:opacity-100" aria-label="Fermer">
                    <flux:icon.x-mark variant="micro" />
                </button>
            </div>
        </div>
    @endif

    {{-- ============ Buquages récents : annulation encadrée (§ 3.3) ============ --}}
    @if ($voirRecents)
        <div class="fixed inset-0 z-40 flex justify-end bg-black/50" wire:click.self="$set('voirRecents', false)">
            <div class="apparition flex h-full w-full max-w-md flex-col bg-surface shadow-flottant sm:m-3 sm:h-auto sm:rounded-panneau">
                <div class="flex items-center justify-between px-5 pt-5 pb-3">
                    <div>
                        <h2 class="text-lg font-semibold">Buquages récents</h2>
                        <p class="text-sm text-texte-doux">Annuler avec un motif. Plus ancien : voir un zident.</p>
                    </div>
                    <button type="button" wire:click="$set('voirRecents', false)" class="zone-tactile flex size-9 items-center justify-center rounded-md border border-ligne text-texte-doux hover:bg-surface-2" aria-label="Fermer">
                        <flux:icon.x-mark variant="mini" />
                    </button>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto px-3 pb-3">
                    @forelse ($buquagesRecents as $b)
                        @php($texte = ($lignesRecents[$b->id] ?? collect())->map(fn ($l) => $l->quantite.' '.$l->libelle)->join(', '))
                        <button
                            type="button"
                            wire:key="buquage-{{ $b->id }}"
                            x-on:click="choisirAAnnuler({{ $b->id }}, @js($texte.', '.($pgDesBuquages[$b->pg_id]?->nomAffiche() ?? '')))"
                            :class="aAnnuler?.id === {{ $b->id }} ? 'bg-surface-2' : ''"
                            class="flex w-full items-center gap-3 rounded-lg px-3 py-3 text-left transition hover:bg-surface-2"
                        >
                            <span class="w-11 shrink-0 text-sm text-texte-doux tabular-nums">{{ \App\Domaines\Amphis\Horloge::afficher($b->enregistre_le, 'H:i') }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium">{{ $pgDesBuquages[$b->pg_id]?->nomEnHtml() }}</span>
                                <span class="block truncate text-sm text-texte-doux">{{ $texte }}, servi par {{ $pgDesBuquages[$b->operateur_pg_id]?->buque ?? $pgDesBuquages[$b->operateur_pg_id]?->prenom }}</span>
                            </span>
                            <span class="font-medium tabular-nums">{{ \App\Domaines\Argent\Montant::formater(-$b->montant_centimes) }}</span>
                        </button>
                    @empty
                        <div class="px-4 py-10 text-center text-sm text-texte-doux">Aucun buquage annulable ici pour l’instant.</div>
                    @endforelse
                </div>

                <div x-show="aAnnuler" x-cloak class="space-y-3 border-t border-ligne p-5" :class="secoue && 'secousse'">
                    <div class="flex items-start justify-between gap-3">
                        <div class="text-sm">Annuler <span class="font-semibold" x-nom-pg="aAnnuler?.texte"></span> ?</div>
                        <button type="button" x-on:click="aAnnuler = null" class="shrink-0 rounded-md px-2 py-1 text-sm text-texte-doux hover:bg-surface-2" data-test="retour-annulation">Retour</button>
                    </div>
                    <input x-ref="motif" x-model="motif" type="text" placeholder="Motif (obligatoire)" class="h-11 w-full rounded-lg border border-ligne bg-surface px-4 text-texte placeholder:text-texte-doux focus:ring-2 focus:ring-marque focus:outline-none" data-test="motif" />
                    <div class="flex flex-wrap gap-2">
                        @foreach (['Mauvais client', 'Mauvaise conso', 'Erreur de quantité'] as $motifRapide)
                            <button type="button" x-on:click="motif = @js($motifRapide)" class="rounded-md border border-ligne px-3 py-1.5 text-[0.8125rem] transition hover:bg-surface-2">{{ $motifRapide }}</button>
                        @endforeach
                    </div>
                    <button type="button" x-on:click="confirmerAnnulation()" :disabled="envoi" class="h-12 w-full rounded-lg bg-danger font-semibold text-white transition disabled:opacity-40">Annuler ce buquage</button>
                </div>
            </div>
        </div>
    @endif

    {{-- ============ PIN du serveur (PC du bar) ============ --}}
    @if ($kiosque)
        <div x-show="pinOuvert" x-cloak x-transition.opacity.duration.150ms class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4" data-test="pin">
            <div class="flex w-full max-w-xs flex-col items-center rounded-panneau border border-ligne bg-surface p-6 shadow-flottant" :class="secoue && 'secousse'">
                <div class="text-center">
                    <div class="text-lg font-semibold">PIN serveur</div>
                    <div class="mt-1 text-sm text-texte-doux" x-nom-pg="pinPour === 'buquage' ? montant(total) + ' → ' + (client?.nom ?? '') : (pinPour === 'annulation' ? 'Annulation : ' + (aAnnuler?.texte ?? '') : (pinPour === 'fut' ? 'Fût vide : ' + (futVide?.nom ?? '') : (pinPour === 'zockage' ? 'Zocker l’alcool de ' : 'Annuler le zockage de ') + (client?.nom ?? '')))"></div>
                </div>

                <div class="my-6 flex gap-3">
                    <template x-for="i in longueurPin" :key="i">
                        <span class="size-3 rounded-sm border-2 border-texte transition-colors duration-100" :class="pin.length >= i && 'bg-texte'"></span>
                    </template>
                </div>

                <div class="grid w-full grid-cols-3 gap-2">
                    @foreach (['1', '2', '3', '4', '5', '6', '7', '8', '9'] as $c)
                        <button type="button" x-on:click="chiffre('{{ $c }}')" class="flex h-14 items-center justify-center rounded-lg border border-ligne text-2xl font-medium transition duration-100 hover:bg-surface-2 active:bg-surface-3">{{ $c }}</button>
                    @endforeach
                    <button type="button" x-on:click="fermerPin()" class="flex h-14 items-center justify-center rounded-lg text-sm text-texte-doux hover:bg-surface-2" data-test="pin-annuler">Annuler</button>
                    <button type="button" x-on:click="chiffre('0')" class="flex h-14 items-center justify-center rounded-lg border border-ligne text-2xl font-medium transition duration-100 hover:bg-surface-2 active:bg-surface-3">0</button>
                    <button type="button" x-on:click="effacerChiffre()" class="flex h-14 items-center justify-center rounded-lg text-texte-doux hover:bg-surface-2" aria-label="Effacer">
                        <flux:icon.backspace class="size-6" />
                    </button>
                </div>

                <div class="mt-4 text-xs text-texte-doux"><span x-show="!envoi">Échap pour annuler, ⌫ pour corriger</span><span x-show="envoi">Vérification…</span></div>
            </div>
        </div>
    @endif

    {{-- ============ Fût vide (clic sur la jauge d'un fût) ============ --}}
    <div x-show="futVide && !pinOuvert" x-cloak x-transition.opacity.duration.150ms class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4" data-test="fut-vide-propo">
        <div class="flex w-full max-w-sm flex-col gap-4 rounded-panneau border border-ligne bg-surface p-6 shadow-flottant">
            <div>
                <div class="text-lg font-semibold" x-text="'Le fût ' + (futVide?.nom ?? '') + ' est vide ?'"></div>
                <div class="mt-1 text-sm text-texte-doux">Il est fini en vrai avant que l’écran le dise ? On le marque vide : ce qui restait en théorie va dans les stats.</div>
            </div>
            <div class="flex flex-col gap-2">
                <button type="button" x-show="futVide && futVide.reserve > 0" x-on:click="confirmerFutVide(true)" :disabled="envoi" class="h-12 rounded-lg bg-marque font-semibold text-marque-texte disabled:opacity-40" data-test="fut-vide-et-suivant">
                    <span x-text="'Vide, percuter le suivant (' + (futVide?.reserve ?? 0) + ' en réserve)'"></span>
                </button>
                <button type="button" x-on:click="confirmerFutVide(false)" :disabled="envoi" class="h-11 rounded-lg border border-ligne text-sm font-medium hover:bg-surface-2 disabled:opacity-40" data-test="fut-vide-seul">Vide, sans percuter</button>
                <button type="button" x-on:click="futVide = null" class="h-10 rounded-lg text-sm text-texte-doux hover:bg-surface-2">Retour</button>
            </div>
        </div>
    </div>

    {{-- ============ Fût pas encore percuté : le serveur valide la percussion ============ --}}
    <div x-show="percussionOuverte" x-cloak x-transition.opacity.duration.150ms class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4" data-test="percussion-propo">
        <div class="flex w-full max-w-sm flex-col gap-4 rounded-panneau border border-ligne bg-surface p-6 shadow-flottant">
            <div>
                <div class="text-lg font-semibold">Percuter un fût ?</div>
                <ul class="mt-2 text-sm text-texte-doux">
                    @foreach ($percussionPropo as $f)
                        <li>{{ $f['nom'] }} n’est pas percuté. Il en reste {{ $f['reserve'] }} en réserve.</li>
                    @endforeach
                </ul>
            </div>
            <div class="flex flex-col gap-2">
                <button type="button" x-on:click="repondrePercussion('oui')" class="h-12 rounded-lg bg-marque font-semibold text-marque-texte" data-test="percussion-oui">Percuter et buquer</button>
                <button type="button" x-on:click="repondrePercussion('non')" class="h-11 rounded-lg border border-ligne text-sm font-medium hover:bg-surface-2" data-test="percussion-non">Buquer sans percuter</button>
                <button type="button" x-on:click="repondrePercussion(null)" class="h-10 rounded-lg text-sm text-texte-doux hover:bg-surface-2" data-test="percussion-retour">Retour au panier</button>
            </div>
        </div>
    </div>
</div>
