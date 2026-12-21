{{-- Une plage dans une liste du gestionnaire : quand, quel amphi, combien de réservations. $p = PlageAmphi (avec amphi et reservations). --}}
@php($actives = $p->reservations->filter(fn ($r) => $r->statut->occupe()))
@php($attente = $p->reservations->where('statut', \App\Domaines\Amphis\StatutReservation::EnAttente)->count())
<a href="{{ route('service.amphis.plage', $p) }}" wire:navigate class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-ligne py-3 hover:bg-surface-2" data-test="ligne-plage" wire:key="plage-{{ $p->id }}">
    <span class="min-w-[min(12rem,100%)] flex-1">
        <span class="block font-medium">{{ \Illuminate\Support\Str::ucfirst(\App\Domaines\Amphis\Horloge::jour($p->debut)) }}, <span class="tabular-nums">{{ \App\Domaines\Amphis\Horloge::heure($p->debut) }} à {{ \App\Domaines\Amphis\Horloge::heure($p->fin) }}</span></span>
        <span class="block text-texte-doux">{{ $p->amphi->nom }}@if ($p->titre), {{ $p->titre }}@endif</span>
    </span>
    @if ($p->estAnnulee())
        <flux:badge size="sm" color="red">Annulée</flux:badge>
    @else
        <span class="tabular-nums text-texte-doux">{{ $actives->count() }} réservation(s)</span>
        @if ($attente > 0)<flux:badge size="sm" color="amber" data-test="en-attente">{{ $attente }} à confirmer</flux:badge>@endif
    @endif
    <flux:icon.chevron-right class="size-5 text-texte-doux" />
</a>
