<div class="flex flex-col gap-6">
    <div class="flex items-center justify-between">
        <flux:heading size="xl">Rôles <x-info tuto="creer-un-role" /></flux:heading>
        <flux:modal.trigger name="nouveau-role">
            <flux:button variant="primary" icon="plus">Nouveau rôle</flux:button>
        </flux:modal.trigger>
    </div>

    <flux:table data-cartes>
        <flux:table.columns>
            <flux:table.column>Rôle</flux:table.column>
            <flux:table.column>Portée</flux:table.column>
            <flux:table.column>Membres</flux:table.column>
            <flux:table.column>Gestion déléguée</flux:table.column>
            @if (auth()->user()->estAdminIresam())
                <flux:table.column>Outils</flux:table.column>
            @endif
        </flux:table.columns>
        <flux:table.rows>
            @foreach ($roles as $role)
                <flux:table.row :key="$role->id">
                    <flux:table.cell>@can('gerer-role', $role)
                            <a class="font-medium underline" href="{{ route('roles.gestion', $role) }}" wire:navigate>{{ $role->nom }}</a>
                        @else
                            <span class="font-medium">{{ $role->nom }}</span>
                        @endcan
                    </flux:table.cell>
                    <flux:table.cell data-label="Portée">{{ $role->pians?->nom ?? ($role->entite?->libelle() ?? 'Global') }}</flux:table.cell>
                    <flux:table.cell data-label="Membres">{{ $role->membres_count }}</flux:table.cell>
                    <flux:table.cell data-label="Gestion déléguée">{{ $role->gestion_deleguee ? 'Oui' : 'Non' }}</flux:table.cell>
                    @if (auth()->user()->estAdminIresam())
                        <flux:table.cell data-label="Outils"><x-ouvrir-les-outils :role="$role" /></flux:table.cell>
                    @endif
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>

    <flux:modal name="nouveau-role" class="md:w-[36rem]">
        <form wire:submit="creer" class="flex flex-col gap-4">
            <flux:heading size="lg">Nouveau rôle</flux:heading>
            <flux:input wire:model="nom" label="Nom" placeholder="bb, Harpag's HA, Trésorier Asso…" required />
            <div class="grid grid-cols-2 gap-3">
                <flux:select wire:model="piansId" label="Bar ou service (facultatif)">
                    <option value="">Aucun</option>
                    @foreach ($pians as $p)
                        <option value="{{ $p->id }}">{{ $p->nom }}</option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="entite" label="Entité (facultatif)">
                    <option value="">Aucune</option>
                    <option value="1">Asso</option>
                    <option value="2">MP</option>
                </flux:select>
            </div>

            <flux:fieldset>
                <flux:legend>Permissions autorisées pour ce rôle</flux:legend>
                <div class="grid grid-cols-2 gap-2">
                    @foreach ($toutesPermissions as $p)
                        <flux:checkbox wire:model="permissions" value="{{ $p->value }}" label="{{ $p->libelle() }}{{ $p->delegable() ? '' : ' 🔒' }}" />
                    @endforeach
                </div>
                <flux:description>🔒 = jamais délégable par un chef².</flux:description>
            </flux:fieldset>

            <div>
                <flux:input wire:model.live.debounce.300ms="rechercheChef" wire:keydown="$set('chefId', null)" label="Premier chef²" placeholder="Buque, nom, mail…" />
                <ul class="mt-1 text-sm">
                    @foreach ($candidats as $c)
                        <li><button type="button" class="underline" wire:click="choisirChef({{ $c->id }})">{{ $c->nomAffiche() }} — {{ $c->prenom }} {{ $c->nom }}</button></li>
                    @endforeach
                </ul>
                <x-personne-de-trouve :resultats="$candidats" :recherche="$chefId ? '' : $rechercheChef" />
                <flux:error name="chefId" />
            </div>

            <div class="flex justify-end">
                <flux:button type="submit" variant="primary">Créer le rôle</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
