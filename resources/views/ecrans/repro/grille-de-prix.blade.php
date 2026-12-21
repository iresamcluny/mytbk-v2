{{--
    Grille de prix du Repro d'un bar : une feuille par format, couleur et
    recto/verso, puis les options. Logique : App\Domaines\Repro\Repro.
--}}
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Prix du Repro de {{ $bar->nom }} <x-info tuto="regler-les-prix-du-repro" /></flux:heading>
        <flux:text>Le prix d’une feuille (une feuille recto-verso compte pour une). Laisse vide pour ne pas vendre la ligne : elle disparaît de la caisse.</flux:text>
    </div>

    @if (session('message'))
        <flux:callout icon="check-circle" data-test="message">
            <flux:callout.heading>{{ session('message') }}</flux:callout.heading>
        </flux:callout>
    @endif

    @error('prix')
        <flux:callout icon="exclamation-triangle" variant="danger"><flux:callout.heading>{{ $message }}</flux:callout.heading></flux:callout>
    @enderror

    <form wire:submit="enregistrer" class="flex flex-col gap-6">
        @foreach ($formats as $f => $format)
            <section class="bloc flex flex-col gap-3" wire:key="format-{{ $f }}">
                <flux:heading>{{ $format }}</flux:heading>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($couleurs as $c => $couleur)
                        @foreach ($faces as $v => $face)
                            <flux:input wire:model="prix.{{ $f }}-{{ $c }}-{{ $v }}" :label="$couleur.', '.mb_strtolower($face)" placeholder="0,10" inputmode="decimal" suffix="€" data-test="prix-{{ $f }}-{{ $c }}-{{ $v }}" />
                        @endforeach
                    @endforeach
                </div>
            </section>
        @endforeach

        <section class="bloc flex flex-col gap-3">
            <flux:heading>Options (prix à la pièce)</flux:heading>
            <div class="grid gap-3 sm:grid-cols-3">
                @foreach ($options as $o => $option)
                    <flux:input wire:model="prix.option-{{ $o }}" :label="$option" placeholder="0,50" inputmode="decimal" suffix="€" data-test="prix-option-{{ $o }}" />
                @endforeach
            </div>
        </section>

        <x-sauvegarde>
            <flux:button type="submit" variant="primary" x-on:click="demander()" data-test="enregistrer-grille">Enregistrer</flux:button>
        </x-sauvegarde>
    </form>
</div>
