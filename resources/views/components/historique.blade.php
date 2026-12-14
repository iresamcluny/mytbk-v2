@props(['lignes'])
<ul class="mt-3 divide-y divide-ligne text-sm ">
    @forelse ($lignes as $ligne)
        <li class="flex min-w-0 flex-wrap gap-x-3 py-2">
            <span class="text-texte-doux">{{ \App\Domaines\Amphis\Horloge::afficher($ligne->created_at, 'd/m/Y H:i') }}</span>
            <span class="font-medium">{{ $ligne->action }}</span>
            <span>par {{ $ligne->auteur?->nomAffiche() ?? 'le système' }}</span>
            @if ($ligne->details)
                <code class="min-w-0 basis-full break-all text-xs text-texte-doux" data-test="historique-details">{{ json_encode($ligne->details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</code>
            @endif
        </li>
    @empty
        <li class="py-2 text-texte-doux">Rien pour l’instant.</li>
    @endforelse
</ul>
