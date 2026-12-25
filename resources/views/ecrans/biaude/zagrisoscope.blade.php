{{--
    Le Zagrisoscope : les biaudes montrées par les PG (Livewire\Biaude\Zagrisoscope).
    La carte d'une biaude : _biaude-montree.blade.php.
--}}
<div class="mx-auto flex w-full max-w-6xl flex-col gap-6" data-test="zagrisoscope">
    <div class="flex flex-wrap items-center gap-3">
        <flux:heading size="xl" class="flex-1">Zagrisoscope</flux:heading>
        <flux:button variant="primary" :href="route('qveur.biaude')" wire:navigate data-test="montrer-la-mienne">Montrer la mienne</flux:button>
    </div>

    @if ($duMois)
        <section class="bloc" data-test="biaude-du-mois">
            <flux:heading>Biaude du mois</flux:heading>
            <a href="{{ route('qveur.biaude.vue', $duMois->apparence->jeton) }}" class="lien-action" wire:navigate>
                {{ $duMois->pg->nomAffiche() }}<flux:icon.chevron-right class="size-5 shrink-0" />
            </a>
        </section>
    @endif

    <div class="flex flex-col gap-3">
        <div class="flex flex-wrap gap-2" role="group" aria-label="Vues rapides">
            @foreach (['' => 'Toutes'] + $this->vues() as $cle => $nom)
                <flux:button size="sm" :variant="$vue === $cle ? 'primary' : 'outline'" wire:click="choisirLaVue('{{ $cle }}')" aria-pressed="{{ $vue === $cle ? 'true' : 'false' }}" data-test="vue-{{ $cle ?: 'toutes' }}">{{ $nom }}</flux:button>
            @endforeach
        </div>
        <div class="grid gap-3 sm:grid-cols-3">
            <flux:input wire:model.live.debounce.300ms="recherche" label="Buque ou fam’s" icon="magnifying-glass" autocomplete="off" data-test="recherche" />
            <flux:select wire:model.live="proms" label="Prom’s" data-test="proms">
                <flux:select.option value="">Toutes</flux:select.option>
                @foreach ($toutesLesProms as $p)
                    <flux:select.option value="{{ $p }}">{{ $p }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="bande" label="Bande" data-test="bande">
                <flux:select.option value="">Toutes</flux:select.option>
                @foreach ($bandes as $cle => $nom)
                    <flux:select.option value="{{ $cle }}">{{ $nom }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    @if ($aComparer)
        <flux:callout icon="information-circle" data-test="a-comparer">Choisis une deuxième biaude à comparer.</flux:callout>
    @endif

    @if ($biaudes->isEmpty())
        <p class="text-texte-doux" data-test="aucune-biaude">Aucune biaude ici. Montre la tienne depuis « Ma Biaude », bulle « Apparences ».</p>
    @else
        <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($biaudes as $biaude)
                @include('ecrans.biaude._biaude-montree')
            @endforeach
        </ul>
        {{ $biaudes->links() }}
    @endif
</div>
