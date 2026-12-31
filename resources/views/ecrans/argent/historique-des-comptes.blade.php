@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Historique du compte {{ $entiteChoisie->libelle() }} <x-info>Les lignes les plus récentes d’abord. « Annuler » remet le compte comme avant, avec un motif. Rien n’est effacé : l’annulation s’ajoute à l’historique.</x-info></flux:heading>
    </div>

    <x-message-action :$erreur />

    <div class="grid gap-3 sm:grid-cols-2 lg:max-w-160">
        @if (count($entites) > 1)
            <flux:select wire:model.live="entite" label="Quel compte ?" data-test="entite">
                @foreach ($entites as $e)
                    <flux:select.option :value="$e->value">Compte {{ $e->libelle() }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif
        <flux:select wire:model.live="bar" label="Bar ou service" data-test="bar">
            <flux:select.option value="">Tous</flux:select.option>
            @foreach ($bars as $b)
                <flux:select.option :value="$b->id">{{ $b->nom }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    @if ($pgChoisi)
        <div class="flex items-center justify-between gap-3 rounded-lg border border-ligne p-3" data-test="pg-choisi">
            <span class="min-w-0 break-words">
                <span class="font-medium">{{ $pgChoisi->nomAffiche() }}</span>
                @if ($solde !== null)
                    <span @class(['ml-1 tabular-nums', 'text-danger' => $solde < 0, 'text-texte-doux' => $solde >= 0])>solde {{ $m($solde) }}</span>
                @else
                    <span class="ml-1 text-danger">pas de compte {{ $entiteChoisie->libelle() }}</span>
                @endif
                <span class="text-texte-doux">{{ $pgChoisi->libelleEtat($entiteChoisie) }}</span>
            </span>
            <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="oublierPg">Tous les PG</flux:button>
        </div>
    @else
        <div class="flex flex-col gap-2 sm:max-w-160">
            <flux:input wire:model.live.debounce.300ms="recherche" label="Un PG en particulier" placeholder="Buque, fam’s, nom…" icon="magnifying-glass" data-test="recherche" />
            @foreach ($resultats as $r)
                <button type="button" wire:click="choisirPg({{ $r->id }})" wire:key="pg-{{ $r->id }}" class="appui rounded-lg border border-ligne p-2 text-left hover:bg-surface-2">{{ $r->nomAffiche() }}</button>
            @endforeach
            <x-personne-de-trouve :$resultats :$recherche />
        </div>
    @endif

    <section class="flex flex-col gap-3" data-test="lignes">
        @forelse ($lignes as $l)
            @php($mv = $l['mouvement'])
            <div class="flex flex-col gap-2 rounded-lg border border-ligne p-3" wire:key="mv-{{ $mv->entite->value }}-{{ $mv->id }}" data-cadre data-test="ligne">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <p class="min-w-0 break-words">
                        @unless ($pgChoisi)<span class="font-medium">{{ $l['pg']?->nomAffiche() ?? 'PG inconnu' }}</span>, @endunless
                        {{ $mv->type->libelle() }}{{ $l['bar'] ? ' ('.$l['bar']->nom.')' : '' }}
                    </p>
                    <span @class(['shrink-0 font-semibold tabular-nums', 'line-through text-texte-doux' => $l['annule'], 'text-succes' => ! $l['annule'] && $mv->montant_centimes > 0])>{{ $mv->montant_centimes > 0 ? '+' : '' }}{{ $m($mv->montant_centimes) }}</span>
                </div>
                <p class="break-words text-sm text-texte-doux">
                    {{ \App\Domaines\Amphis\Horloge::afficher($mv->effectue_le, 'd/m/Y H:i') }}@if ($mv->motif), {{ $mv->motif }}@endif@if ($l['auteur']), saisi par {{ $l['auteur']->nomAffiche() }}@endif
                    @if ($l['annule'])<flux:badge size="sm">Annulé</flux:badge>@endif
                </p>
                @if ($aAnnuler === $mv->id)
                    <div class="flex flex-wrap items-end gap-2">
                        <div class="min-w-[min(12rem,100%)] flex-1"><flux:input size="sm" wire:model="motif" placeholder="Pourquoi annuler ?" maxlength="{{ $motifMax }}" data-test="motif-annulation" /></div>
                        <flux:button size="sm" variant="primary" wire:click="annuler" wire:loading.attr="disabled" data-test="confirmer">Annuler la ligne</flux:button>
                        <flux:button size="sm" variant="ghost" wire:click="renoncer">Fermer</flux:button>
                    </div>
                @elseif ($l['empechement'] === null)
                    <div><flux:button size="sm" wire:click="preparer({{ $mv->id }})" data-test="annuler">Annuler</flux:button></div>
                @elseif (! $l['annule'] && $mv->type !== \App\Domaines\Argent\TypeMouvement::Annulation)
                    <p class="text-sm text-texte-doux">{{ $l['empechement'] }}</p>
                @endif
            </div>
        @empty
            <flux:text>Aucune ligne.</flux:text>
        @endforelse
        @if ($peutVoirPlus)
            <div><flux:button wire:click="voirPlus">Voir plus</flux:button></div>
        @endif
    </section>

    @if ($anciens->isNotEmpty())
        <section class="flex flex-col gap-2" data-test="anciens">
            <flux:heading size="lg">Avant la nouvelle version</flux:heading>
            <flux:text>Les lignes les plus récentes de l’ancien Buqueur. Elles ne s’annulent pas.</flux:text>
            <x-anciens-buquages :$anciens :nomsDesBars="$bars->pluck('nom', 'id')" />
        </section>
    @endif
</div>
