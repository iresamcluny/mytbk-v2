<div class="flex flex-col gap-6">
    <flux:heading size="xl">Importer des comptes <x-info tuto="importer-des-comptes" /></flux:heading>

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle" :heading="session('message')" data-test="message" />
    @endif

    <flux:card class="flex flex-col gap-4">
        <flux:text>
            1. Télécharge le <a class="underline" href="{{ route('admin.import-comptes.modele') }}">modèle CSV</a> et remplis-le (UTF-8, séparateur « ; »).
            2. Envoie-le : un aperçu marque chaque ligne OK, en avertissement ou en erreur.
            3. S’il ne reste aucune erreur, valide. C’est tout ou rien, et le lot reste annulable.
        </flux:text>

        <form wire:submit="analyser" class="flex flex-wrap items-end gap-3">
            <flux:input type="file" wire:model="fichier" label="Fichier CSV" accept=".csv,text/csv" />
            <flux:input type="date" wire:model="expire_le" label="Comptes temporaires : expirent le" description="Vide = comptes normaux" />
            <flux:button type="submit">Voir l’aperçu</flux:button>
        </form>
        <flux:error name="fichier" />
    </flux:card>

    @if ($apercu)
        @if ($apercu['erreur_globale'])
            <flux:callout variant="danger" icon="x-circle" :heading="$apercu['erreur_globale']" />
        @endif

        <flux:text>
            {{ $apercu['totaux']['lignes'] }} ligne(s) :
            {{ $apercu['totaux']['ok'] }} OK, {{ $apercu['totaux']['avertissements'] }} avertissement(s), {{ $apercu['totaux']['erreurs'] }} erreur(s).
        </flux:text>

        <flux:table>
            <flux:table.columns>
                <flux:table.column>Ligne</flux:table.column>
                <flux:table.column>Statut</flux:table.column>
                <flux:table.column>Nom</flux:table.column>
                <flux:table.column>Buque</flux:table.column>
                <flux:table.column>Mail</flux:table.column>
                <flux:table.column>Comptes</flux:table.column>
                <flux:table.column>Remarques</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($apercu['lignes'] as $l)
                    <flux:table.row>
                        <flux:table.cell>{{ $l['numero'] }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="['ok' => 'green', 'avertissement' => 'amber', 'erreur' => 'red'][$l['statut']]">{{ $l['statut'] }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell>{{ $l['nom'] }}</flux:table.cell>
                        <flux:table.cell>{{ $l['buque'] }}</flux:table.cell>
                        <flux:table.cell>{{ $l['mail'] }}</flux:table.cell>
                        <flux:table.cell>{{ $l['entites'] }}</flux:table.cell>
                        <flux:table.cell class="whitespace-normal">{{ implode(' ', $l['messages']) }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>

        @if (! $apercu['erreur_globale'] && $apercu['totaux']['erreurs'] === 0)
            <div>
                <flux:button wire:click="importer" variant="primary">Créer les {{ $apercu['totaux']['lignes'] }} comptes</flux:button>
            </div>
        @else
            <flux:text>Corrige le fichier et renvoie-le : rien n’est importé tant qu’il reste une erreur.</flux:text>
        @endif
    @endif

    <flux:heading size="lg">Derniers lots</flux:heading>
    <flux:table>
        <flux:table.columns>
            <flux:table.column>Lot</flux:table.column>
            <flux:table.column>Date</flux:table.column>
            <flux:table.column>Fichier</flux:table.column>
            <flux:table.column>Comptes</flux:table.column>
            <flux:table.column>Par</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @foreach ($lots as $lot)
                <flux:table.row :key="$lot->id">
                    <flux:table.cell>n° {{ $lot->id }}</flux:table.cell>
                    <flux:table.cell>{{ \App\Domaines\Amphis\Horloge::afficher($lot->created_at, 'd/m/Y H:i') }}</flux:table.cell>
                    <flux:table.cell>{{ $lot->nom_fichier }}</flux:table.cell>
                    <flux:table.cell>{{ $lot->nombre_comptes }}</flux:table.cell>
                    <flux:table.cell>{{ $lot->auteur->nomAffiche() }}</flux:table.cell>
                    <flux:table.cell>
                        @if ($lot->annule_le)
                            <flux:badge size="sm">Annulé le {{ $lot->annule_le->format('d/m/Y') }}</flux:badge>
                        @else
                            <flux:button size="sm" variant="danger" wire:click="annulerLot({{ $lot->id }})" wire:confirm="Annuler ce lot ? Les comptes sans historique seront supprimés, les autres désactivés.">Annuler le lot</flux:button>
                        @endif
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>
</div>
