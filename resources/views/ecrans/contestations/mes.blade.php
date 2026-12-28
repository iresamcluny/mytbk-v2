@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="self-start max-lg:hidden" />
        <flux:heading size="xl">Mes buquages <x-info tuto="verifier-mes-buquages" /></flux:heading>
        <flux:text>Un montant qui ne va pas ? Dis pourquoi : le trésorier répond sous quelques jours et tu es prévenu sur l’accueil de MyTBK.</flux:text>
    </div>

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle" :heading="session('message')" data-test="message" />
    @endif
    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" data-test="erreur" />
    @endif

    <flux:card class="flex flex-col gap-3">
        <flux:heading size="lg">Tes derniers buquages</flux:heading>
        <div class="divide-y divide-ligne" data-test="contestables">
            @forelse ($contestables as $b)
                @php($cle = $b->entite->value.'-'.$b->id)
                <div class="flex flex-col gap-2 py-3" wire:key="buquage-{{ $cle }}" data-test="contestable">
                    <div class="flex items-start gap-3 text-sm">
                        <span class="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-2">
                            <x-pastille-compte :entite="$b->entite" :libelle="$nomsDesBars[$b->pians_id] ?? null" />
                            <span class="text-texte-doux" data-test="quoi">{{ $b->motif ?: ($details[$cle] ?? $b->type->libelle()) }}</span>
                            <span class="text-xs text-texte-doux">{{ \App\Domaines\Amphis\Horloge::afficher($b->effectue_le, 'd/m H:i') }}</span>
                        </span>
                        <span class="shrink-0 tabular-nums">{{ $m($b->montant_centimes) }}</span>
                    </div>
                    <div class="flex flex-wrap items-end gap-2">
                        <div class="min-w-48 flex-1"><flux:input size="sm" wire:model="motifs.{{ $cle }}" placeholder="Pourquoi tu contestes ?" aria-label="Pourquoi tu contestes ?" maxlength="300" /></div>
                        <flux:button size="sm" wire:click="contester('{{ $b->entite->value }}', {{ $b->id }})" data-test="contester">Contester</flux:button>
                    </div>
                </div>
            @empty
                <div class="py-4 text-sm text-texte-doux">Aucun buquage récent à contester.</div>
            @endforelse
        </div>
        @if ($ilEnReste)
            <div><flux:button size="sm" variant="ghost" class="-ms-2" wire:click="voirPlus" data-test="voir-plus">Voir plus</flux:button></div>
        @endif
    </flux:card>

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
