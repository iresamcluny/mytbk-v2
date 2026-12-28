@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Relevé bancaire <x-info tuto="pointer-le-releve-cb">Importe le CSV de la banque : chaque débit est rapproché d’une dépense déclarée (même montant, date proche).</x-info></flux:heading>
    </div>

    @include('ecrans.carte-bleue._onglets')

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle" :heading="session('message')" data-test="message" />
    @endif
    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" data-test="erreur" />
    @endif

    {{-- Import --}}
    <flux:card class="flex flex-col gap-3" data-test="import">
        <flux:heading size="lg">Importer un relevé</flux:heading>
        @if ($apercu === null)
            <flux:text size="sm">Colonnes : Date, Libellé, Montant (négatif = débit). Les crédits sont ignorés.
                <a href="{{ route('service.carte-bleue.modele') }}" class="underline" data-test="modele">Télécharger le modèle CSV</a>.</flux:text>
            @if ($cartes->count() > 1)
                <flux:select wire:model="carteId" label="Relevé de quelle carte ?" class="sm:max-w-80" data-test="carte-releve">
                    <flux:select.option value="">Choisir la carte…</flux:select.option>
                    @foreach ($cartes as $c)
                        <flux:select.option :value="$c->id">{{ $c->libelle() }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            <form wire:submit="lireLeFichier" class="flex flex-wrap items-end gap-2">
                <div class="min-w-[min(14rem,100%)] flex-1"><flux:input type="file" wire:model="fichier" label="Fichier CSV" accept=".csv,.txt,text/csv" /></div>
                <flux:button type="submit">Voir l’aperçu</flux:button>
            </form>
            <flux:error name="fichier" />
        @else
            <div class="text-sm" data-test="apercu">
                {{ $nomImport }} : {{ count($apercu['lignes']) }} débit{{ count($apercu['lignes']) > 1 ? 's' : '' }} lus
                ({{ collect($apercu['lignes'])->where('deja', true)->count() }} déjà importés), {{ $apercu['credits'] }} crédit{{ $apercu['credits'] > 1 ? 's' : '' }} ignoré{{ $apercu['credits'] > 1 ? 's' : '' }}.
            </div>
            @foreach ($apercu['erreurs'] as $e)
                <div class="text-sm text-danger" data-test="erreur-ligne">{{ $e }}</div>
            @endforeach
            <div class="max-h-64 divide-y divide-ligne overflow-y-auto text-sm">
                @foreach (array_slice($apercu['lignes'], 0, 30) as $l)
                    <div class="flex gap-3 py-1 {{ $l['deja'] ? 'text-texte-doux' : '' }}">
                        <span class="w-24 tabular-nums">{{ \Illuminate\Support\Carbon::parse($l['date'])->format('d/m/Y') }}</span>
                        <span class="flex-1 truncate">{{ $l['libelle'] }}</span>
                        <span class="tabular-nums">{{ $m($l['montant']) }}</span>
                    </div>
                @endforeach
            </div>
            <div class="flex gap-2">
                <flux:button variant="primary" wire:click="importer" :disabled="$apercu['erreurs'] !== []" data-test="confirmer-import">Importer</flux:button>
                <flux:button wire:click="abandonner">Abandonner</flux:button>
            </div>
        @endif
    </flux:card>

    {{-- Anomalies --}}
    <div class="grid gap-3 sm:grid-cols-3" data-test="anomalies">
        <flux:card><div class="text-2xl font-semibold tabular-nums" data-test="n-sans-depense">{{ $anomalies['sans_depense']->count() }}</div><flux:text size="sm">débits du relevé sans dépense déclarée</flux:text></flux:card>
        <flux:card><div class="text-2xl font-semibold tabular-nums" data-test="n-absentes">{{ $anomalies['absentes_du_releve']->count() }}</div><flux:text size="sm">dépenses déclarées absentes du relevé</flux:text></flux:card>
        <flux:card><div class="text-2xl font-semibold tabular-nums" data-test="n-ecarts">{{ $anomalies['ecarts']->count() }}</div><flux:text size="sm">montants différents</flux:text></flux:card>
    </div>

    @if ($anomalies['absentes_du_releve']->isNotEmpty())
        <flux:card class="flex flex-col gap-1">
            <flux:heading size="lg">Déclarées mais absentes du relevé</flux:heading>
            @foreach ($anomalies['absentes_du_releve'] as $d)
                <div class="text-sm" wire:key="absente-{{ $d->id }}">{{ $d->depense_le->format('d/m/Y') }}, {{ $d->commercant }}, <span class="tabular-nums">{{ $m($d->montant_centimes) }}</span>, {{ $d->declarant->nomAffiche() }}</div>
            @endforeach
        </flux:card>
    @endif

    {{-- Lignes --}}
    <flux:card class="flex flex-col gap-3">
        <div class="flex flex-wrap items-end gap-2">
            <flux:select wire:model.live="filtre" label="Afficher" class="max-w-64">
                <flux:select.option value="sans_depense">Sans dépense déclarée</flux:select.option>
                <flux:select.option value="tout">Tout le relevé</flux:select.option>
            </flux:select>
            <flux:button wire:click="rapprocher" data-test="rapprocher">Rapprocher automatiquement</flux:button>
            <flux:button icon="arrow-down-tray" wire:click="exporter" data-test="exporter-releve">Relevé (CSV)</flux:button>
        </div>

        <div class="divide-y divide-ligne" data-test="lignes">
            @forelse ($lignes as $l)
                <div class="flex flex-wrap items-center gap-3 py-2 text-sm" wire:key="ligne-{{ $l->id }}" data-test="ligne">
                    <span class="w-24 tabular-nums">{{ $l->date->format('d/m/Y') }}</span>
                    <span class="min-w-40 flex-1">{{ $l->libelle }}</span>
                    <span class="w-24 text-right tabular-nums">{{ $m($l->montant_centimes) }}</span>
                    @if ($l->depense_cb_id)
                        <span class="{{ $l->depense && $l->depense->montant_centimes !== $l->montant_centimes ? 'text-alerte' : 'text-texte-doux' }}">
                            {{ $l->depense?->commercant }}, {{ $m($l->depense?->montant_centimes ?? 0) }}{{ $l->rapprochee_auto ? ' (auto)' : '' }}
                        </span>
                        <flux:button size="xs" variant="ghost" wire:click="defaire({{ $l->id }})" data-test="defaire">Défaire</flux:button>
                    @else
                        <div class="w-full max-w-56"><flux:select size="sm" wire:model="choix.{{ $l->id }}">
                            <flux:select.option value="">Choisir la dépense…</flux:select.option>
                            @foreach ($aProposer[$l->id] as $d)
                                <flux:select.option :value="$d->id">{{ $d->depense_le->format('d/m') }}, {{ $d->commercant }}, {{ $m($d->montant_centimes) }}</flux:select.option>
                            @endforeach
                        </flux:select></div>
                        <flux:button size="xs" wire:click="rapprocherAMain({{ $l->id }})" data-test="rapprocher-a-main">Rapprocher</flux:button>
                    @endif
                </div>
            @empty
                <div class="py-6 text-center text-sm text-texte-doux">Rien à afficher.</div>
            @endforelse
        </div>
        @if ($restantes > 0)
            <div><flux:button wire:click="voirPlus" data-test="voir-plus">Voir plus ({{ $restantes }} {{ $restantes > 1 ? 'restantes' : 'restante' }})</flux:button></div>
        @endif
    </flux:card>
</div>
