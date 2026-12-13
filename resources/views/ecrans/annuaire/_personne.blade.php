<div class="flex flex-col gap-1 border-b border-ligne py-2" data-test="personne">
    <p class="font-medium">{{ $p->nomAffiche() }}</p>
    <p class="text-sm text-texte-doux">{{ $p->prenom }} {{ $p->nom }} · fam’s {{ $p->fams }} · prom’s {{ $p->promo }}</p>
    @if ($tel = $telephones->visible($p))
        <p class="text-sm"><a href="tel:{{ preg_replace('/[^0-9+]/', '', $tel) }}" class="underline" data-test="telephone">{{ $tel }}</a></p>
    @endif
    @if ($p->appartenances->isNotEmpty())
        <p class="text-sm text-texte-doux" data-test="roles-personne">
            @foreach ($p->appartenances->sortBy('role.nom') as $m){{ $loop->first ? '' : ' · ' }}{{ $m->role->nom }} ({{ $m->niveau->nom }})@endforeach
        </p>
    @endif
</div>
