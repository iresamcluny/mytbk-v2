<div class="mx-auto flex w-full max-w-3xl flex-col gap-5" x-data="repliables">
    <flux:heading size="xl">Annuaire <x-info tuto="trouver-un-pg">Qui est dans quel rôle, même un rôle sans droit particulier. Tape un début de rôle, une buque, un nom, une fam’s ou une prom’s : les meilleurs résultats sont en premier, et ce qui correspond est surligné. Une fam’s seule (« 93 ») ne montre que cette fam’s. Le numéro n’apparaît que si le PG ne l’a pas masqué.</x-info></flux:heading>

    <flux:input wire:model.live.debounce.250ms="recherche" type="search" icon="magnifying-glass" placeholder="Rôle, buque, nom, fam’s…" aria-label="Chercher dans l’annuaire" autofocus data-test="recherche-annuaire" />

    @php
        $nombre = $resultats !== null ? $resultats->count() : $roles->count();
        $libelle = $resultats !== null
            ? ($nombre > 1 ? $nombre.' résultats' : ($nombre === 1 ? '1 résultat' : ''))
            : ($nombre > 1 ? $nombre.' rôles' : $nombre.' rôle');
    @endphp
    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
        <flux:text class="tabular-nums" role="status" data-test="nombre-resultats">{{ $libelle }}</flux:text>
        {{-- Plusieurs rôles ouverts : un bouton pour repartir d'une liste courte. --}}
        @if ($resultats === null)
            <flux:button size="sm" variant="ghost" class="ms-auto" x-show="!toutEstReplie()" x-cloak x-on:click="toutReplier()" data-test="tout-replier">Tout replier</flux:button>
        @endif
        <flux:radio.group wire:model.live="tri" variant="segmented" size="sm" aria-label="Trier par" data-test="tri-annuaire">
            @if ($recherche !== '')<flux:radio value="pertinence" label="Pertinence" />@endif
            <flux:radio value="grade" label="Grade" />
            <flux:radio value="promo" label="Prom’s" />
        </flux:radio.group>
    </div>

    <div>
        {{-- Pendant la recherche, la liste reste à l'écran, juste estompée : rien ne saute sous le doigt. --}}
        <div class="flex flex-col divide-y divide-ligne border-y border-ligne transition-opacity duration-150" wire:loading.class="opacity-60" wire:target="recherche,tri" data-test="resultats">
            @if ($resultats !== null)
                @forelse ($resultats as $r)
                    @if ($r['type'] === 'role')
                        @include('ecrans.annuaire._role', ['role' => $r['objet'], 'ouvert' => true])
                    @else
                        @include('ecrans.annuaire._personne', ['p' => $r['objet'], 'niveau' => null])
                    @endif
                @empty
                    <flux:text class="py-4">Rien ne correspond. Essaie le début d’un nom, une buque ou une fam’s.</flux:text>
                @endforelse
            @else
                @foreach ($roles as $role)
                    @include('ecrans.annuaire._role', ['role' => $role, 'ouvert' => false])
                @endforeach
            @endif
        </div>
    </div>
</div>
