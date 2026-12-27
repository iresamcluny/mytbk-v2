@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Listes à valider : {{ $role->entite->libelle() }} <x-info tuto="valider-une-liste-de-buquage">Les listes envoyées par les bars du compte {{ $role->entite->libelle() }}. Corrige les quantités si besoin ; la validation est tout ou rien et s’annule d’un bloc. Un PG qui passe sous le découvert autorisé est signalé, et buqué quand même.</x-info></flux:heading>
    </div>

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle" :heading="session('message')" data-test="message" />
    @endif
    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" data-test="erreur" />
    @endif

    @forelse ($enAttente as $item)
        @php($l = $item['liste'])
        @php($bloquee = collect($item['apercu'])->contains(fn ($a) => $a['erreurs']))
        @php($aMotif = collect($item['apercu'])->contains(fn ($a) => $a['pg']->etat !== \App\Domaines\Annuaire\EtatCompte::Actif))
        <flux:card data-cadre class="flex flex-col gap-3" wire:key="attente-{{ $l->id }}" data-test="liste-en-attente">
            <div>
                <flux:heading size="lg">N° {{ $l->id }}, {{ $l->bar->nom }}, {{ $l->description }}</flux:heading>
                <flux:text>{{ $m($l->montant_unitaire_centimes) }} l’unité, {{ count($item['apercu']) }} PG, <strong class="tabular-nums">{{ $m(array_sum(array_column($item['apercu'], 'total'))) }}</strong>, par {{ $l->auteur?->nomAffiche() }}</flux:text>
            </div>
            <div class="flex flex-col gap-1">
                @foreach ($item['apercu'] as $a)
                    <div class="rounded-lg border p-2 {{ $a['erreurs'] ? 'border-danger' : ($a['avertissements'] ? 'border-alerte' : 'border-ligne') }}" wire:key="al-{{ $l->id }}-{{ $a['pg']->id }}">
                        <div class="flex items-center gap-3">
                            <span class="min-w-0 flex-1 truncate">{{ $a['pg']->nomAffiche() }}</span>
                            <flux:input type="number" min="0" max="99" value="{{ $a['ligne']->quantite }}" class="w-20" aria-label="Quantité" wire:change="changerQuantite({{ $l->id }}, {{ $a['pg']->id }}, $event.target.value)" />
                            <span class="w-24 text-right tabular-nums">{{ $m($a['total']) }}</span>
                        </div>
                        @foreach ($a['erreurs'] as $e)<div class="text-sm text-danger">{{ $e }}</div>@endforeach
                        @foreach ($a['avertissements'] as $w)<div class="text-sm text-alerte">{{ $w }}</div>@endforeach
                    </div>
                @endforeach
            </div>
            @if ($aMotif)
                <flux:input wire:model.live.debounce.300ms="motifsBloques.{{ $l->id }}" label="Motif (comptes bloqués ou désactivés dans la liste)" placeholder="Récupération d’un negat’ss" />
            @endif
            <div class="flex flex-wrap items-end gap-3">
                <flux:button variant="primary" wire:click="valider({{ $l->id }})" wire:loading.attr="disabled" :disabled="$bloquee" wire:confirm="Buquer cette liste ? Tous les PG sont débités, ou aucun." data-test="valider">Valider et buquer</flux:button>
                <flux:input wire:model="motifsRefus.{{ $l->id }}" placeholder="Motif du refus" class="max-w-64" />
                <flux:button wire:click="refuser({{ $l->id }})" data-test="refuser">Refuser</flux:button>
            </div>
        </flux:card>
    @empty
        <flux:callout icon="check-circle" heading="Aucune liste en attente." data-test="aucune" />
    @endforelse

    <flux:card class="flex flex-col gap-3" data-test="historique">
        <flux:heading size="lg">Déjà traitées</flux:heading>
        @forelse ($deja as $l)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-ligne p-3" wire:key="deja-{{ $l->id }}">
                <div class="min-w-0">
                    <p class="font-medium">N° {{ $l->id }}, {{ $l->bar->nom }}, {{ $l->description }}, {{ $m($l->total()) }}</p>
                    <p class="text-sm text-texte-doux">{{ $l->statut->libelle() }}{{ $l->motif_refus ? ' : '.$l->motif_refus : '' }}, {{ \App\Domaines\Amphis\Horloge::afficher($l->traite_le ?? $l->created_at, 'd/m H:i') }}</p>
                </div>
                @if ($l->statut === \App\Domaines\Harpags\StatutListe::Validee)
                    <flux:button size="sm" wire:click="annuler({{ $l->id }})" wire:confirm="Annuler toute la liste n° {{ $l->id }} ? Les PG seront recrédités." data-test="annuler-liste">Annuler la liste</flux:button>
                @endif
            </div>
        @empty
            <flux:text>Rien pour l’instant.</flux:text>
        @endforelse
    </flux:card>
</div>
