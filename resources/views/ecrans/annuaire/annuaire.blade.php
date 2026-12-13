<div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
    <flux:heading size="xl">Annuaire <x-info>Qui est dans quel rôle, même un rôle sans droit particulier. Tape un début de rôle, une buque, un nom, un prénom, une fam’s ou une prom’s : les meilleurs résultats sont en premier. Le numéro n’apparaît que si le PG ne l’a pas masqué.</x-info></flux:heading>

    <div class="flex flex-col gap-3">
        <flux:input wire:model.live.debounce.250ms="recherche" type="search" icon="magnifying-glass" placeholder="Un rôle, une buque, un nom, une fam’s…" aria-label="Chercher dans l’annuaire" autofocus data-test="recherche-annuaire" />
        <flux:select wire:model.live="tri" variant="listbox" label="Trier par" class="max-w-56" data-test="tri-annuaire">
            @if ($recherche !== '')<flux:select.option value="pertinence">Pertinence</flux:select.option>@endif
            <flux:select.option value="grade">Grade dans le rôle</flux:select.option>
            <flux:select.option value="promo">Prom’s</flux:select.option>
        </flux:select>
    </div>

    <div class="flex flex-col gap-1" data-test="resultats">
        @if ($resultats !== null)
            @forelse ($resultats as $r)
                @if ($r['type'] === 'role')
                    @include('ecrans.annuaire._role', ['role' => $r['objet'], 'ouvert' => true])
                @else
                    @include('ecrans.annuaire._personne', ['p' => $r['objet']])
                @endif
            @empty
                <flux:text>Rien ne correspond. Essaie le début d’un nom, une buque ou une fam’s.</flux:text>
            @endforelse
        @else
            @foreach ($roles as $role)
                @include('ecrans.annuaire._role', ['role' => $role, 'ouvert' => false])
            @endforeach
        @endif
    </div>
</div>
