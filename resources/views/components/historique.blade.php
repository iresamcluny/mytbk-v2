@props(['lignes'])
<ul class="mt-3 divide-y divide-ligne text-sm ">
    @forelse ($lignes as $ligne)
        <li class="flex flex-wrap gap-x-3 py-2">
            <span class="text-texte-doux">{{ $ligne->created_at->format('d/m/Y H:i') }}</span>
            <span class="font-medium">{{ $ligne->action }}</span>
            <span>par {{ $ligne->auteur?->nomAffiche() ?? 'le système' }}</span>
            @if ($ligne->details)
                <code class="text-xs text-texte-doux">{{ json_encode($ligne->details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</code>
            @endif
        </li>
    @empty
        <li class="py-2 text-texte-doux">Rien pour l’instant.</li>
    @endforelse
</ul>
