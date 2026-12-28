@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Justificatifs : {{ $role->entite->libelle() }} <x-info tuto="verifier-les-justificatifs">Le ticket ou la facture joint à chaque entrée de stock des bars. Vérifie que le total correspond, ou demande une autre pièce.</x-info></flux:heading>
    </div>

    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" data-test="erreur" />
    @endif

    <flux:card class="flex flex-col gap-4">
        <div class="grid gap-3 sm:grid-cols-4">
            <flux:select wire:model.live="statut" label="Statut">
                <flux:select.option value="">Tous ({{ array_sum($comptes) }})</flux:select.option>
                <flux:select.option value="a_verifier">À vérifier ({{ $comptes['a_verifier'] }})</flux:select.option>
                <flux:select.option value="a_refaire">À refaire ({{ $comptes['a_refaire'] }})</flux:select.option>
                <flux:select.option value="verifie">Vérifiés ({{ $comptes['verifie'] }})</flux:select.option>
            </flux:select>
            <flux:select wire:model.live="barId" label="Bar">
                <flux:select.option value="">Tous les bars</flux:select.option>
                @foreach ($bars as $b)
                    <flux:select.option :value="$b->id">{{ $b->nom }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input type="date" wire:model.live="debut" label="Du" />
            <flux:input type="date" wire:model.live="fin" label="Au" />
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button icon="arrow-down-tray" wire:click="exporterCsv" data-test="exporter-csv">Liste (CSV)</flux:button>
            <flux:button icon="archive-box-arrow-down" wire:click="telechargerArchive" data-test="telecharger-archive">Pièces de la période (ZIP)</flux:button>
        </div>
    </flux:card>

    <div class="flex flex-col gap-3" data-test="pieces">
        @forelse ($pieces as $p)
            @php($payeBon = $paye[$p->id] ?? 0)
            @php($ecart = $p->montant_ttc_centimes !== null ? $payeBon - $p->montant_ttc_centimes : null)
            <flux:card data-cadre class="flex flex-col gap-3" wire:key="piece-{{ $p->id }}" data-test="piece">
                <div class="flex flex-wrap items-start gap-3">
                    <div class="min-w-48 flex-1">
                        <div class="font-medium">{{ $p->bar?->nom }}, bon n° {{ $p->bon_reception_id }}</div>
                        <div class="text-sm text-texte-doux">{{ $p->bon->recu_le->format('d/m/Y') }}, {{ $p->bon->fournisseur ?? 'sans fournisseur' }}, envoyé par {{ $p->auteur->nomAffiche() }}</div>
                    </div>
                    @if ($p->bon->estAnnule())
                        <flux:badge data-test="reception-annulee">Réception annulée par le bar</flux:badge>
                    @endif
                    <flux:badge :color="match ($p->statut->value) { 'verifie' => 'green', 'a_refaire' => 'red', default => 'zinc' }">{{ $p->statut->libelle() }}</flux:badge>
                </div>

                <div class="flex flex-wrap items-center gap-x-6 gap-y-1 text-sm">
                    <span>Payé selon le bon : <span class="font-medium tabular-nums">{{ $m($payeBon) }}</span></span>
                    @if ($p->ticket_perdu)
                        <span class="text-alerte" data-test="ticket-perdu">Ticket perdu : « {{ $p->motif_perdu }} »</span>
                    @else
                        <span>TTC de la pièce : <span class="font-medium tabular-nums">{{ $m($p->montant_ttc_centimes) }}</span></span>
                        @if ($ecart !== 0)
                            <span class="text-alerte" data-test="ecart">Écart : {{ $m($ecart) }}</span>
                        @endif
                    @endif
                    @if ($p->aUnFichier())
                        <a href="{{ route('justificatifs.voir', $p) }}" target="_blank" class="underline" data-test="voir-piece">Voir la pièce</a>
                    @endif
                </div>

                @if ($p->motif_rejet)
                    <div class="text-sm text-texte-doux">Motif demandé : {{ $p->motif_rejet }}</div>
                @endif

                @if ($p->statut->value === 'a_verifier')
                    <div class="flex flex-wrap items-end gap-2 border-t border-ligne pt-3">
                        <flux:button size="sm" variant="primary" wire:click="verifier({{ $p->id }})" data-test="verifier">Vérifié</flux:button>
                        <div class="min-w-48 flex-1"><flux:input size="sm" wire:model="motifs.{{ $p->id }}" placeholder="Motif si la pièce est à refaire" aria-label="Motif si la pièce est à refaire" maxlength="200" /></div>
                        <flux:button size="sm" wire:click="demanderUneAutre({{ $p->id }})" data-test="a-refaire">À refaire</flux:button>
                    </div>
                @else
                    <div class="flex items-center gap-2 border-t border-ligne pt-3 text-sm text-texte-doux">
                        <span>{{ $p->statut->libelle() }} par {{ $p->verifiePar?->nomAffiche() }} le {{ $p->verifie_le ? \App\Domaines\Amphis\Horloge::afficher($p->verifie_le, 'd/m/Y H:i') : '' }}</span>
                        <flux:button size="xs" variant="ghost" wire:click="annulerLaDecision({{ $p->id }})" data-test="annuler-decision">Annuler cette décision</flux:button>
                    </div>
                @endif
            </flux:card>
        @empty
            <flux:card><flux:text>Aucune pièce avec ces filtres.</flux:text></flux:card>
        @endforelse
    </div>
</div>
