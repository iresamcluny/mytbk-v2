@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Liste de buquage pour {{ $bar->nom }} <x-info tuto="envoyer-une-liste-de-buquage">Prépare la liste (cotisation, soirée, pulls…). Les harpag’s la vérifient puis la buquent ; tu vois ici ce qu’ils en font.</x-info></flux:heading>
    </div>

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle" :heading="session('message')" data-test="message" />
    @endif
    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" data-test="erreur" />
    @endif

    <flux:card class="flex flex-col gap-4" data-test="nouvelle-liste">
        <div class="grid gap-3 sm:grid-cols-3">
            <flux:input wire:model.live.debounce.400ms="description" label="Description" placeholder="Cotisation gala" class="sm:col-span-2" maxlength="100" />
            <flux:input wire:model.live.debounce.400ms="montant" label="Montant par unité (€)" placeholder="15,00" inputmode="decimal" />
        </div>

        <flux:input wire:model.live.debounce.300ms="recherche" label="Ajouter un PG" placeholder="Buque, fam’s, nom…" icon="magnifying-glass" />
        @foreach ($resultats as $r)
            <button type="button" wire:click="ajouter({{ $r->id }})" wire:key="res-{{ $r->id }}" class="rounded-lg border border-ligne p-2 text-left hover:bg-surface-2">{{ $r->nomAffiche() }}</button>
        @endforeach

        <div class="grid items-end gap-3 sm:grid-cols-3">
            <flux:input wire:model.live.debounce.300ms="promo" label="Ou toute une prom’s" placeholder="225" />
            <flux:input wire:model.live.debounce.300ms="tbk" label="Tabagn’s" placeholder="Cl" />
            <flux:button wire:click="ajouterLeGroupe" data-test="ajouter-groupe">Ajouter{{ $tailleGroupe !== null ? " ($tailleGroupe)" : '' }}</flux:button>
        </div>

        @if ($lignes)
            <div class="flex flex-wrap items-center justify-between gap-2">
                <flux:text><strong>{{ count($lignes) }}</strong> PG, total <strong class="tabular-nums" data-test="total">{{ $m($total) }}</strong></flux:text>
                <div class="flex gap-2">
                    <flux:button size="sm" wire:click="toutesA(0)" data-test="tous-a-0">Tous à 0</flux:button>
                    <flux:button size="sm" wire:click="toutesA(1)" data-test="tous-a-1">Tous à 1</flux:button>
                </div>
            </div>
            <div class="flex flex-col gap-1">
                @foreach ($lignes as $id => $q)
                    <div class="flex items-center gap-3 rounded-lg border border-ligne p-2" wire:key="ligne-{{ $id }}">
                        <span class="min-w-0 flex-1 truncate">{{ $pgs[$id]->nomAffiche() ?? '—' }}</span>
                        <flux:input type="number" min="0" max="99" wire:model.live.debounce.300ms="lignes.{{ $id }}" class="w-20" aria-label="Quantité" />
                        <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="enlever({{ $id }})" aria-label="Enlever cette ligne" class="zone-tactile" />
                    </div>
                @endforeach
            </div>
        @endif

        <div>
            <flux:button variant="primary" wire:click="soumettre" wire:loading.attr="disabled" data-test="soumettre">Envoyer aux harpag’s</flux:button>
        </div>
    </flux:card>

    <flux:card class="flex flex-col gap-3" data-test="mes-listes">
        <flux:heading size="lg">Les listes de {{ $bar->nom }}</flux:heading>
        @forelse ($mesListes as $l)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-ligne p-3" wire:key="liste-{{ $l->id }}">
                <div class="min-w-0">
                    <p class="font-medium">N° {{ $l->id }}, {{ $l->description }}, {{ $l->lignes->count() }} PG, {{ $m($l->total()) }}</p>
                    <p class="text-sm text-texte-doux">{{ $l->statut->libelle() }}{{ $l->motif_refus ? ' : '.$l->motif_refus : '' }}, {{ \App\Domaines\Amphis\Horloge::afficher($l->created_at, 'd/m H:i') }}</p>
                </div>
                @if ($l->statut === \App\Domaines\Harpags\StatutListe::EnAttente)
                    <flux:button size="sm" wire:click="retirer({{ $l->id }})" wire:confirm="Retirer cette liste ?" data-test="retirer-liste">Retirer</flux:button>
                @endif
            </div>
        @empty
            <flux:text>Aucune liste pour l’instant.</flux:text>
        @endforelse
    </flux:card>
</div>
