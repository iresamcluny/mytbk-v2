<div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
    <div>
        <flux:heading size="xl">Annuaire <x-info>Qui est dans quel rôle, même un rôle sans droit particulier. Cherche un rôle ou une personne (buque, fam’s, nom, prom’s). Le numéro n’apparaît que si le PG ne l’a pas masqué.</x-info></flux:heading>
    </div>

    <div class="flex flex-wrap items-end gap-3">
        <flux:input wire:model.live.debounce.300ms="recherche" type="search" icon="magnifying-glass" placeholder="Un rôle, une buque, un nom…" class="min-w-0 flex-1" data-test="recherche-annuaire" />
        <flux:select wire:model.live="tri" class="max-w-48" data-test="tri-annuaire" aria-label="Classer les membres">
            <flux:select.option value="grade">Par grade</flux:select.option>
            <flux:select.option value="promo">Par prom’s</flux:select.option>
        </flux:select>
    </div>

    @if ($recherche !== '')
        <section data-test="personnes" class="flex flex-col gap-2">
            <flux:heading>Personnes</flux:heading>
            @forelse ($personnes as $p)
                <div class="flex flex-col gap-1 border-b border-ligne py-2" data-test="personne">
                    <p class="font-medium">{{ $p->nomAffiche() }}</p>
                    <p class="text-sm text-texte-doux">{{ $p->prenom }} {{ $p->nom }}</p>
                    @if ($tel = $telephones->visible($p))
                        <p class="text-sm"><a href="tel:{{ preg_replace('/[^0-9+]/', '', $tel) }}" class="underline" data-test="telephone">{{ $tel }}</a></p>
                    @endif
                    @if ($p->appartenances->isNotEmpty())
                        <p class="text-sm text-texte-doux">
                            @foreach ($p->appartenances->sortBy('role.nom') as $m){{ $loop->first ? '' : ' · ' }}{{ $m->role->nom }} ({{ $m->niveau->nom }})@endforeach
                        </p>
                    @endif
                </div>
            @empty
                <flux:text>Personne ne correspond.</flux:text>
            @endforelse
        </section>
    @endif

    <section data-test="roles" class="flex flex-col gap-2">
        <flux:heading>Rôles</flux:heading>
        @forelse ($roles as $role)
            <details class="border-b border-ligne py-2" data-test="role" @if ($recherche !== '') open @endif>
                <summary class="flex cursor-pointer items-center justify-between gap-3">
                    <span class="font-medium">{{ $role->nom }}</span>
                    <span class="text-sm text-texte-doux">{{ $role->membres->count() }} {{ $role->membres->count() > 1 ? 'membres' : 'membre' }}</span>
                </summary>
                @if ($role->description)<p class="mt-1 text-sm text-texte-doux">{{ $role->description }}</p>@endif
                <ul class="mt-2 flex flex-col gap-2">
                    @forelse ($role->membres as $m)
                        <li class="flex flex-col gap-0.5" data-test="membre">
                            <span><span class="font-medium">{{ $m->pg->nomAffiche() }}</span> <span class="text-texte-doux">· {{ $m->niveau->nom }}</span></span>
                            <span class="text-sm text-texte-doux">{{ $m->pg->prenom }} {{ $m->pg->nom }}</span>
                            @if ($tel = $telephones->visible($m->pg))
                                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $tel) }}" class="text-sm underline" data-test="telephone">{{ $tel }}</a>
                            @endif
                        </li>
                    @empty
                        <li class="text-sm text-texte-doux">Personne dans ce rôle.</li>
                    @endforelse
                </ul>
            </details>
        @empty
            <flux:text>Aucun rôle ne correspond.</flux:text>
        @endforelse
    </section>
</div>
