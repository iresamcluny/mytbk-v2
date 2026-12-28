@props(['possibles', 'public'])
{{-- « Qui est visé ? » : avec le trait App\Livewire\Ciblage\ChoisitDesCibles. --}}
<div {{ $attributes->class('flex flex-col gap-4') }}>
    <flux:radio.group wire:model.live="public" aria-label="Qui est visé ?" data-test="public">
        <flux:radio value="tous" label="Tout le monde" />
        <flux:radio value="cibles" label="Seulement…" />
    </flux:radio.group>
    @if ($public === 'cibles')
        <div class="flex flex-col gap-4" data-test="cibles">
            <flux:checkbox.group wire:model="promos" label="Promos">
                @foreach ($possibles['promos'] as $promo)
                    <flux:checkbox :value="$promo" :label="$promo" wire:key="promo-{{ $promo }}" />
                @endforeach
            </flux:checkbox.group>
            @if (count($possibles['niveaux']))
                <flux:checkbox.group wire:model="niveaux" label="Responsabilités (dans n’importe quel rôle)">
                    @foreach ($possibles['niveaux'] as $niveau)
                        <flux:checkbox :value="$niveau" :label="$niveau" wire:key="niveau-{{ md5($niveau) }}" />
                    @endforeach
                </flux:checkbox.group>
            @endif
            <flux:checkbox.group wire:model="roles" label="Rôles (boquettes)">
                @foreach ($possibles['roles'] as $r)
                    <flux:checkbox :value="$r->id" :label="$r->nom" wire:key="role-{{ $r->id }}" />
                @endforeach
            </flux:checkbox.group>
            <flux:checkbox.group wire:model="groupes" label="Groupes">
                @foreach ($possibles['groupes'] as $g)
                    <flux:checkbox :value="$g->id" :label="$g->nom" wire:key="groupe-{{ $g->id }}" />
                @endforeach
            </flux:checkbox.group>
        </div>
    @endif
</div>
