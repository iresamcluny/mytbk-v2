@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour :repli="route('service.tableau')" class="max-lg:hidden" />
        <flux:heading size="xl">Contestations</flux:heading>
        <flux:text>Accepter annule le buquage par une contre-écriture. Refuser demande une réponse que le PG lira. Un refus se rouvre.</flux:text>
    </div>

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle" :heading="session('message')" data-test="message" />
    @endif
    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" data-test="erreur" />
    @endif

    @foreach ($parEntite as $bloc)
        <flux:card class="flex flex-col gap-3" data-test="entite-{{ $bloc['entite']->value }}">
            <flux:heading size="lg">Compte {{ $bloc['entite']->libelle() }} · {{ $bloc['ouvertes']->count() }} à traiter ({{ $bloc['ouvertes']->filter->enRetard()->count() }} en retard)</flux:heading>

            <div class="divide-y divide-ligne">
                @forelse ($bloc['ouvertes'] as $c)
                    <div class="flex flex-col gap-2 py-3 text-sm" wire:key="ouverte-{{ $c->id }}" data-test="a-traiter">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-medium tabular-nums">{{ $m($c->montant_centimes) }}</span>
                            <span>{{ $c->compte->nomAffiche() }}</span>
                            @if ($c->enRetard())<flux:badge size="sm" color="red" data-test="en-retard">En retard</flux:badge>@endif
                            <span class="ml-auto text-texte-doux">avant le {{ $c->echeance_le->format('d/m/Y') }}</span>
                        </div>
                        <div class="text-texte-doux">
                            {{ $c->description }}{{ $c->pians ? ' · '.$c->pians->nom : '' }}{{ $c->operateur ? ' · saisi par '.$c->operateur->nomAffiche() : '' }}
                            · demandé par {{ $c->demandeur->nomAffiche() }}{{ $c->demandeur_pg_id !== $c->pg_id ? ' (zident du service)' : '' }}
                        </div>
                        <div>« {{ $c->motif }} »</div>
                        <div class="flex flex-wrap items-end gap-2">
                            <div class="min-w-48 flex-1"><flux:input size="sm" wire:model="reponses.{{ $c->id }}" placeholder="Réponse (obligatoire pour refuser)" maxlength="500" /></div>
                            <flux:button size="sm" variant="primary" wire:click="accepter({{ $c->id }})" wire:confirm="Annuler ce buquage ?" data-test="accepter">Accepter</flux:button>
                            <flux:button size="sm" wire:click="refuser({{ $c->id }})" data-test="refuser">Refuser</flux:button>
                        </div>
                    </div>
                @empty
                    <div class="py-4 text-sm text-texte-doux">Aucune contestation en attente.</div>
                @endforelse
            </div>

            @if ($bloc['traitees']->isNotEmpty())
                <flux:heading>Déjà traitées</flux:heading>
                <div class="divide-y divide-ligne text-sm">
                    @foreach ($bloc['traitees'] as $c)
                        <div class="flex flex-wrap items-center gap-2 py-2" wire:key="traitee-{{ $c->id }}">
                            <span class="tabular-nums">{{ $m($c->montant_centimes) }}</span>
                            <span class="min-w-0 flex-1 truncate">{{ $c->compte->nomAffiche() }} · {{ $c->statut->libelle() }} le {{ $c->traitee_le?->format('d/m') }}{{ $c->reponse ? ' · '.$c->reponse : '' }}</span>
                            @if ($c->statut === \App\Domaines\Contestations\StatutContestation::Refusee)
                                <flux:button size="xs" variant="ghost" wire:click="rouvrir({{ $c->id }})" data-test="rouvrir">Rouvrir</flux:button>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </flux:card>
    @endforeach
</div>
