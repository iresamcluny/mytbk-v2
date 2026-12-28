@php($s = $sondage)
@php($statut = \App\Domaines\Sondages\StatutSondage::class)
<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-2">
        <x-bouton-retour class="self-start max-lg:hidden" />
        <flux:heading size="xl" class="break-words">{{ $s->titre }}</flux:heading>
        <div class="flex flex-wrap items-center gap-2 text-sm text-texte-doux">
            <flux:badge size="sm" :color="match ($s->statut) { $statut::Publie => 'green', $statut::Refuse, $statut::Annule => 'red', default => 'zinc' }" data-test="statut">{{ $s->statut->libelle() }}{{ $s->estClos() ? ' (clos)' : '' }}</flux:badge>
            <span>par {{ $s->createur->nomAffiche() }}</span>
        </div>
    </div>

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle" :heading="session('message')" data-test="message" />
    @endif
    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" role="status" data-test="erreur" />
    @endif

    <section class="bloc" data-test="resume">
        <flux:heading>Le sondage</flux:heading>
        @if ($s->description)
            <flux:text class="whitespace-pre-line break-words">{{ $s->description }}</flux:text>
        @endif
        <ul class="texte-lu">
            @foreach ($choix as $c)
                <li class="break-words">{{ $c->libelle }}</li>
            @endforeach
        </ul>
        <dl class="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-[12rem_1fr]">
            <dt class="text-texte-doux">Réponses</dt><dd>{{ match ($s->format->value) { 'texte' => 'Texte court', 'paragraphe' => 'Paragraphe', 'nombre' => 'Nombre', 'date' => 'Date', default => ($s->choix_multiple ? 'Plusieurs choix possibles' : 'Un seul choix').($s->autre_possible ? ', avec « Autre »' : '') } }}{{ $s->facultatif ? ' (facultative)' : '' }}</dd>
            <dt class="text-texte-doux">Vote</dt><dd>{{ $s->anonyme ? 'Anonyme' : 'Public'.($s->vote_modifiable ? ', modifiable jusqu’à la clôture' : '') }}</dd>
            <dt class="text-texte-doux">Résultats</dt><dd>{{ $s->resultats_en_direct ? 'En direct, après son vote' : 'À la clôture' }}</dd>
            <dt class="text-texte-doux">Clôture</dt><dd>{{ $s->afficherDate($s->cloture_le) }}{{ $s->cloture_anticipee_le ? ' (clôturé plus tôt : '.$s->motif_decision.')' : '' }}</dd>
            <dt class="text-texte-doux">Obligatoire</dt><dd>{{ $s->obligatoire ? 'Oui' : 'Non' }}</dd>
            <dt class="text-texte-doux">Public visé</dt><dd class="break-words">{{ $cibles }}</dd>
        </dl>
    </section>

    @if ($s->statut === $statut::Refuse)
        <flux:callout variant="warning" icon="exclamation-triangle" heading="Refusé" data-test="refuse">
            <flux:callout.text>{{ $s->motif_decision }}</flux:callout.text>
        </flux:callout>
    @endif
    @if ($s->statut === $statut::Annule)
        <flux:callout variant="warning" icon="exclamation-triangle" heading="Annulé" data-test="annule">
            <flux:callout.text>{{ $s->motif_decision }}</flux:callout.text>
        </flux:callout>
    @endif

    {{-- Le créateur : corriger, reprendre, supprimer. --}}
    @if ($estCreateur && $s->statut->modifiable())
        <div class="flex flex-wrap gap-2">
            <flux:button variant="primary" :href="route('sondages.modifier', $s)" wire:navigate data-test="modifier">Corriger et proposer</flux:button>
        </div>
    @endif
    @if ($estCreateur && $s->statut === $statut::Propose)
        <div>
            <flux:button wire:click="reprendre" data-test="reprendre">Reprendre mon sondage</flux:button>
        </div>
    @endif

    {{-- Ceux qui publient : valider ou refuser. --}}
    @if ($peutPublier && $s->statut === $statut::Propose)
        <section class="bloc" data-test="validation">
            <flux:heading>Valider</flux:heading>
            @if ($s->obligatoire)
                <flux:callout variant="warning" icon="lock-closed" heading="Sondage obligatoire">
                    <flux:callout.text>{{ (int) \App\Domaines\Reglages\Reglages::valeur('sondages.blocage_avant_cloture_minutes') }} minutes avant la clôture, les PG visés qui n’ont pas voté ne pourront plus consommer dans les locaux jusqu’à ce qu’ils votent. Ton accord est noté dans l’historique.</flux:callout.text>
                </flux:callout>
                <flux:checkbox wire:model="obligationAcceptee" label="J’accepte que ce sondage bloque la conso de ceux qui n’ont pas voté" data-test="accepte-obligation" />
            @endif
            <div>
                <flux:button variant="primary" wire:click="publier" wire:loading.attr="disabled" data-test="publier">Publier</flux:button>
            </div>
            <flux:separator />
            <flux:input wire:model="raisonRefus" label="Raison du refus (le créateur la verra)" maxlength="300" data-test="raison-refus" />
            <div>
                <flux:button wire:click="refuser" wire:loading.attr="disabled" data-test="refuser">Refuser</flux:button>
            </div>
        </section>
    @endif

    @if ($participation)
        <section class="bloc" data-test="participation">
            <flux:heading>Participation</flux:heading>
            <flux:text class="tabular-nums">{{ $participation['votants'] }} votant{{ $participation['votants'] > 1 ? 's' : '' }} sur {{ $participation['vises'] }} PG visés ({{ $participation['pourcentage'] }} %).
                @if ($participation['hors_delai'] > 0) {{ $participation['hors_delai'] }} vote{{ $participation['hors_delai'] > 1 ? 's' : '' }} après la clôture (non compté{{ $participation['hors_delai'] > 1 ? 's' : '' }}). @endif
                @if ($participation['dispenses'] > 0) {{ $participation['dispenses'] }} dispensé{{ $participation['dispenses'] > 1 ? 's' : '' }}. @endif
            </flux:text>
            <div class="flex flex-wrap gap-2">
                @if ($peutResultats)
                    <a href="{{ route('sondages.voir', $s) }}" class="lien-action" wire:navigate data-test="voir-resultats">Voir les résultats <flux:icon.chevron-right class="size-4" /></a>
                    <a href="{{ route('sondages.export', $s) }}" class="lien-action" data-test="export">Résultats en CSV <flux:icon.chevron-right class="size-4" /></a>
                    @if (! $s->anonyme)
                        <a href="{{ route('sondages.export', [$s, 'detail' => 1]) }}" class="lien-action" data-test="export-detail">Qui a voté quoi en CSV <flux:icon.chevron-right class="size-4" /></a>
                    @endif
                @else
                    <flux:text>Les résultats sont cachés jusqu’à la clôture, le {{ $s->afficherDate($s->cloture_le) }}.</flux:text>
                @endif
            </div>
        </section>
    @endif

    {{-- Ceux qui publient : clôturer plus tôt, annuler. --}}
    @if ($peutPublier && $s->estPublie())
        <section class="bloc" data-test="actions">
            <flux:heading>Clôturer ou annuler <x-info>Une fois publié, le contenu ne change plus. Clôturer plus tôt fige les résultats maintenant ; annuler retire le sondage des PG et lève le blocage, les votes restent dans l’historique.</x-info></flux:heading>
            @if ($s->estOuvert())
                <flux:input wire:model="raisonCloture" label="Raison de la clôture anticipée" maxlength="300" data-test="raison-cloture" />
                <div>
                    <flux:button wire:click="cloturer" wire:confirm="Clôturer ce sondage maintenant ? Les résultats seront figés." data-test="cloturer">Clôturer maintenant</flux:button>
                </div>
            @endif
            <flux:input wire:model="raisonAnnulation" label="Raison de l’annulation" maxlength="300" data-test="raison-annulation" />
            <div>
                <flux:button variant="danger" wire:click="annuler" wire:confirm="Annuler ce sondage ? Les PG ne le verront plus." data-test="annuler">Annuler le sondage</flux:button>
            </div>
        </section>
    @endif

    {{-- Vote obligatoire : les dispenses (stage, mobilité…). --}}
    @if ($peutPublier && $s->estPublie() && $s->obligatoire)
        <section class="bloc" data-test="dispenses">
            <flux:heading>Dispenses <x-info>Un PG dispensé (stage, mobilité…) n’est pas bloqué par ce sondage. Tu peux retirer la dispense : il redevient concerné.</x-info></flux:heading>
            @if ($dispenses->isNotEmpty())
                <div class="divide-y divide-ligne">
                    @foreach ($dispenses as $d)
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2 text-sm" wire:key="dispense-{{ $d->id }}" data-test="dispense">
                            <span class="min-w-0 flex-1 break-words">{{ $d->pg->nomAffiche() }}@if ($d->motif), {{ $d->motif }}@endif</span>
                            <flux:button size="sm" variant="ghost" wire:click="retirerLaDispense({{ $d->pg_id }})" data-test="retirer-dispense">Retirer</flux:button>
                        </div>
                    @endforeach
                </div>
            @endif

            <flux:heading size="lg">Pas encore voté</flux:heading>
            <flux:input wire:model.live.debounce.300ms="recherche" placeholder="Chercher un PG" icon="magnifying-glass" aria-label="Chercher un PG" />
            <div class="divide-y divide-ligne" data-test="non-votants">
                @forelse ($nonVotants as $p)
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2 py-2 text-sm" wire:key="non-votant-{{ $p->id }}" data-test="non-votant">
                        <span class="min-w-[min(10rem,100%)] flex-1 break-words">{{ $p->nomAffiche() }}</span>
                        <div class="min-w-[min(10rem,100%)] flex-1 sm:w-48 sm:flex-none"><flux:input size="sm" wire:model="motifs.{{ $p->id }}" placeholder="Motif (stage…)" maxlength="200" aria-label="Motif de la dispense" /></div>
                        <flux:button size="sm" wire:click="dispenser({{ $p->id }})" data-test="dispenser">Dispenser</flux:button>
                    </div>
                @empty
                    <div class="py-2 text-sm text-texte-doux">Tout le monde a voté ou est dispensé.</div>
                @endforelse
            </div>
        </section>
    @endif
</div>
