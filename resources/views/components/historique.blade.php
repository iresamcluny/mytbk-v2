@props(['lignes'])
<ul class="mt-3 divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
    @forelse ($lignes as $ligne)
        <li class="flex flex-wrap gap-x-3 py-2">
            <span class="text-zinc-500">{{ $ligne->created_at->format('d/m/Y H:i') }}</span>
            <span class="font-medium">{{ $ligne->action }}</span>
            <span>par {{ $ligne->auteur?->nomAffiche() ?? 'le système' }}</span>
            @if ($ligne->details)
                <code class="text-xs text-zinc-500">{{ json_encode($ligne->details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</code>
            @endif
        </li>
    @empty
        <li class="py-2 text-zinc-500">Rien pour l’instant.</li>
    @endforelse
</ul>
