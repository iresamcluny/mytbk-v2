@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Envois entre PG <x-info tuto="annuler-un-envoi-entre-pg" /></flux:heading>
        <flux:text class="texte-lu">
            Les PG s’envoient de l’argent sur le même compte. L’expéditeur ne peut pas annuler : en cas d’erreur, et si le destinataire est d’accord, c’est toi qui annules.
        </flux:text>
    </div>

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle" :heading="session('message')" data-test="message" />
    @endif
    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" data-test="erreur" />
    @endif

    @if (count($entites) > 1)
        <flux:select wire:model.live="entite" label="Quel compte ?" class="sm:max-w-80" data-test="entite">
            @foreach ($entites as $e)
                <flux:select.option :value="$e->value">Compte {{ $e->libelle() }}</flux:select.option>
            @endforeach
        </flux:select>
    @endif

    <section class="flex flex-col gap-3" data-test="envois">
        <flux:heading size="lg">Derniers envois du compte {{ $entiteChoisie->libelle() }} <x-info>« À vérifier » : l’expéditeur avait rechargé le même montant juste avant. Ça peut être de l’argent volé (carte bancaire) que l’on fait passer à un autre compte.</x-info></flux:heading>
        @forelse ($derniers as $d)
            @php($e = $d['envoi'])
            <div class="flex flex-col gap-2 rounded-lg border border-ligne p-3" wire:key="envoi-{{ $e->id }}" data-cadre data-test="envoi">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <p class="min-w-0 break-words">
                        <span class="font-medium">{{ $d['expediteur']?->nomAffiche() ?? 'PG inconnu' }}</span>
                        <span class="text-texte-doux">à</span>
                        <span class="font-medium">{{ $d['destinataire']?->nomAffiche() ?? 'PG inconnu' }}</span>
                    </p>
                    <span @class(['shrink-0 font-semibold tabular-nums', 'line-through text-texte-doux' => $e->estAnnule()])>{{ $m($e->montant_centimes) }}</span>
                </div>
                <p class="text-sm text-texte-doux">
                    {{ \App\Domaines\Amphis\Horloge::afficher($e->cree_le, 'd/m H:i') }}@if ($e->motif), « {{ $e->motif }} »@endif
                    @if ($e->a_verifier && ! $e->estAnnule())
                        <flux:badge size="sm" color="amber" icon="exclamation-triangle" data-test="a-verifier">À vérifier</flux:badge>
                    @endif
                    @if ($e->estAnnule())
                        <flux:badge size="sm">Annulé le {{ \App\Domaines\Amphis\Horloge::afficher($e->annule_le, 'd/m H:i') }} : {{ $e->motif_annulation }}</flux:badge>
                    @endif
                </p>
                @if ($e->signalementEnAttente())
                    <div class="flex flex-wrap items-center gap-2 text-sm" data-test="signalement">
                        <flux:badge size="sm" color="amber" icon="flag">Signalé</flux:badge>
                        <span class="min-w-0 flex-1 break-words">par {{ ($e->signale_par_pg_id === $e->expediteur_pg_id ? $d['expediteur'] : $d['destinataire'])?->nomAffiche() ?? 'un PG' }} : {{ $e->motif_signalement }}</span>
                        <flux:button size="sm" variant="ghost" wire:click="classer({{ $e->id }})" data-test="classer">Classer sans annuler</flux:button>
                    </div>
                @endif
                @unless ($e->estAnnule())
                    <div class="flex flex-wrap items-end gap-2">
                        <div class="min-w-48 flex-1"><flux:input size="sm" wire:model="motifs.{{ $e->id }}" placeholder="Pourquoi annuler ?" aria-label="Pourquoi annuler ?" maxlength="{{ $motifMax }}" data-test="motif-annulation" /></div>
                        <flux:button size="sm" wire:click="annuler({{ $e->id }})" wire:confirm="Annuler cet envoi ? Le destinataire sera débité de {{ $m($e->montant_centimes) }} et l’expéditeur recrédité." data-test="annuler">Annuler l’envoi</flux:button>
                    </div>
                @endunless
            </div>
        @empty
            <flux:text>Aucun envoi pour l’instant.</flux:text>
        @endforelse
    </section>
</div>
