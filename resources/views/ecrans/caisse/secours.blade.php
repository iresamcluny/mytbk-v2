<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading size="xl">Secours de la caisse <x-info tuto="secours-de-caisse" /></flux:heading>
        @if ($bars->count() > 1)
            <flux:select wire:model.live="barId" aria-label="Bar" class="max-w-xs">
                @foreach ($bars as $b)
                    <flux:select.option value="{{ $b->id }}">{{ $b->nom }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif
    </div>

    @if (session('message'))
        <flux:callout icon="check-circle" :heading="session('message')" data-test="message" />
    @endif
    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" data-test="erreur" />
    @endif

    <section class="bloc flex flex-col gap-3">
        <flux:heading size="lg">Si le réseau ou le PC lâche</flux:heading>
        <p class="texte-lu">Sans réseau, une caisse déjà ouverte continue de buquer et envoie tout au retour. Si le PC est mort, on note sur la feuille papier et on l’importe ici le lendemain.</p>
        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('service.secours.fiche', ['bar' => $bar->id])" icon="printer" data-test="fiche">Fiche et feuille à imprimer</flux:button>
            <flux:button :href="route('service.secours.modele', ['bar' => $bar->id])" icon="arrow-down-tray" data-test="modele">Modèle CSV</flux:button>
        </div>
    </section>

    @if ($peutTraiter)
        <flux:card class="flex flex-col gap-3" data-test="a-traiter">
            <flux:heading size="lg">Ventes à traiter ({{ $refusees->count() }})</flux:heading>
            @forelse ($refusees as $v)
                <div class="flex flex-col gap-2 rounded-lg border border-danger p-3" wire:key="refusee-{{ $v->id }}">
                    <div class="min-w-0">
                        <p class="font-medium break-words">{{ $noms->get($v->pg_id)?->nomAffiche() ?? 'Compte introuvable' }}, {{ $m($v->total_centimes) }}</p>
                        <p class="text-sm break-words text-texte-doux">{{ $v->resume() }}, {{ \App\Domaines\Amphis\Horloge::afficher($v->effectue_le, 'd/m H:i') }}, {{ $v->origine === 'papier' ? 'feuille papier' : 'caisse hors ligne' }}</p>
                        <p class="text-sm break-words text-danger">{{ $v->motif_refus }}</p>
                    </div>
                    <div class="flex flex-wrap items-end gap-2">
                        <flux:button size="sm" variant="primary" wire:click="reessayer({{ $v->id }})" wire:confirm="Buquer cette vente aux prix d’aujourd’hui ?" data-test="reessayer">Buquer</flux:button>
                        <div class="min-w-[min(12rem,100%)] flex-1">
                            <flux:input size="sm" wire:model="notes.{{ $v->id }}" placeholder="Pourquoi ne pas la buquer" aria-label="Pourquoi ne pas la buquer" />
                        </div>
                        <flux:button size="sm" wire:click="classer({{ $v->id }})" data-test="classer">Classer</flux:button>
                    </div>
                </div>
            @empty
                <flux:text>Rien à traiter.</flux:text>
            @endforelse
        </flux:card>

        <flux:card class="flex flex-col gap-4" data-test="import">
            <flux:heading size="lg">Importer une feuille ou le fichier d’une caisse</flux:heading>
            @if ($apercu)
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <flux:text><strong>{{ $nomFichier }}</strong> : {{ $apercu['nouvelles'] }} vente(s) à buquer, {{ $m($apercu['total_centimes']) }}.</flux:text>
                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="abandonner">Abandonner</flux:button>
                </div>
                @if ($apercu['erreur'])
                    <flux:callout variant="danger" icon="x-circle" :heading="$apercu['erreur']" />
                @endif
                <div class="flex flex-col gap-1 text-sm">
                    @foreach ($apercu['lignes'] as $l)
                        <div @class(['rounded-lg border p-2 break-words', 'border-ligne' => $l['erreurs'] === [], 'border-danger' => $l['erreurs'] !== []]) wire:key="ligne-{{ $l['numero'] }}">
                            Ligne {{ $l['numero'] }} : {{ $l['brut']['date'] }} {{ $l['brut']['heure'] }}, {{ $l['pg']?->nomAffiche() ?? $l['brut']['client'] }}, {{ $l['brut']['quantite'] }} {{ $l['produit']?->nom ?? $l['brut']['conso'] }}
                            @foreach ($l['erreurs'] as $e)<div class="text-danger">{{ $e }}</div>@endforeach
                        </div>
                    @endforeach
                </div>
                <div>
                    <flux:button variant="primary" wire:click="importer" wire:loading.attr="disabled" :disabled="$apercu['erreur'] !== null || $apercu['erreurs'] > 0 || $apercu['nouvelles'] === 0" wire:confirm="Buquer {{ $apercu['nouvelles'] }} vente(s) pour {{ $m($apercu['total_centimes']) }} au {{ $bar->nom }} ?" data-test="valider-import">Importer et buquer</flux:button>
                </div>
            @else
                <input type="file" wire:model="fichier" accept=".csv,.txt" class="max-w-full text-sm" data-test="fichier" />
                @error('fichier')<flux:text class="text-danger">{{ $message }}</flux:text>@enderror
            @endif
        </flux:card>

        @if ($dernieres->isNotEmpty())
            <flux:card class="flex flex-col gap-2" data-test="dernieres">
                <flux:heading size="lg">Dernières ventes rattrapées</flux:heading>
                @foreach ($dernieres as $v)
                    <p class="text-sm break-words" wire:key="derniere-{{ $v->id }}">
                        {{ \App\Domaines\Amphis\Horloge::afficher($v->effectue_le, 'd/m H:i') }}, {{ $noms->get($v->pg_id)?->nomAffiche() }}, {{ $v->resume() }}, {{ $m($v->total_centimes) }}
                        <span class="text-texte-doux">({{ $v->origine === 'papier' ? 'papier' : 'hors ligne' }}, arrivée le {{ \App\Domaines\Amphis\Horloge::afficher($v->recue_le, 'd/m H:i') }}@if ($v->statut === 'classee'), classée : {{ $v->note }}@endif)</span>
                    </p>
                @endforeach
            </flux:card>
        @endif
    @endif
</div>
