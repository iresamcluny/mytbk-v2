@props(['anciens', 'nomsDesBars'])

{{-- Lignes reprises de l'ancien Buqueur (HistoriqueDuPg::anciens). Lecture seule. --}}
<div class="divide-y divide-ligne">
    @foreach ($anciens as $l)
        @php($b = $l['ligne'])
        <div class="flex items-start gap-3 py-3 text-sm" wire:key="ancien-{{ $l['entite']->value }}-{{ $b->id }}" data-test="ancien-buquage">
            <span class="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-2">
                <x-pastille-compte :entite="$l['entite']" :libelle="$nomsDesBars[$b->pians_id] ?? null" />
                <span class="break-words text-texte-doux">{{ $b->description ?: 'Buquage' }}</span>
                <span class="text-xs text-texte-doux">{{ \App\Domaines\Amphis\Horloge::afficher($b->effectue_le, 'd/m/Y H:i') }}</span>
            </span>
            <span class="shrink-0 tabular-nums">{{ $b->montant_centimes > 0 ? '+' : '' }}{{ \App\Domaines\Argent\Montant::formater($b->montant_centimes) }}</span>
        </div>
    @endforeach
</div>
