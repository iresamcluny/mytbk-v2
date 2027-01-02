@php
    $h = fn ($instant) => \App\Domaines\Amphis\Horloge::heure($instant);
@endphp
<div class="mx-auto flex w-full max-w-3xl flex-col gap-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading size="xl">Amphis <x-info tuto="reserver-un-amphi" /></flux:heading>
        <div class="flex flex-wrap gap-x-4 gap-y-2">
            <a href="{{ route('amphis.mes-reservations') }}" wire:navigate class="lien-action" data-test="lien-mes-reservations">Mes réservations</a>
            @if ($peutGerer)
                <a href="{{ route('service.amphis') }}" wire:navigate class="lien-action" data-test="lien-gestion">Gérer les amphis</a>
            @endif
        </div>
    </div>

    <div class="flex flex-wrap items-end gap-3">
        <div class="flex items-center gap-1">
            <flux:button icon="chevron-left" aria-label="Semaine précédente" wire:click="semainePrecedente" data-test="semaine-precedente" />
            <span class="min-w-44 px-2 text-center font-medium tabular-nums" data-test="semaine">du {{ $lundi->locale('fr')->isoFormat('D MMM') }} au {{ $lundi->addDays(6)->locale('fr')->isoFormat('D MMM') }}</span>
            <flux:button icon="chevron-right" aria-label="Semaine suivante" wire:click="semaineSuivante" data-test="semaine-suivante" />
        </div>
        <flux:button variant="ghost" wire:click="cetteSemaine">Aujourd’hui</flux:button>
        @if ($amphis->count() > 1)
            <div class="min-w-40 flex-1 sm:max-w-56">
                <flux:select wire:model.live="amphi" aria-label="Amphi" data-test="filtre-amphi">
                    <flux:select.option value="0">Tous les amphis</flux:select.option>
                    @foreach ($amphis as $a)
                        <flux:select.option :value="$a->id">{{ $a->nom }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        @endif
    </div>

    <x-message-action :$erreur />

    @if ($jours->every(fn ($j) => $j['plages']->isEmpty()))
        <div class="text-texte-doux" data-test="aucune-plage">Aucune plage n’est ouverte cette semaine. Regarde la semaine suivante, ou demande au gestionnaire de l’amphi d’en ouvrir une.</div>
    @endif

    @foreach ($jours as $cle => $jour)
        @continue($jour['plages']->isEmpty())
        <section class="bloc" data-test="jour" wire:key="jour-{{ $cle }}">
            <flux:heading>{{ \Illuminate\Support\Str::ucfirst($jour['jour']->locale('fr')->isoFormat('dddd D MMMM')) }}</flux:heading>

            @foreach ($jour['plages'] as $plage)
                @php
                    $lignes = $plage->reservations->map(fn ($r) => ['type' => 'prise', 'debut' => $r->debut, 'r' => $r])
                        ->concat(collect($service->trous($plage))->map(fn ($t) => ['type' => 'libre', 'debut' => $t['debut'], 't' => $t]))
                        ->sortBy(fn ($l) => $l['debut']->getTimestamp())->values();
                @endphp
                <div class="mt-4 flex flex-col gap-1" data-test="plage" wire:key="plage-{{ $plage->id }}">
                    <div class="flex flex-wrap items-baseline gap-x-3">
                        <span class="font-medium">{{ $plage->amphi->nom }}</span>
                        @if ($plage->amphi->lieu)<span class="text-texte-doux" data-test="lieu">{{ $plage->amphi->lieu }}</span>@endif
                        <span class="tabular-nums text-texte-doux">{{ $h($plage->debut) }} à {{ $h($plage->fin) }}</span>
                        @if ($plage->titre)<span class="text-texte-doux">{{ $plage->titre }}</span>@endif
                    </div>

                    <div class="divide-y divide-ligne">
                        @foreach ($lignes as $l)
                            @if ($l['type'] === 'prise')
                                @php
                                    $r = $l['r'];
                                @endphp
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2" data-test="creneau-pris">
                                    <span class="tabular-nums text-texte-doux">{{ $h($r->debut) }} à {{ $h($r->fin) }}</span>
                                    <span class="min-w-0 flex-1 break-words">{{ $r->titre }}</span>
                                    @if ($r->pg_id === auth()->id())
                                        <flux:badge size="sm" color="zinc" data-test="ma-reservation">Ta réservation</flux:badge>
                                    @endif
                                </div>
                            @else
                                @php
                                    $t = $l['t'];
                                @endphp
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2" data-test="creneau-libre">
                                    <span class="tabular-nums text-texte-doux">{{ $h($t['debut']) }} à {{ $h($t['fin']) }}</span>
                                    <span class="min-w-0 flex-1 text-succes">Libre</span>
                                    <flux:button size="sm" wire:click="choisir({{ $plage->id }}, {{ $t['debut']->getTimestamp() }})" data-test="reserver-ici">Réserver</flux:button>
                                </div>
                            @endif
                        @endforeach
                        @if ($lignes->isEmpty())
                            <div class="py-2 text-texte-doux">Plus aucun créneau libre.</div>
                        @endif
                    </div>

                    @if ($plageChoisie === $plage->id)
                        <form id="formulaire-reservation" wire:submit="reserver" class="mt-3 flex flex-col gap-4 border-t border-ligne pt-4" data-test="formulaire-reservation">
                            <flux:heading>Réserver un créneau <x-info>Tout le monde voit le titre dans le calendrier, jamais ton nom ni ta description.</x-info></flux:heading>
                            @if ($departs === [])
                                <div class="text-texte-doux">Il n’y a plus de créneau libre dans cette plage.</div>
                            @else
                                <div class="flex flex-wrap gap-3">
                                    <div class="min-w-36 flex-1">
                                        <flux:select wire:model.live="depart" label="Début" data-test="champ-depart">
                                            @foreach ($departs as $d)
                                                <flux:select.option :value="(string) $d['debut']->getTimestamp()">{{ $h($d['debut']) }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                    </div>
                                    <div class="min-w-36 flex-1">
                                        <flux:select wire:model="minutes" label="Durée" data-test="champ-duree">
                                            @foreach ($dureesPossibles as $m)
                                                <flux:select.option :value="$m">{{ $m }} min</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                    </div>
                                </div>
                                <flux:input wire:model="titre" label="Titre" maxlength="120" required data-test="champ-titre" />
                                <flux:textarea wire:model="description" label="Description (facultative)" rows="3" maxlength="1000" data-test="champ-description" />
                                @if ($limiteParPersonne === 1)
                                    <flux:text>Un seul créneau par plage. Tu pourras déposer ton PDF ensuite, dans « Mes réservations ».</flux:text>
                                @else
                                    <flux:text>{{ $limiteParPersonne }} créneaux au plus par plage. Tu pourras déposer ton PDF ensuite, dans « Mes réservations ».</flux:text>
                                @endif
                                <div class="flex flex-wrap gap-2">
                                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" data-test="reserver">Réserver</flux:button>
                                    <flux:button type="button" variant="ghost" wire:click="fermer">Annuler</flux:button>
                                </div>
                            @endif
                        </form>
                    @endif
                </div>
            @endforeach
        </section>
    @endforeach
</div>
