{{-- Une biaude du Zagrisoscope ($biaude, $moi, $modere) : de face et de dos, à qui elle est, et ce qu'on peut en faire. --}}
@php
    $sienne = $biaude->pg_id === $moi->id;
    $adresse = route('qveur.biaude.vue', $biaude->apparence->jeton);
    $nom = $biaude->pg->nomAffiche();
@endphp
<li class="flex min-w-0 flex-col gap-3 rounded-lg border border-ligne bg-surface p-3" wire:key="biaude-{{ $biaude->id }}" data-test="biaude-montree">
    <a href="{{ $adresse }}" wire:navigate class="zagrisoscope-image" aria-label="Voir en 3D la biaude de {{ $nom }}">
        <img src="{{ route('qveur.biaude.partages.image', [$biaude->apparence->jeton, 'vignette', 'v' => $biaude->apparence->updated_at->timestamp]) }}" alt="" loading="lazy" width="640" height="400">
    </a>
    <div class="flex items-start gap-2">
        <div class="min-w-0 flex-1">
            <div class="font-semibold break-words">{{ $biaude->pg->nomEnHtml() }}</div>
            <div class="text-sm text-texte-doux">{{ $biaude->nomDeLaBande() ?? 'Bande non précisée' }}</div>
        </div>
        <flux:button
            size="sm"
            :variant="$biaude->aimee ? 'primary' : 'outline'"
            icon="heart"
            wire:click="aimer({{ $biaude->id }})"
            :disabled="$sienne"
            aria-pressed="{{ $biaude->aimee ? 'true' : 'false' }}"
            aria-label="J’aime la biaude de {{ $nom }} ({{ $biaude->jaime_count }})"
            data-test="aimer"
        >{{ $biaude->jaime_count }}</flux:button>
    </div>
    <div class="flex flex-wrap gap-2">
        <flux:button size="sm" wire:click="comparer({{ $biaude->id }})" aria-pressed="{{ in_array($biaude->id, $aComparer) ? 'true' : 'false' }}" :variant="in_array($biaude->id, $aComparer) ? 'primary' : 'outline'" data-test="comparer">Comparer</flux:button>
        @if ($biaude->inspirer && ! $sienne)
            <flux:button size="sm" :href="route('qveur.biaude', ['inspiration' => $biaude->id])" wire:navigate data-test="s-inspirer">S’en inspirer</flux:button>
        @endif
        @if ($sienne || $modere)
            <flux:button size="sm" variant="ghost" wire:click="retirer({{ $biaude->id }})" data-test="retirer">{{ $aRetirer === $biaude->id ? 'Confirmer' : 'Retirer' }}</flux:button>
            @if ($aRetirer === $biaude->id)
                <flux:button size="sm" variant="ghost" wire:click="garder" data-test="garder">Annuler</flux:button>
            @endif
        @endif
    </div>
</li>
