<div class="flex flex-col gap-6">
    <flux:heading size="xl">Salut {{ $pg->prenom }} !</flux:heading>

    @if ($pg->etat === \App\Domaines\Annuaire\EtatCompte::Bloque)
        <flux:callout variant="danger" icon="lock-closed" heading="Ton compte est ZK (bloqué)">
            <flux:callout.text>{{ $pg->motif_etat }} — tu peux encore recharger. Pour le débloquer, vois le trésorier ou l’I-Resam.</flux:callout.text>
        </flux:callout>
    @endif

    <div class="grid gap-4 md:grid-cols-2">
        @foreach ($comptes as $compte)
            <flux:card data-test="compte-{{ $compte['entite']->value }}">
                <div class="flex items-center justify-between gap-2">
                    <flux:subheading>Compte {{ $compte['entite']->value }} · {{ $compte['entite']->libelle() }}</flux:subheading>
                    @if ($compte['absence'])
                        <flux:badge color="amber" icon="pause-circle" size="sm">Mode absence</flux:badge>
                    @endif
                </div>

                @if ($compte['solde'] === null)
                    <flux:text class="mt-2">Tu n’as pas de compte {{ $compte['entite']->libelle() }}. Pour en ouvrir un, contacte l’I-Resam.</flux:text>
                @else
                    <p @class([
                        'mt-2 text-4xl font-semibold tabular-nums',
                        'text-red-600 dark:text-red-400' => $compte['solde'] < 0,
                    ])>{{ \App\Domaines\Argent\Montant::formater($compte['solde']) }}</p>

                    <flux:text class="mt-1 tabular-nums" data-test="consomme-{{ $compte['entite']->value }}">
                        Consommé depuis la refonte : {{ \App\Domaines\Argent\Montant::formater($compte['consomme']['centimes']) }} · {{ \App\Domaines\Argent\TotalConsomme::formaterLitres($compte['consomme']['centilitres']) }}
                    </flux:text>

                    @if ($compte['absence'])
                        <flux:text class="mt-1">Tes débits sont bloqués. <flux:link :href="route('settings.compte')" wire:navigate>Débloquer</flux:link></flux:text>
                    @endif

                    <flux:separator class="my-4" />

                    @if ($compte['derniers']->isEmpty())
                        <flux:text>Aucun mouvement pour l’instant.</flux:text>
                    @else
                        <ul class="divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                            @foreach ($compte['derniers'] as $m)
                                <li class="flex justify-between gap-3 py-2">
                                    <span class="min-w-0 truncate">{{ $m->effectue_le->format('d/m H:i') }} · {{ $m->type->libelle() }}@if($m->motif) · {{ $m->motif }}@endif</span>
                                    <span class="shrink-0 tabular-nums">{{ \App\Domaines\Argent\Montant::formater($m->montant_centimes) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @endif
            </flux:card>
        @endforeach
    </div>

    @if ($exances)
        <flux:card data-test="exances">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <flux:heading>Exances</flux:heading>
                <flux:text>
                    @if ($exances['restantes'] === 0)
                        Plus aucune exance.
                    @else
                        Plus que <strong class="tabular-nums">{{ $exances['restantes'] }}</strong> exance{{ $exances['restantes'] > 1 ? 's' : '' }} sur {{ $exances['total'] }}
                    @endif
                </flux:text>
            </div>
            <flux:text class="mt-1">Du {{ $exances['debut']->translatedFormat('j F Y') }} au {{ $exances['fin']->translatedFormat('j F Y') }}.</flux:text>

            <div class="mt-4 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($exances['mois'] as $nomMois => $jours)
                    <div>
                        <flux:subheading class="mb-2 first-letter:uppercase">{{ $nomMois }}</flux:subheading>
                        <div class="grid grid-cols-7 gap-1 text-center text-xs">
                            {{-- Décalage pour que le premier jour tombe sous le bon jour de la semaine (lundi en premier). --}}
                            @for ($i = 1; $i < $jours[0]['date']->dayOfWeekIso; $i++)
                                <span></span>
                            @endfor
                            @foreach ($jours as $jour)
                                <span title="{{ $jour['date']->translatedFormat('l j F') }} : exance {{ $jour['numero'] }}" @class([
                                    'rounded-md border py-1 tabular-nums',
                                    'border-zinc-200 text-zinc-400 line-through dark:border-zinc-700 dark:text-zinc-500' => $jour['etat'] === 'passee',
                                    'border-zinc-800 bg-zinc-800 font-semibold text-white dark:border-white dark:bg-white dark:text-zinc-900' => $jour['etat'] === 'aujourdhui',
                                    'border-zinc-200 dark:border-zinc-700' => $jour['etat'] === 'a_venir',
                                ]) @if ($jour['etat'] === 'aujourdhui') data-test="exance-du-jour" @endif>{{ $jour['numero'] }}</span>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </flux:card>
    @endif

    @if ($roles->isNotEmpty())
        <flux:card>
            <flux:heading>Mode service</flux:heading>
            <flux:text class="mb-4">Les outils de tes rôles. Retour automatique au mode PG après une période d’inactivité.</flux:text>
            <form method="POST" action="{{ route('mode.service') }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <flux:select name="membre_role_id" label="Rôle" class="max-w-xs">
                    @foreach ($roles as $appartenance)
                        <option value="{{ $appartenance->id }}">{{ $appartenance->role->nom }} ({{ $appartenance->niveau->nom }})</option>
                    @endforeach
                </flux:select>
                <flux:button type="submit" variant="primary">Passer en mode service</flux:button>
            </form>
        </flux:card>
    @endif
</div>
