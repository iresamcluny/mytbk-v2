<div class="flex flex-col gap-6 pile-composants">
    {{-- Caché à la demande du PG : le titre reste pour les lecteurs d'écran. --}}
    <flux:heading size="xl" :class="$voir['salut'] ? '' : 'sr-only'" data-test="salut">Salut {{ $pg->prenom }} !</flux:heading>

    {{-- Les raccourcis choisis par le PG (Mon accueil) ; rien tant qu'il n'en a pas choisi. --}}
    @if ($raccourcis)
        {{-- Trois dispositions au choix du PG : boutons à la suite, liste, ou bande qui défile sur le côté. --}}
        <nav aria-label="Mes raccourcis" data-test="raccourcis" data-sans-glissement data-disposition="{{ $dispositionRaccourcis }}"
            @class([
                'flex gap-2',
                'flex-wrap' => $dispositionRaccourcis === 'boutons',
                'flex-col items-stretch' => $dispositionRaccourcis === 'liste',
                '-mx-1 overflow-x-auto px-1 pb-1' => $dispositionRaccourcis === 'defilant',
            ])>
            @foreach ($raccourcis as $r)
                @if ($dispositionRaccourcis === 'liste')
                    <a href="{{ route($r['route']) }}" wire:navigate class="lien-action w-full" data-test="raccourci-{{ $r['cle'] }}">
                        <span class="flex min-w-0 items-center gap-3"><flux:icon :name="$r['icone']" variant="mini" class="shrink-0" /><span class="truncate">{{ $r['libelle'] }}</span></span>
                        <flux:icon.arrow-right class="size-5 shrink-0" />
                    </a>
                @else
                    <flux:button size="sm" :icon="$r['icone']" :href="route($r['route'])" wire:navigate class="shrink-0 whitespace-nowrap" data-test="raccourci-{{ $r['cle'] }}">{{ $r['libelle'] }}</flux:button>
                @endif
            @endforeach
        </nav>
    @endif

    @if ($pg->etat === \App\Domaines\Annuaire\EtatCompte::Bloque && $pg->motif_etat !== \App\Domaines\Annuaire\BlocageNegatss::MOTIF)
        <flux:callout variant="danger" icon="lock-closed" heading="Ton compte est ZK (bloqué)">
            <flux:callout.text>{{ $pg->motif_etat }} — tu peux encore recharger. Pour le débloquer, vois le trésorier ou l’I-Resam.</flux:callout.text>
        </flux:callout>
    @endif

    {{-- Notifications non lues (remplacent les mails) --}}
    <livewire:notifications.bandeau />

    {{-- En négatif : recharger avant l'heure de blocage (ou déjà ZK pour ça). --}}
    <livewire:rechargement.alerte-negatif />

    {{-- Sondages à voter, ou blocage par un sondage obligatoire --}}
    @if (\App\Domaines\Reglages\Modules::actif('sondages'))
        <livewire:sondages.rappel />
    @endif

    {{-- Annonces de l'asso (les importantes d'abord) ; rien s'il n'y en a pas. --}}
    <livewire:annonces.bloc />

    {{-- Les deux comptes sur une seule carte, distingués par un point de couleur
         et par le mot Asso / MP. Les derniers mouvements sont secondaires : petits,
         gris, trois lignes. --}}
    <div class="grid gap-x-10 gap-y-6 xl:grid-cols-[minmax(0,1fr)_18rem]">
    <div class="min-w-0">
    <flux:card data-test="comptes">
        <div class="grid gap-5 sm:grid-cols-2">
            @foreach ($comptes as $compte)
                <div data-test="compte-{{ $compte['entite']->value }}">
                    <div class="flex items-center justify-between gap-2">
                        <x-pastille-compte :entite="$compte['entite']" />
                        @if ($compte['absence'])
                            <flux:badge color="amber" icon="pause-circle" size="sm">Mode absence</flux:badge>
                        @endif
                    </div>
                    @if ($compte['solde'] === null)
                        <p class="mt-1 text-3xl font-semibold text-texte-doux tabular-nums" data-test="pas-de-compte">—</p>
                        <flux:text class="mt-1">Pas de compte {{ $compte['entite']->libelle() }}.</flux:text>
                    @else
                        <p @class(['mt-1 text-3xl font-semibold tabular-nums', 'text-danger' => $compte['solde'] < 0])>{{ \App\Domaines\Argent\Montant::formater($compte['solde']) }}</p>
                        @if ($voir['consomme'])
                            <flux:text class="mt-0.5 tabular-nums" data-test="consomme-{{ $compte['entite']->value }}">
                                Consommé depuis la refonte : {{ \App\Domaines\Argent\Montant::formater($compte['consomme']['centimes']) }} ({{ \App\Domaines\Argent\TotalConsomme::formaterLitres($compte['consomme']['centilitres']) }})
                            </flux:text>
                        @endif
                        @if ($compte['absence'])
                            <flux:text class="mt-0.5">Tes débits sont bloqués. <flux:link :href="route('settings.compte')" wire:navigate>Débloquer</flux:link></flux:text>
                        @endif
                    @endif
                </div>
            @endforeach
        </div>

        @if ($envoisOuverts || $rechargerOuvert)
            <div class="mt-4 flex flex-wrap items-center gap-2">
                @if ($rechargerOuvert)
                    @if ($rechargerActif)
                        <flux:button size="sm" icon="credit-card" :href="route('recharger')" wire:navigate data-test="lien-recharger">Recharger mon compte</flux:button>
                    @else
                        <flux:button size="sm" icon="credit-card" disabled data-test="lien-recharger-grise">Recharger mon compte</flux:button>
                        <flux:text size="sm" data-test="recharger-grise-explication">Disponible quand ton solde Asso est de {{ \App\Domaines\Argent\Montant::formater($seuilRecharger) }} ou moins.</flux:text>
                    @endif
                @endif
                @if ($envoisOuverts)
                    <flux:button size="sm" icon="paper-airplane" :href="route('envoyer')" wire:navigate data-test="lien-envoyer">Envoyer à un PG</flux:button>
                @endif
            </div>
        @endif

        @if ($voir['mouvements'])
        <div class="mt-8 border-t border-ligne pt-3" data-test="bloc-mouvements">
            <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-medium text-texte-doux">Derniers mouvements</h2>
                {{-- Un seul menu pour filtrer par bar ou service (et rien s'il n'y a qu'une source). --}}
                @if ($sources->count() > 1)
                    <flux:select size="sm" wire:change="filtrer($event.target.value)" aria-label="Filtrer par bar ou service" data-test="filtres" class="w-auto max-w-full">
                        @foreach (array_merge([['cle' => 'tout', 'libelle' => 'Tout']], $sources->all()) as $source)
                            <flux:select.option :value="$source['cle']" :selected="$filtre === $source['cle']" data-test="filtre-{{ $source['cle'] }}">{{ $source['libelle'] }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif
            </div>

            @if ($mouvements->isEmpty())
                <flux:text size="sm">Aucun mouvement pour l’instant.</flux:text>
            @else
                <ul class="divide-y divide-ligne/60 text-sm" data-test="mouvements">
                    @foreach ($deplie ? $mouvements : $mouvements->take(3) as $m)
                        {{-- Une ligne : le motif, puis en gris le bar (ou le compte) et la date. --}}
                        <li class="flex items-baseline justify-between gap-3 py-1.5" wire:key="mvt-{{ $m->entite->value }}-{{ $m->id }}" data-test="mouvement">
                            <span class="min-w-0 flex-1 break-words text-texte-doux">
                                {{ $libellesEnvois[$m->entite->value.'-'.$m->id] ?? ($m->motif ?: $m->type->libelle()) }}
                                <span class="whitespace-nowrap">({{ $nomsDesBars[$m->pians_id] ?? $m->entite->libelle() }}, {{ \App\Domaines\Amphis\Horloge::afficher($m->effectue_le, 'd/m H:i') }})</span>
                            </span>
                            <span @class(['shrink-0 text-right tabular-nums', 'text-texte-doux' => $m->montant_centimes <= 0, 'text-succes' => $m->montant_centimes > 0])>{{ \App\Domaines\Argent\Montant::formater($m->montant_centimes) }}</span>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-1 flex flex-wrap items-center gap-x-4 text-sm">
                    @if (! $deplie && $mouvements->count() > 3)
                        <flux:button size="sm" variant="ghost" class="-ms-2" wire:click="afficherPlus" data-test="afficher-plus">Afficher plus</flux:button>
                    @endif
                    <flux:link :href="route('contestations')" wire:navigate class="text-texte-doux" data-test="lien-contester">Un montant qui ne va pas ? Mes buquages</flux:link>
                </div>
            @endif
        </div>
        @else
            <div class="mt-6 border-t border-ligne pt-3">
                <flux:link :href="route('contestations')" wire:navigate class="text-sm text-texte-doux" data-test="lien-contester">Un montant qui ne va pas ? Mes buquages</flux:link>
            </div>
        @endif
    </flux:card>
    </div>

    <div class="flex min-w-0 flex-col gap-6 pile-composants">
    @if (\App\Domaines\Reglages\Modules::actif('commandes'))
        <livewire:commandes.mes-commandes />
    @endif

    @if ($aLaCarte)
        <flux:callout icon="credit-card" heading="Tu as la carte bleue de l’asso" data-test="carte-bleue-empruntee">
            <flux:callout.text>Déclare chaque achat avec la photo du ticket, puis rends la carte.</flux:callout.text>
            <x-slot name="actions"><flux:button size="sm" :href="route('service.carte-bleue')" wire:navigate>Déclarer une dépense</flux:button></x-slot>
        </flux:callout>
    @endif

    @if ($retourAttendu && ! $aLaCarte)
        <flux:callout icon="clock" heading="Carte bleue rendue : en attente de validation" data-test="carte-bleue-a-valider">
            <flux:callout.text>Le trésorier valide ta saisie. Tu peux encore compléter tes tickets.</flux:callout.text>
            <x-slot name="actions"><flux:button size="sm" :href="route('service.carte-bleue')" wire:navigate>Voir mes dépenses</flux:button></x-slot>
        </flux:callout>
    @endif

    @if ($exances && $voir['exances'])
        <flux:card data-test="exances">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <flux:heading>Exance <span class="tabular-nums">{{ $exances['compteur'] }}</span></flux:heading>
                <flux:text>Exance 0 le {{ $exances['date']->translatedFormat('j F Y') }}</flux:text>
            </div>
            <flux:text class="mt-2" data-test="exances-du-jour">
                @if ($exances['compteur'] === 0)
                    C’est le jour de l’exance 0 !
                @elseif ($exances['pg']->isEmpty())
                    Personne n’a la fam’s {{ $exances['compteur'] }} en {{ implode(' et ', $exances['promos']) }}.
                @else
                    C’est l’exance de
                    @foreach ($exances['pg'] as $fete)
                        <strong>{{ $fete->nomAffiche() }}</strong>@if (! $loop->last){{ $loop->remaining === 1 ? ' et' : ',' }}@endif
                    @endforeach
                @endif
            </flux:text>
        </flux:card>
    @endif

    @if ($roles->isNotEmpty() && $voir['mode_service'])
        <flux:card>
            <flux:heading class="mb-4">Mode service <x-info>Ouvre les outils de tes rôles. Tu reviens automatiquement au mode PG après une période d’inactivité.</x-info></flux:heading>
            {{-- Un rôle = une ligne : un seul geste pour passer en mode service (comme le sélecteur du menu). --}}
            <div class="flex flex-col gap-2" data-test="roles-mode-service">
                @foreach ($roles as $appartenance)
                    <form method="POST" action="{{ route('mode.service') }}">
                        @csrf
                        <input type="hidden" name="membre_role_id" value="{{ $appartenance->id }}">
                        <button type="submit" class="lien-action w-full text-left" data-test="passer-en-service">
                            <span class="flex min-w-0 items-center gap-3">
                                <flux:icon.briefcase variant="mini" class="shrink-0" />
                                <span class="min-w-0">
                                    <span class="block truncate">{{ $appartenance->role->nom }}</span>
                                    <span class="block truncate text-sm font-normal text-texte-doux">Mode service, {{ $appartenance->niveau->nom }}</span>
                                </span>
                            </span>
                            <flux:icon.arrow-right class="size-5 shrink-0" />
                        </button>
                    </form>
                @endforeach
            </div>
        </flux:card>
    @endif
    </div>
    </div>

    <flux:link :href="route('settings.accueil')" wire:navigate class="text-sm text-texte-doux" data-test="lien-personnaliser">Personnaliser mon accueil</flux:link>
</div>
