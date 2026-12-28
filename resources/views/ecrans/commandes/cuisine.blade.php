{{--
    L'écran cuisine du service burger (§ 5, point 2). Rafraîchi seul toutes les
    5 secondes. Logique : App\Domaines\Commandes\Commandes.
    Le chrono passe à l'orange puis au rouge (réglages commandes.attente_*),
    toujours avec le nombre de minutes écrit : la couleur seule ne dit rien.
--}}
<div class="flex flex-col gap-6" wire:poll.5s data-test="cuisine">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <x-bouton-retour class="max-lg:hidden" />
            <flux:heading size="xl">Cuisine {{ $service->nom }} <x-info tuto="tenir-la-cuisine" /></flux:heading>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($peutPrendre)
                <flux:button :href="route('service.commandes.prise')" wire:navigate icon="ticket">Prendre une commande</flux:button>
            @endif
            <flux:button :href="route('service.commandes.bilan')" wire:navigate icon="chart-bar" data-test="lien-bilan">Bilan</flux:button>
            @if ($ouvert)
                <flux:button wire:click="ouvrirLeService(false)" wire:confirm="Fermer le service ? Plus aucune commande ne sera prise, les tickets en cours se terminent." icon="lock-closed" data-test="fermer-service">Fermer le service</flux:button>
            @else
                <flux:button variant="primary" wire:click="ouvrirLeService(true)" icon="lock-open" data-test="rouvrir-service">Rouvrir le service</flux:button>
            @endif
            @php($restants = $tickets_en_cours['pas_prets'] + $tickets_en_cours['prets'])
            @if ($ouvert || $restants > 0)
                <flux:button wire:click="cloturer" wire:confirm="{{ $restants === 0 ? 'Clôturer le service ? Plus aucune commande ne sera prise.' : 'Clôturer le service ? '.$restants.' ticket(s) en cours, dont '.$tickets_en_cours['pas_prets'].' pas encore prêt(s), passent « Retirée », sans remboursement. Une commande jamais servie : annule-la avant, le client est remboursé.' }}" icon="check-badge" data-test="cloturer-service">Clôturer le service</flux:button>
            @endif
        </div>
    </div>

    @unless ($ouvert)
        <flux:callout variant="warning" icon="lock-closed" heading="Le service est fermé : le comptoir ne prend plus de commandes." data-test="service-ferme" />
    @endunless

    @if ($message)
        <div class="message-action" role="status">
            <flux:callout :variant="$message['type'] === 'succes' ? 'success' : 'danger'" :icon="$message['type'] === 'succes' ? 'check-circle' : 'x-circle'" :heading="$message['texte']" data-test="message-{{ $message['type'] }}" />
        </div>
    @endif

    {{-- ===== Récap de production ===== --}}
    <flux:card class="flex flex-col gap-3" data-test="recap">
        <flux:heading>À produire <x-info>Le total des commandes à faire et en préparation, par conso, avec les options choisies.</x-info></flux:heading>
        @if ($recap['total_a_lancer'] + $recap['total_en_cours'] === 0)
            <flux:text data-test="recap-vide">Rien à produire pour l’instant.</flux:text>
        @else
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach ([['À lancer', $recap['a_lancer'], $recap['total_a_lancer'], 'a-lancer'], ['En préparation', $recap['en_cours'], $recap['total_en_cours'], 'en-cours']] as [$titre, $lignes, $total, $id])
                    <div data-test="recap-{{ $id }}">
                        <div class="text-sm text-texte-doux">{{ $titre }} <span class="tabular-nums">({{ $total }})</span></div>
                        @forelse ($lignes as $l)
                            <div class="py-0.5">
                                <span class="text-lg font-semibold tabular-nums">{{ $l['quantite'] }}</span> {{ $l['libelle'] }}
                                @if ($l['options'] !== [])
                                    <span class="text-sm text-texte-doux">(dont {{ collect($l['options'])->map(fn ($q, $nom) => $nom.' '.$q)->join(', ') }})</span>
                                @endif
                            </div>
                        @empty
                            <div class="py-0.5 text-texte-doux">Rien.</div>
                        @endforelse
                    </div>
                @endforeach
            </div>
        @endif
    </flux:card>

    {{-- ===== Les colonnes ===== --}}
    <div class="grid gap-6 lg:grid-cols-4">
        @foreach ($statuts as $statut)
            @php($tickets = $colonnes[$statut->value])
            <section class="flex min-w-0 flex-col gap-3" aria-label="{{ $statut->libelle() }}" data-test="colonne-{{ $statut->value }}">
                <flux:heading>{{ $statut->libelle() }} <span class="tabular-nums text-texte-doux">({{ $tickets->count() }})</span></flux:heading>

                @forelse ($tickets as $c)
                    @php($minutes = $c->attenteMinutes())
                    @php($attend = in_array($statut, [\App\Domaines\Commandes\StatutCommande::AFaire, \App\Domaines\Commandes\StatutCommande::EnPreparation], true))
                    @php($niveau = $attend ? ($minutes >= $rouge ? 'rouge' : ($minutes >= $orange ? 'orange' : null)) : null)
                    <flux:card data-cadre class="flex flex-col gap-3 rounded-tuile bg-tuile p-4" wire:key="ticket-{{ $c->id }}" data-test="ticket" data-ticket="{{ $c->ticket }}" data-attente="{{ $niveau ?? 'normale' }}">
                        <div class="flex items-baseline justify-between gap-2">
                            <span class="text-2xl font-semibold tabular-nums" data-test="numero">{{ $c->ticket }}</span>
                            <span class="text-sm tabular-nums {{ $niveau === 'rouge' ? 'text-danger' : ($niveau === 'orange' ? 'text-alerte' : 'text-texte-doux') }}" data-test="chrono">
                                @if ($niveau)<flux:icon.clock class="mr-0.5 inline size-4" />@endif
                                @if ($statut === \App\Domaines\Commandes\StatutCommande::Prete)
                                    prête depuis {{ (int) $c->prete_le->diffInMinutes(now(), true) }} min
                                @elseif ($statut === \App\Domaines\Commandes\StatutCommande::Retiree)
                                    retirée à {{ \App\Domaines\Amphis\Horloge::afficher($c->retiree_le, 'H:i') }}
                                @else
                                    {{ $minutes }} min{{ $niveau === 'rouge' ? ' (en retard)' : ($niveau === 'orange' ? ' (à surveiller)' : '') }}
                                @endif
                            </span>
                        </div>
                        <div class="text-[0.9375rem] font-semibold">{{ $c->client->nomAffiche() }}</div>

                        <ul class="flex flex-col gap-1">
                            @foreach ($c->lignes as $l)
                                <li data-test="ligne-ticket">
                                    <span class="tabular-nums">{{ $l->quantite }} ×</span> {{ $l->libelle }}
                                    @if ($l->options)
                                        <span class="block font-medium">{{ $l->optionsEnTexte() }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>

                        @if ($annulation === $c->id)
                            <div class="flex flex-col gap-2 border-t border-ligne pt-3" data-test="formulaire-annulation">
                                @if ($statut === \App\Domaines\Commandes\StatutCommande::AFaire)
                                    <flux:text>Annuler ce ticket rembourse {{ \App\Domaines\Argent\Montant::formater($c->montant_centimes) }} au client.</flux:text>
                                @else
                                    <flux:text>La préparation a commencé : il faut le PIN d’un responsable et un motif.</flux:text>
                                    <flux:input wire:model="motif" placeholder="Motif (burger tombé, erreur…)" maxlength="200" aria-label="Motif" data-test="motif" />
                                    <flux:input wire:model="pin" type="password" inputmode="numeric" autocomplete="off" placeholder="PIN du responsable" maxlength="6" aria-label="PIN du responsable" data-test="pin" />
                                @endif
                                <div class="flex gap-2">
                                    <flux:button variant="danger" size="sm" class="min-h-11" wire:click="annuler" wire:loading.attr="disabled" data-test="confirmer-annulation">Annuler le ticket</flux:button>
                                    <flux:button size="sm" class="min-h-11" wire:click="garder">Garder</flux:button>
                                </div>
                            </div>
                        @else
                            <div class="flex flex-wrap gap-2">
                                @if ($statut->verbeSuivant())
                                    <button type="button" wire:click="avancer({{ $c->id }}, '{{ $statut->value }}')" wire:loading.attr="disabled" class="flex h-14 flex-1 items-center justify-center rounded-lg bg-marque text-[1.0625rem] font-semibold text-marque-texte transition duration-100 active:scale-[0.99] disabled:opacity-40" data-test="avancer">{{ $statut->verbeSuivant() }}</button>
                                @endif
                                @if ($statut->precedent())
                                    <flux:button size="sm" class="min-h-11" wire:click="reculer({{ $c->id }}, '{{ $statut->value }}')" icon="arrow-uturn-left" data-test="reculer">Revenir</flux:button>
                                @endif
                                @if ($statut !== \App\Domaines\Commandes\StatutCommande::Retiree)
                                    <flux:button size="sm" variant="ghost" class="min-h-11" wire:click="demanderAnnulation({{ $c->id }})" data-test="annuler">Annuler</flux:button>
                                @endif
                            </div>
                        @endif
                    </flux:card>
                @empty
                    <flux:text>{{ $statut === \App\Domaines\Commandes\StatutCommande::AFaire ? 'Aucune commande en attente.' : 'Aucune.' }}</flux:text>
                @endforelse
            </section>
        @endforeach
    </div>

    {{-- ===== Ruptures ===== --}}
    <flux:card data-test="ruptures">
        <details wire:ignore.self>
            <summary class="cursor-pointer text-lg font-semibold">Ruptures de stock
                @if ($produitsEnRupture !== [] || $options->contains('en_rupture', true))
                    <span class="text-sm font-normal text-alerte">({{ count($produitsEnRupture) + $options->where('en_rupture', true)->count() }} en rupture)</span>
                @endif
            </summary>
            <div class="mt-3 flex flex-col gap-4">
                <flux:text>Une conso ou une option en rupture disparaît de la prise de commande. Touche-la de nouveau quand il y en a encore.</flux:text>
                <div class="flex flex-wrap gap-2" data-test="ruptures-consos">
                    @foreach ($produits as $p)
                        @php($rupture = in_array($p->id, $produitsEnRupture, true))
                        <button type="button" wire:click="basculerRuptureProduit({{ $p->id }})" wire:key="rupture-produit-{{ $p->id }}" aria-pressed="{{ $rupture ? 'true' : 'false' }}"
                            class="zone-tactile min-h-11 rounded-tuile border bg-tuile px-3 py-2 text-sm font-medium transition duration-100 active:scale-[0.97] {{ $rupture ? 'border-alerte text-alerte' : 'border-ligne hover:bg-surface-2' }}" data-test="rupture-produit">
                            {{ $p->nom }} @if ($rupture) <span class="font-medium">: en rupture</span>@endif
                        </button>
                    @endforeach
                </div>
                @if ($options->isNotEmpty())
                    <div class="flex flex-wrap gap-2" data-test="ruptures-options">
                        @foreach ($options as $o)
                            <button type="button" wire:click="basculerRuptureOption({{ $o->id }})" wire:key="rupture-option-{{ $o->id }}" aria-pressed="{{ $o->en_rupture ? 'true' : 'false' }}"
                                class="zone-tactile min-h-11 rounded-tuile border bg-tuile px-3 py-2 text-sm font-medium transition duration-100 active:scale-[0.97] {{ $o->en_rupture ? 'border-alerte text-alerte' : 'border-ligne hover:bg-surface-2' }}" data-test="rupture-option">
                                {{ $o->nom }} @if ($o->en_rupture) <span class="font-medium">: en rupture</span>@endif
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>
        </details>
    </flux:card>

    {{-- ===== Écran public ===== --}}
    <flux:card data-test="ecran-public-reglage">
        <details wire:ignore.self>
            <summary class="cursor-pointer text-lg font-semibold">Écran des numéros prêts
                <x-info>Un écran dans la salle montre les numéros prêts, sans nom ni montant. Il s’ouvre à une adresse secrète, sans connexion : change-la si elle a circulé, coupe-la quand tu n’en as plus besoin.</x-info>
            </summary>
            <div class="mt-3 flex flex-col gap-3">
                @if ($jetonEcran)
                    <flux:input readonly value="{{ route('commandes.ecran', $jetonEcran) }}" aria-label="Adresse de l’écran public" onfocus="this.select()" data-test="adresse-ecran" />
                    <div class="flex flex-wrap gap-2">
                        <flux:button :href="route('commandes.ecran', $jetonEcran)" target="_blank" icon="arrow-top-right-on-square">Ouvrir</flux:button>
                        <flux:button wire:click="activerEcranPublic" wire:confirm="Changer l’adresse ? L’écran actuel ne montrera plus rien : il faudra ouvrir la nouvelle." data-test="renouveler-ecran">Changer l’adresse</flux:button>
                        <flux:button variant="ghost" wire:click="couperEcranPublic" data-test="couper-ecran">Couper l’écran</flux:button>
                    </div>
                @else
                    <flux:text>L’écran public est coupé.</flux:text>
                    <div><flux:button variant="primary" wire:click="activerEcranPublic" data-test="activer-ecran">Créer l’adresse de l’écran</flux:button></div>
                @endif
            </div>
        </details>
    </flux:card>
</div>
