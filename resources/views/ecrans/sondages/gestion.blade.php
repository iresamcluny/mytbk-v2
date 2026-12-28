<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <x-bouton-retour class="self-start max-lg:hidden" />
            <flux:heading size="xl">Gérer les sondages <x-info tuto="gerer-un-sondage" /></flux:heading>
        </div>
        @if ($peutCreer)
            <flux:button variant="primary" icon="plus" :href="route('sondages.nouveau')" wire:navigate data-test="nouveau">Nouveau sondage</flux:button>
        @endif
    </div>

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle" :heading="session('message')" data-test="message" />
    @endif
    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" role="status" data-test="erreur" />
    @endif

    @if ($peutPublier)
        <section class="bloc" data-test="a-valider">
            <flux:heading>À valider</flux:heading>
            <div class="divide-y divide-ligne">
                @forelse ($aValider as $s)
                    <a href="{{ route('sondages.gerer', $s) }}" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3 hover:bg-surface-2" wire:navigate wire:key="a-valider-{{ $s->id }}" data-test="sondage-a-valider">
                        <span class="min-w-0 flex-1 break-words">{{ $s->titre }}</span>
                        <span class="flex flex-wrap items-center gap-2 text-sm text-texte-doux">
                            @if ($s->obligatoire)
                                <flux:badge size="sm" color="amber">Obligatoire</flux:badge>
                            @endif
                            proposé par {{ $s->createur->nomAffiche() }}
                        </span>
                    </a>
                @empty
                    <div class="py-3 text-sm text-texte-doux">Aucun sondage n’attend ta validation.</div>
                @endforelse
            </div>
        </section>
    @endif

    @if ($peutCreer)
        <section class="bloc" data-test="mes-sondages">
            <flux:heading>Mes brouillons et propositions</flux:heading>
            <div class="divide-y divide-ligne">
                @forelse ($mesBrouillons as $s)
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3" wire:key="brouillon-{{ $s->id }}" data-test="brouillon">
                        <a href="{{ $s->statut->modifiable() ? route('sondages.modifier', $s) : route('sondages.gerer', $s) }}" class="min-w-0 flex-1 break-words hover:underline" wire:navigate>{{ $s->titre }}</a>
                        <flux:badge size="sm" :color="$s->statut === \App\Domaines\Sondages\StatutSondage::Refuse ? 'red' : 'zinc'">{{ $s->statut->libelle() }}</flux:badge>
                        @if ($s->statut === \App\Domaines\Sondages\StatutSondage::Propose)
                            <flux:button size="sm" wire:click="reprendre({{ $s->id }})" data-test="reprendre">Reprendre</flux:button>
                        @else
                            <flux:button size="sm" variant="ghost" wire:click="supprimer({{ $s->id }})" wire:confirm="Supprimer ce brouillon ?" data-test="supprimer">Supprimer</flux:button>
                        @endif
                    </div>
                @empty
                    <div class="py-3 text-sm text-texte-doux">Aucun brouillon. Écris ton premier sondage avec « Nouveau sondage ».</div>
                @endforelse
            </div>
        </section>
    @endif

    <section class="bloc" data-test="en-cours">
        <flux:heading>En cours</flux:heading>
        <div class="divide-y divide-ligne">
            @forelse ($enCours as $s)
                <a href="{{ route('sondages.gerer', $s) }}" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3 hover:bg-surface-2" wire:navigate wire:key="en-cours-{{ $s->id }}">
                    <span class="min-w-0 flex-1 break-words">{{ $s->titre }}</span>
                    <span class="text-sm text-texte-doux">clôture le {{ $s->afficherDate($s->cloture_le) }}</span>
                </a>
            @empty
                <div class="py-3 text-sm text-texte-doux">Aucun sondage en cours.</div>
            @endforelse
        </div>
    </section>

    <section class="bloc" data-test="termines">
        <flux:heading>Terminés et annulés</flux:heading>
        <div class="divide-y divide-ligne">
            @forelse ($termines as $s)
                <a href="{{ route('sondages.gerer', $s) }}" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3 hover:bg-surface-2" wire:navigate wire:key="termine-{{ $s->id }}">
                    <span class="min-w-0 flex-1 break-words">{{ $s->titre }}</span>
                    <span class="text-sm text-texte-doux">{{ $s->statut === \App\Domaines\Sondages\StatutSondage::Annule ? 'annulé' : 'clos le '.$s->afficherDate($s->cloture_le) }}</span>
                </a>
            @empty
                <div class="py-3 text-sm text-texte-doux">Aucun sondage terminé.</div>
            @endforelse
        </div>
    </section>
</div>
