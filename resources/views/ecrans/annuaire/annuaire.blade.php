<div class="mx-auto flex w-full max-w-3xl flex-col gap-5" x-data="repliables">
    <flux:heading size="xl">Annuaire &amp; Vcard <x-info tuto="trouver-un-pg">Qui est dans quel rôle, même un rôle sans droit particulier. Tape un début de rôle, une buque, un nom, une fam’s ou une prom’s : les meilleurs résultats sont en premier, et ce qui correspond est surligné. Une fam’s seule (« 93 ») ne montre que cette fam’s. Le numéro n’apparaît que si le PG ne l’a pas masqué.</x-info></flux:heading>

    {{-- En tout premier : c'est ce que la plupart des PG viennent chercher ici.
         Un formulaire ordinaire : on coche, on télécharge un seul fichier. --}}
    <form method="GET" action="{{ route('qveur.vcard') }}" class="flex flex-col gap-3 rounded-panneau border border-ligne p-4" data-test="vcards" wire:ignore.self
        x-data="{ choisis: 0 }" x-on:change="choisis = $el.querySelectorAll('input:checked').length">
        <flux:heading>Ajouter des Vcards à mes contacts <x-info>Coche des prom’s ou des rôles, télécharge le fichier puis ouvre-le pour enregistrer les numéros dans ton téléphone. Les numéros masqués n’y sont pas.</x-info></flux:heading>
        <div class="flex flex-wrap gap-2">
            @forelse ($promos as $promo)
                <label class="flex min-h-11 items-center gap-2 rounded-lg border border-ligne px-3 text-sm" data-test="vcard-{{ $promo }}">
                    <input type="checkbox" name="promos[]" value="{{ $promo }}" class="size-4 accent-accent"> Prom’s {{ $promo }}
                </label>
            @empty
                <flux:text>Aucune prom’s dans l’annuaire pour l’instant.</flux:text>
            @endforelse
        </div>
        @if ($rolesPourVcards->isNotEmpty())
            <details wire:ignore.self>
                <summary class="min-h-11 cursor-pointer py-2.5 text-sm font-medium text-marque">Ou des rôles</summary>
                <div class="flex flex-wrap gap-2">
                    @foreach ($rolesPourVcards as $role)
                        <label class="flex min-h-11 min-w-0 items-center gap-2 rounded-lg border border-ligne px-3 text-sm" data-test="vcard-role-{{ $role->id }}">
                            <input type="checkbox" name="roles[]" value="{{ $role->id }}" class="size-4 accent-accent"> <span class="min-w-0 break-words">{{ $role->nom }}</span>
                        </label>
                    @endforeach
                </div>
            </details>
        @endif
        @if (session('vcard-vide'))
            <flux:callout variant="warning" icon="exclamation-triangle" :heading="session('vcard-vide')" data-test="vcard-vide" />
        @endif
        <div>
            <flux:button type="submit" variant="primary" icon="arrow-down-tray" x-bind:disabled="choisis === 0" data-test="ajouter-vcard">Télécharger</flux:button>
        </div>
    </form>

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
