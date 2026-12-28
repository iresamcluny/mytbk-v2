<div class="flex flex-col gap-6">
    <flux:heading size="xl">Groupes <x-info tuto="gerer-les-groupes" /></flux:heading>

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle" :heading="session('message')" data-test="message" />
    @endif

    <form wire:submit="creer" class="flex flex-wrap items-end gap-3">
        <flux:input wire:model="nom" label="Nouveau groupe" placeholder="Promo 225, Gala 2027…" />
        <flux:select wire:model="type" label="Type" class="max-w-40">
            @foreach ($types as $t)
                <option value="{{ $t->value }}">{{ $t->libelle() }}</option>
            @endforeach
        </flux:select>
        <flux:button type="submit" variant="primary">Créer</flux:button>
    </form>

    <flux:table data-cartes>
        <flux:table.columns>
            <flux:table.column>Groupe</flux:table.column>
            <flux:table.column>Type</flux:table.column>
            <flux:table.column>Membres</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @foreach ($groupes as $g)
                <flux:table.row :key="$g->id">
                    <flux:table.cell><a class="underline" href="{{ route('admin.pg', ['groupe' => $g->id]) }}" wire:navigate>{{ $g->nom }}</a></flux:table.cell>
                    <flux:table.cell data-label="Type">{{ $g->type->libelle() }}</flux:table.cell>
                    <flux:table.cell data-label="Membres">{{ $g->membres_count }}</flux:table.cell>
                    <flux:table.cell><flux:button size="sm" wire:click="choisir({{ $g->id }})">Actions groupées</flux:button></flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>

    @if ($groupeChoisi)
        @php($g = $groupes->firstWhere('id', $groupeChoisi))
        <flux:card class="flex flex-col gap-4">
            <flux:heading>Actions sur « {{ $g->nom }} » ({{ $g->membres_count }} PG)</flux:heading>

            <div class="flex flex-wrap items-end gap-3">
                <flux:input wire:model="motif" label="Motif" placeholder="Fin de scolarité de la promo…" />
                <flux:button wire:click="changerEtat('desactive')" wire:confirm="Désactiver tous les comptes du groupe ?" variant="danger">Désactiver tout le groupe</flux:button>
                <flux:button wire:click="changerEtat('actif')">Réactiver tout le groupe</flux:button>
            </div>

            <div class="flex flex-wrap items-end gap-3">
                <flux:select wire:model="niveauId" label="Ajouter les comptes actifs au rôle" class="max-w-sm">
                    <option value="">Choisir un rôle et un niveau…</option>
                    @foreach ($niveaux as $n)
                        <option value="{{ $n->id }}">{{ $n->role->nom }} — {{ $n->nom }}</option>
                    @endforeach
                </flux:select>
                <flux:button wire:click="ajouterAuRole">Ajouter au rôle</flux:button>
            </div>
        </flux:card>
    @endif
</div>
