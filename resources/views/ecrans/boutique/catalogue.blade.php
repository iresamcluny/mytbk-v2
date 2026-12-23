<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Catalogue de l’e-boutique</flux:heading>
        <flux:text class="texte-lu">Un article à 0 de stock, ou masqué, est invisible des acheteurs. Un article déjà commandé ne se supprime pas : on le masque.</flux:text>
    </div>

    @if ($message)
        <flux:callout :variant="$message['type'] === 'erreur' ? 'danger' : 'success'" :icon="$message['type'] === 'erreur' ? 'x-circle' : 'check-circle'" :heading="$message['texte']" data-test="message" />
    @endif

    <form wire:submit="ajouter" class="flex flex-col gap-3 rounded-xl border border-ligne p-4" data-cadre data-test="nouvel-article">
        <flux:heading size="lg">Ajouter un article</flux:heading>
        <div class="flex flex-wrap items-end gap-2">
            <flux:input wire:model="nom" label="Nom" class="sm:max-w-64" data-test="nom" />
            <flux:input wire:model="prix" label="Prix (€)" inputmode="decimal" class="sm:max-w-32" data-test="prix" />
            <flux:input wire:model="stock" type="number" min="0" label="Stock" class="sm:max-w-32" data-test="stock" />
        </div>
        <flux:input type="file" wire:model="nouvelleImage" accept="image/jpeg,image/png,image/webp" label="Image (facultatif)" data-test="image" />
        <div>
            <flux:button type="submit" variant="primary" icon="plus" data-test="ajouter">Ajouter</flux:button>
        </div>
    </form>

    <section class="flex flex-col gap-3" data-test="articles">
        @forelse ($articles as $a)
            <div class="flex flex-col gap-3 rounded-lg border border-ligne p-3" wire:key="article-{{ $a->id }}" data-cadre data-test="article">
                <div class="flex flex-wrap items-end gap-2">
                    <div class="flex size-16 items-center justify-center rounded-md bg-surface-2">
                        @if ($a->adresseImage())
                            <img src="{{ $a->adresseImage() }}" alt="" class="size-full object-contain">
                        @else
                            <flux:icon name="shopping-bag" class="size-7 text-texte-doux" />
                        @endif
                    </div>
                    <flux:input wire:model="edition.{{ $a->id }}.nom" label="Nom" class="sm:max-w-64" data-test="edit-nom" />
                    <flux:input wire:model="edition.{{ $a->id }}.prix" label="Prix (€)" inputmode="decimal" class="sm:max-w-28" data-test="edit-prix" />
                    <flux:input wire:model="edition.{{ $a->id }}.stock" type="number" min="0" label="Stock" class="sm:max-w-28" data-test="edit-stock" />
                </div>
                <flux:checkbox wire:model="edition.{{ $a->id }}.actif" label="Visible des acheteurs (quand il reste du stock)" data-test="edit-actif" />
                <flux:input type="file" wire:model="images.{{ $a->id }}" accept="image/jpeg,image/png,image/webp" aria-label="Changer l’image de {{ $a->nom }}" />
                <div class="flex flex-wrap gap-2">
                    <flux:button variant="primary" wire:click="enregistrer({{ $a->id }})" data-test="enregistrer">Enregistrer</flux:button>
                    @if ($a->image)
                        <flux:button wire:click="retirerImage({{ $a->id }})" data-test="retirer-image">Retirer l’image</flux:button>
                    @endif
                    @if (! $a->actif)
                        <flux:badge size="sm">Masqué</flux:badge>
                    @elseif ($a->stock === 0)
                        <flux:badge size="sm" data-test="rupture">Stock à 0 : invisible</flux:badge>
                    @endif
                </div>
            </div>
        @empty
            <flux:text data-test="vide">Aucun article : ajoute le premier ci-dessus.</flux:text>
        @endforelse
    </section>
</div>
