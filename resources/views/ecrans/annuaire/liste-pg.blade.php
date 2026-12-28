<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <flux:heading size="xl">Comptes PG <x-info tuto="creer-un-compte-pg" /></flux:heading>
        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('admin.import-comptes')" wire:navigate icon="arrow-up-tray">Importer (CSV)</flux:button>
            <flux:modal.trigger name="nouveau-compte">
                <flux:button variant="primary" icon="plus">Nouveau compte</flux:button>
            </flux:modal.trigger>
        </div>
    </div>

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle" :heading="session('message')" data-test="message" />
    @endif

    <div class="flex flex-wrap gap-3">
        <flux:input wire:model.live.debounce.300ms="recherche" placeholder="Buque, fam's, nom, mail…" icon="magnifying-glass" class="max-w-sm" />
        <flux:select wire:model.live="etat" class="max-w-48">
            <option value="">Tous les états</option>
            @foreach ($etats as $e)
                <option value="{{ $e->value }}">{{ $e->libelle() }}</option>
            @endforeach
            @foreach ($comptes as $c)
                <option value="{{ $c->colonneZk() }}">ZK {{ $c->libelle() }}</option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="groupe" class="max-w-56">
            <option value="">Tous les groupes</option>
            @foreach ($groupes as $g)
                <option value="{{ $g->id }}">{{ $g->nom }}</option>
            @endforeach
        </flux:select>
    </div>

    <x-squelette wire:loading.flex wire:target="recherche,etat,groupe,gotoPage,previousPage,nextPage" :lignes="5" />

    <div wire:loading.remove wire:target="recherche,etat,groupe,gotoPage,previousPage,nextPage">
    <flux:table :paginate="$pgs" data-cartes>
        <flux:table.columns>
            <flux:table.column>PG</flux:table.column>
            <flux:table.column>Nom</flux:table.column>
            <flux:table.column>Mail</flux:table.column>
            <flux:table.column>État</flux:table.column>
            <flux:table.column>Expire le</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @foreach ($pgs as $pg)
                <flux:table.row :key="$pg->id">
                    <flux:table.cell><a href="{{ route('admin.pg.fiche', $pg) }}" wire:navigate class="font-medium underline">{{ $pg->nomAffiche() }}</a></flux:table.cell>
                    <flux:table.cell data-label="Nom">{{ $pg->prenom }} {{ $pg->nom }}</flux:table.cell>
                    <flux:table.cell data-label="Mail" :class="$pg->email ? '' : 'cellule-vide'">{{ $pg->email }}</flux:table.cell>
                    <flux:table.cell data-label="État"><x-etat-compte :pg="$pg" /></flux:table.cell>
                    <flux:table.cell data-label="Expire le" :class="$pg->expire_le ? '' : 'cellule-vide'">{{ $pg->expire_le?->format('d/m/Y') }}</flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>
    </div>

    <flux:modal name="nouveau-compte" class="md:w-[32rem]">
        <form wire:submit="creer" class="flex flex-col gap-4">
            <flux:heading size="lg">Nouveau compte</flux:heading>
            <flux:text>Le PG recevra un mail pour choisir son mot de passe.</flux:text>
            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model="prenom" label="Prénom" required />
                <flux:input wire:model="nom" label="Nom" required />
                <flux:input wire:model="buque" label="Buque" />
                <flux:input wire:model="fams" label="Fam's" />
                <flux:input wire:model="promo" label="Promo" placeholder="225" />
                <flux:input wire:model="tbk" label="Tabagn's" placeholder="Cl" />
            </div>
            <flux:input wire:model="email" type="email" label="Mail" required />
            <flux:input wire:model="expire_le" type="date" label="Compte temporaire : expire le" description="Laisser vide pour un compte normal." />
            <div class="flex gap-6">
                <flux:checkbox wire:model="entites" value="1" label="Compte Asso" />
                <flux:checkbox wire:model="entites" value="2" label="Compte MP" />
            </div>
            <div class="flex justify-end">
                <flux:button type="submit" variant="primary">Créer</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
