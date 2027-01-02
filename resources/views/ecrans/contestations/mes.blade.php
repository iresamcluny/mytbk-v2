@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="self-start max-lg:hidden" />
        <flux:heading size="xl">Mes buquages <x-info tuto="verifier-mes-buquages" /></flux:heading>
        <flux:text>Tout ce qui a bougé sur tes comptes : buquages, recharges, envois. Un montant qui ne va pas ? Dis pourquoi : le trésorier répond sous quelques jours et tu es prévenu sur l’accueil de MyTBK.</flux:text>
    </div>

    <x-message-action :$erreur />

    <flux:card class="flex flex-col gap-3">
        <flux:heading size="lg">Tes mouvements</flux:heading>
        <div class="divide-y divide-ligne" data-test="contestables">
            @forelse ($mouvements as $b)
                @php($cle = $b->entite->value.'-'.$b->id)
                <div class="flex flex-col gap-2 py-3" wire:key="buquage-{{ $cle }}" data-test="{{ isset($contestables[$cle]) ? 'contestable' : 'mouvement' }}">
                    <div class="flex items-start gap-3 text-sm">
                        <span class="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-2">
                            <x-pastille-compte :entite="$b->entite" :libelle="$nomsDesBars[$b->pians_id] ?? null" />
                            <span class="text-texte-doux" data-test="quoi">{{ \App\Domaines\Annuaire\Fams156::phrase($libellesEnvois[$cle] ?? ($b->motif ?: ($details[$cle] ?? $b->type->libelle()))) }}</span>
                            <span class="text-xs text-texte-doux">{{ \App\Domaines\Amphis\Horloge::afficher($b->effectue_le, 'd/m/Y H:i') }}</span>
                            @if (isset($annules[$cle]))
                                <span class="text-xs font-medium" data-test="annule">Annulé</span>
                            @endif
                        </span>
                        <span class="shrink-0 tabular-nums">{{ $b->montant_centimes > 0 ? '+' : '' }}{{ $m($b->montant_centimes) }}</span>
                    </div>
                    @if (isset($contestables[$cle]))
                        <div class="flex flex-wrap items-end gap-2">
                            <div class="min-w-48 flex-1"><flux:input size="sm" wire:model="motifs.{{ $cle }}" placeholder="Pourquoi tu contestes ?" aria-label="Pourquoi tu contestes ?" maxlength="300" /></div>
                            <flux:button size="sm" wire:click="contester('{{ $b->entite->value }}', {{ $b->id }})" data-test="contester">Contester</flux:button>
                        </div>
                    @endif
                </div>
            @empty
                <div class="py-4 text-sm text-texte-doux">Aucun mouvement pour l’instant.</div>
            @endforelse
        </div>
        @if ($ilEnReste)
            <div><flux:button size="sm" variant="ghost" class="-ms-2" wire:click="voirPlus" data-test="voir-plus">Voir plus</flux:button></div>
        @endif
    </flux:card>

    @if ($anciens->isNotEmpty())
        <flux:card class="flex flex-col gap-3">
            <flux:heading size="lg">Avant la nouvelle version</flux:heading>
            <flux:text>Tes buquages de l’ancien Buqueur, pour mémoire. Ils sont déjà compris dans ton solde repris.</flux:text>
            <x-anciens-buquages :$anciens :$nomsDesBars />
            @if ($ilResteDesAnciens)
                <div><flux:button size="sm" variant="ghost" class="-ms-2" wire:click="voirPlusAnciens" data-test="voir-plus-anciens">Voir plus</flux:button></div>
            @endif
        </flux:card>
    @endif

    <flux:card class="flex flex-col gap-3">
        <flux:heading size="lg">Tes contestations</flux:heading>
        <div class="divide-y divide-ligne" data-test="mes-contestations">
            @forelse ($mesContestations as $c)
                <div class="flex flex-col gap-1 py-3 text-sm" wire:key="contestation-{{ $c->id }}" data-test="contestation">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="tabular-nums">{{ $m($c->montant_centimes) }}</span>
                        <flux:badge size="sm" :color="match ($c->statut->value) { 'acceptee' => 'green', 'refusee' => 'red', default => 'zinc' }">{{ $c->statut->libelle() }}</flux:badge>
                        @if ($c->enRetard())
                            <span class="text-alerte">réponse en retard</span>
                        @endif
                        @if ($c->statut === \App\Domaines\Contestations\StatutContestation::Ouverte && $c->demandeur_pg_id === auth()->id())
                            <flux:button size="xs" variant="ghost" class="ml-auto" wire:click="retirer({{ $c->id }})" data-test="retirer">Retirer</flux:button>
                        @endif
                    </div>
                    <div class="text-texte-doux">{{ $c->description ?: 'Buquage' }}, « {{ $c->motif }} »</div>
                    @if ($c->reponse)
                        <div data-test="reponse">Réponse du trésorier : {{ $c->reponse }}</div>
                    @elseif ($c->statut === \App\Domaines\Contestations\StatutContestation::Acceptee)
                        <div>Le buquage a été annulé.</div>
                    @elseif ($c->statut === \App\Domaines\Contestations\StatutContestation::Ouverte)
                        <div class="text-texte-doux">Réponse attendue avant le {{ \App\Domaines\Amphis\Horloge::afficher($c->echeance_le, 'd/m/Y') }}.</div>
                    @endif
                </div>
            @empty
                <div class="py-4 text-sm text-texte-doux">Tu n’as rien contesté.</div>
            @endforelse
        </div>
    </flux:card>
</div>
