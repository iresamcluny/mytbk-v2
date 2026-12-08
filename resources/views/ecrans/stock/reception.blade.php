<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour :repli="route('service.tableau')" class="max-lg:hidden" />
        <flux:heading size="xl">Réception · {{ $bar->nom }}</flux:heading>
        <flux:text>Scanne chaque article livré. Si le code ne passe pas, choisis-le à la main.</flux:text>
    </div>

    @include('ecrans.stock._onglets')

    @if (session('message'))
        <flux:callout icon="check-circle" data-test="message">
            <flux:callout.heading>{{ session('message') }}</flux:callout.heading>
            @if ($dernierBon)
                <x-slot name="actions">
                    <flux:button size="sm" wire:click="annulerBon({{ $dernierBon }})" wire:confirm="Annuler toute cette réception ?" data-test="annuler-bon">Annuler cette réception</flux:button>
                </x-slot>
            @endif
        </flux:callout>
    @endif

    <flux:card class="flex flex-col gap-4">
        <x-champ-scan action="scanner" />

        <form wire:submit="ajouterALaMain" class="flex flex-wrap items-end gap-2">
            <div class="min-w-56 flex-1"><flux:select wire:model="conditionnementManuel" label="Ou à la main">
                <option value="">Choisir l’article…</option>
                @foreach ($conditionnements as $c)
                    <option value="{{ $c->id }}">{{ $c->article->nom }} · {{ $c->nom }}{{ $c->unites > 1 ? ' ('.$c->unites.')' : '' }}</option>
                @endforeach
            </flux:select></div>
            <div class="w-24"><flux:input wire:model="nombreManuel" label="Nombre" inputmode="numeric" /></div>
            <flux:button type="submit">Ajouter</flux:button>
            <flux:button :href="route('service.stock')" wire:navigate variant="ghost" icon="plus">Créer un article</flux:button>
        </form>
        <flux:error name="manuel" />
    </flux:card>

    <flux:card class="flex flex-col gap-4">
        <flux:heading size="lg">Bon de réception</flux:heading>
        <flux:error name="bon" />

        <div class="divide-y divide-ligne">
            @forelse ($lignes as $i => $l)
                @php($c = $parId[$l['conditionnement_id']] ?? null)
                <div class="flex flex-wrap items-center gap-3 py-2" wire:key="ligne-{{ $i }}-{{ $l['conditionnement_id'] }}" data-test="ligne-reception">
                    <div class="min-w-40 flex-1">
                        <div class="font-medium">{{ $c?->article->nom }}</div>
                        <div class="text-xs text-texte-doux">{{ $c?->nom }}{{ $c && $c->unites > 1 ? ' de '.$c->unites : '' }} · {{ $l['saisie'] === 'scan' ? 'scanné' : 'saisi à la main' }}</div>
                    </div>
                    <div class="flex items-center gap-1">
                        <flux:button size="sm" variant="subtle" wire:click="changerNombre({{ $i }}, -1)" aria-label="Un de moins">−</flux:button>
                        <span class="w-8 text-center font-semibold tabular-nums">{{ $l['nombre'] }}</span>
                        <flux:button size="sm" variant="subtle" wire:click="changerNombre({{ $i }}, 1)" aria-label="Un de plus">+</flux:button>
                    </div>
                    <div class="w-36"><flux:input size="sm" wire:model="lignes.{{ $i }}.prix" placeholder="Prix payé (€)" inputmode="decimal" /></div>
                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="retirerLigne({{ $i }})" aria-label="Retirer" />
                </div>
            @empty
                <div class="py-6 text-center text-sm text-texte-doux">Rien pour l’instant. Le premier scan ajoute une ligne.</div>
            @endforelse
        </div>

        <form wire:submit="enregistrer" class="flex flex-wrap items-end gap-2 border-t border-ligne pt-4">
            <div class="min-w-40 flex-1"><flux:input wire:model="fournisseur" label="Fournisseur" placeholder="Facultatif" /></div>
            <div class="w-44"><flux:input type="date" wire:model="recuLe" label="Reçu le" /></div>
            <flux:button type="submit" variant="primary" :disabled="$lignes === []" data-test="enregistrer-reception">Enregistrer la réception</flux:button>
        </form>
    </flux:card>

    @if ($bons->isNotEmpty())
        <flux:card class="flex flex-col gap-2">
            <flux:heading size="lg">Dernières réceptions</flux:heading>
            <div class="divide-y divide-ligne text-sm">
                @foreach ($bons as $b)
                    <div class="flex items-center gap-3 py-2" wire:key="bon-{{ $b->id }}">
                        <span class="w-24 text-texte-doux tabular-nums">{{ $b->recu_le->format('d/m/Y') }}</span>
                        <span class="flex-1">n° {{ $b->id }} · {{ $b->fournisseur ?? 'sans fournisseur' }} · {{ $b->lignes_count }} ligne{{ $b->lignes_count > 1 ? 's' : '' }} · {{ $b->auteur->nomAffiche() }}</span>
                        <flux:button size="xs" variant="ghost" wire:click="annulerBon({{ $b->id }})" wire:confirm="Annuler toute la réception n° {{ $b->id }} ?">Annuler</flux:button>
                    </div>
                @endforeach
            </div>
        </flux:card>
    @endif

    <flux:modal name="inconnu" class="w-full max-w-md">
        <form wire:submit="creerDepuisCode" class="flex flex-col gap-4">
            <div>
                <flux:heading size="lg">Code inconnu</flux:heading>
                <flux:text size="sm">{{ $codeInconnu }} : crée l’article, il sera reconnu au prochain scan.</flux:text>
            </div>
            <flux:error name="inconnu" />
            <flux:input wire:model="nomNouveau" label="Nom de l’article" placeholder="Triple 33 cl" required autofocus />
            <flux:input wire:model="uniteNouveau" label="Ce qu’on compte" placeholder="bouteille" />
            <div class="grid grid-cols-[1fr_6rem] gap-2">
                <flux:input wire:model="conditionnementNouveau" label="Ce code correspond à" placeholder="Caisse de 24" />
                <flux:input wire:model="unitesNouveau" label="Articles" inputmode="numeric" />
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button>Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Créer et ajouter</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
