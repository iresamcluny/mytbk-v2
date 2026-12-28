<div class="flex max-w-xl flex-col gap-6">
    <flux:heading size="xl">Mon PIN serveur <x-info tuto="creer-mon-pin-serveur" /></flux:heading>

    @if (! $this->peutAvoirUnPin())
        <flux:text>Tu auras un PIN quand un de tes rôles te donnera le droit de buquer.</flux:text>
    @else
        <flux:text>Tu le tapes en caisse à chaque buquage. Ne le donne à personne.</flux:text>

        @if ($pinAffiche)
            <flux:card class="text-center">
                <p class="my-3 font-mono text-5xl tracking-[0.4em]" data-test="pin">{{ $pinAffiche }}</p>
                <flux:text>Note-le maintenant, il ne sera plus affiché.{{ $remplaceUnAncien ? ' L’ancien ne marche plus.' : '' }}</flux:text>
            </flux:card>
        @else
            @if (\App\Domaines\Caisse\PinServeur::aRegenerer($pg))
                <flux:text class="text-danger" data-test="pin-a-regenerer">Ton PIN n’a plus la bonne longueur ({{ \App\Domaines\Caisse\PinServeur::longueur() }} chiffres) : il ne marche plus en caisse. Génère-en un nouveau.</flux:text>
            @endif
            @if ($pg->pin_genere_le)
                <flux:text>Généré le {{ $pg->pin_genere_le->format('d/m/Y') }}.</flux:text>
            @endif
            @error('pin')
                <flux:text class="text-danger" data-test="pin-trop-recent">{{ $message }}</flux:text>
            @enderror
            <div>
                <flux:button :wire:confirm="$pg->pin_genere_le ? 'Générer un nouveau PIN ? L’ancien ne marchera plus.' : null" wire:click="generer" variant="primary">
                    {{ $pg->pin_genere_le ? 'Générer un nouveau PIN' : 'Générer mon PIN' }}
                </flux:button>
            </div>
        @endif
    @endif
</div>
