@props(['lignes'])
{{-- L'historique en phrases : voir App\Domaines\Historique\LectureHistorique. --}}
@php
    $noms = \App\Domaines\Historique\LectureHistorique::nomsDesPg($lignes);
@endphp
<ul class="mt-3 divide-y divide-ligne text-sm">
    @forelse ($lignes as $ligne)
        <li class="flex min-w-0 flex-col gap-0.5 py-2.5" data-test="historique-ligne">
            <span class="font-medium" data-test="historique-action">{{ \App\Domaines\Historique\LectureHistorique::phrase($ligne) }}</span>
            @foreach (\App\Domaines\Historique\LectureHistorique::details($ligne, $noms) as $detail)
                <span class="min-w-0 break-words text-texte-doux" data-test="historique-details">{{ \App\Domaines\Annuaire\Fams156::phrase($detail) }}</span>
            @endforeach
            <span class="text-xs text-texte-doux">{{ \App\Domaines\Amphis\Horloge::afficher($ligne->created_at, 'd/m/Y H:i') }}, par {{ $ligne->auteur?->nomEnHtml() ?? 'le système' }}</span>
        </li>
    @empty
        <li class="py-2 text-texte-doux">Rien pour l’instant.</li>
    @endforelse
</ul>
