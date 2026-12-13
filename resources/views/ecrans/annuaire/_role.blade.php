<details class="border-b border-ligne py-2" data-test="role" @if ($ouvert) open @endif>
    <summary class="flex cursor-pointer items-center justify-between gap-3">
        <span class="font-medium">{{ $role->nom }} <span class="text-sm font-normal text-texte-doux">· rôle</span></span>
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
