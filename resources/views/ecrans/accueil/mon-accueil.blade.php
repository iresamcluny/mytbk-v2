<section class="w-full">
    @include('partials.settings-heading', ['tuto' => 'personnaliser-mon-accueil'])

    <x-settings.layout heading="Mon accueil" subheading="Mets en avant ce que tu utilises, cache le reste. Rien ne change pour les autres.">
        @if (session('message'))
            <flux:text class="mb-4 text-succes" data-test="message">{{ session('message') }}</flux:text>
        @endif

        <div class="flex flex-col gap-8">
            <div data-test="raccourcis">
                <flux:heading>Mes raccourcis</flux:heading>
                <flux:text class="mb-3">Des boutons en haut de ton accueil, dans l’ordre que tu veux.</flux:text>

                @if ($choisis === [])
                    <flux:text size="sm" data-test="aucun-raccourci">Aucun raccourci pour l’instant.</flux:text>
                @else
                    <ul class="divide-y divide-ligne/60 rounded-lg border border-ligne">
                        @foreach ($choisis as $position => $cle)
                            <li class="flex items-center gap-2 px-3 py-1.5" wire:key="choisi-{{ $cle }}" data-test="raccourci-choisi">
                                <span class="min-w-0 flex-1 truncate">{{ $catalogue[$cle]['libelle'] }}</span>
                                <flux:button size="sm" variant="ghost" icon="chevron-up" class="zone-tactile" wire:click="monter({{ $position }})" :disabled="$position === 0" aria-label="Monter {{ $catalogue[$cle]['libelle'] }}" />
                                <flux:button size="sm" variant="ghost" icon="chevron-down" class="zone-tactile" wire:click="descendre({{ $position }})" :disabled="$loop->last" aria-label="Descendre {{ $catalogue[$cle]['libelle'] }}" />
                                <flux:button size="sm" variant="ghost" icon="x-mark" class="zone-tactile" wire:click="retirer('{{ $cle }}')" aria-label="Retirer {{ $catalogue[$cle]['libelle'] }}" data-test="retirer-{{ $cle }}" />
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($proposes)
                    <flux:text size="sm" class="mb-2 mt-4">Ajouter :</flux:text>
                    <div class="flex flex-wrap gap-2" data-test="proposes">
                        @foreach ($proposes as $cle => $r)
                            <flux:button size="sm" icon="plus" wire:click="ajouter('{{ $cle }}')" data-test="ajouter-{{ $cle }}">{{ $r['libelle'] }}</flux:button>
                        @endforeach
                    </div>
                @endif
            </div>

            <div data-test="disposition">
                <flux:heading>Comment les afficher</flux:heading>
                <flux:radio.group wire:model="disposition" class="mt-2">
                    @foreach ($dispositions as $cle => $libelle)
                        <flux:radio value="{{ $cle }}" :label="$libelle" data-test="disposition-{{ $cle }}" />
                    @endforeach
                </flux:radio.group>
            </div>

            <div data-test="blocs">
                <flux:heading>Ce que je vois</flux:heading>
                <flux:text class="mb-3">Décoche ce que tu ne veux pas sur ton accueil. Les alertes (compte bloqué, négatif, annonces, sondages à voter) restent toujours affichées.</flux:text>
                <div class="flex flex-col gap-3">
                    @foreach ($blocs as $cle => $libelle)
                        <flux:checkbox wire:model="blocsCaches" value="{{ $cle }}" :label="'Cacher : '.$libelle" data-test="cacher-{{ $cle }}" />
                    @endforeach
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <x-sauvegarde><flux:button variant="primary" wire:click="enregistrer" x-on:click="demander()" data-test="enregistrer">Enregistrer</flux:button></x-sauvegarde>
                <flux:button variant="ghost" wire:click="toutRemettre" data-test="tout-remettre">Tout remettre comme avant</flux:button>
            </div>
        </div>
    </x-settings.layout>
</section>
