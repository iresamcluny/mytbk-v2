@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6" @if ($comptes) data-sans-rafraichir @endif>
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Inventaire : {{ $bar->nom }} <x-info tuto="faire-un-inventaire" /></flux:heading>
        <flux:text>Compte ce qu’il y a vraiment, à la main ou au scan. Un article laissé vide n’est pas compté.</flux:text>
    </div>

    @include('ecrans.stock._onglets')

    @if (session('message'))
        <flux:callout icon="check-circle" :heading="session('message')" />
    @endif

    @if ($resultat)
        <flux:card class="flex flex-col gap-3" data-test="resultat-inventaire">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <flux:heading size="lg">Inventaire enregistré</flux:heading>
                <flux:button size="sm" wire:click="annuler({{ $resultat['inventaire']->id }})" wire:confirm="Annuler cet inventaire ? Le stock reviendra comme avant.">Annuler cet inventaire</flux:button>
            </div>
            @if ($resultat['ecarts']->isEmpty())
                <flux:text>Aucun écart : le stock théorique était juste.</flux:text>
            @else
                <ul class="flex flex-col gap-1 text-sm">
                    @foreach ($resultat['ecarts'] as $e)
                        <li class="flex justify-between">
                            <span>{{ $e->article->nom }}</span>
                            <span @class(['tabular-nums font-medium', 'text-danger' => $e->quantite < 0])>{{ $e->quantite > 0 ? '+' : '' }}{{ $e->quantite }}</span>
                        </li>
                    @endforeach
                </ul>
                <flux:text>Écart valorisé : <strong @class(['tabular-nums', 'text-danger' => $resultat['valeur'] < 0])>{{ $m($resultat['valeur']) }}</strong></flux:text>
            @endif
        </flux:card>
    @endif

    <flux:card class="flex flex-col gap-4">
        <x-champ-scan action="scanner" label="Compter au scan" />
        <flux:error name="scan" />
    </flux:card>

    <flux:card class="p-0!">
        <flux:error name="inventaire" class="px-5 pt-4" />
        <flux:table data-cartes="carte">
            <flux:table.columns>
                <flux:table.column class="pl-5!">Article</flux:table.column>
                <flux:table.column align="end">Théorique</flux:table.column>
                <flux:table.column align="end">Compté</flux:table.column>
                <flux:table.column align="end">Écart</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($etat as $l)
                    @php($id = $l['article']->id)
                    @php($compte = $comptes[$id] ?? '')
                    {{-- Le stock au moment du comptage : une vente faite depuis n'est pas un écart. --}}
                    @php($theorique = $l['quantite'] + ($compte === '' ? 0 : ($vendus[$id] ?? 0)))
                    @php($ecart = $compte === '' ? null : (int) $compte - $theorique)
                    <flux:table.row :key="'inv-'.$id">
                        <flux:table.cell class="pl-5!">{{ $l['article']->nom }} <span class="text-texte-doux">({{ $l['article']->unite }})</span></flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums" data-label="Théorique">{{ $theorique }}</flux:table.cell>
                        <flux:table.cell align="end" data-label="Compté">
                            <input type="number" min="0" inputmode="numeric" wire:model.live.debounce.400ms="comptes.{{ $id }}" class="w-20 rounded-md border border-ligne bg-transparent px-2 py-1 text-right tabular-nums" aria-label="Compté : {{ $l['article']->nom }}" data-test="compte-{{ $id }}" />
                        </flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums" data-label="Écart">
                            @if ($ecart !== null)
                                <span @class(['font-medium', 'text-danger' => $ecart < 0])>{{ $ecart > 0 ? '+' : '' }}{{ $ecart }}</span>
                                @if ($ecart !== 0 && isset($prix[$id]))
                                    <span class="text-xs text-texte-doux">({{ $m($ecart * $prix[$id]) }})</span>
                                @endif
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
        <div class="flex justify-end gap-2 border-t border-ligne p-4">
            <flux:button wire:click="recommencer" wire:confirm="Effacer tous les comptages en cours ?">Recommencer</flux:button>
            <flux:button variant="primary" wire:click="valider" wire:confirm="Valider l’inventaire ? Les écarts seront enregistrés." data-test="valider-inventaire">Valider l’inventaire</flux:button>
        </div>
    </flux:card>
</div>
