<div class="flex max-w-xl flex-col gap-6">
    <flux:heading size="xl">Mon PIN serveur</flux:heading>

    @if (! $this->peutAvoirUnPin())
        <flux:text>Le PIN sert à buquer en caisse. Tu en auras un quand un de tes rôles te donnera le droit de buquer.</flux:text>
    @else
        <flux:text>Tu le tapes en caisse à chaque buquage : c’est ce qui dit que c’est toi qui as servi. Ne le donne à personne.</flux:text>

        @if ($pinAffiche)
            <flux:card class="text-center">
                <flux:subheading>Ton nouveau PIN</flux:subheading>
                <p class="my-3 font-mono text-5xl tracking-[0.4em]" data-test="pin">{{ $pinAffiche }}</p>
                <flux:text>Note-le maintenant : il ne sera plus jamais affiché. L’ancien ne marche plus.</flux:text>
            </flux:card>
        @else
            @if ($pg->pin_genere_le)
                <flux:text>PIN généré le {{ $pg->pin_genere_le->format('d/m/Y à H:i') }}. Oublié ? Génère-en un nouveau.</flux:text>
            @endif
            <div>
                <flux:button wire:click="generer" wire:confirm="Générer un nouveau PIN ? L’ancien ne marchera plus." variant="primary">
                    {{ $pg->pin_genere_le ? 'Générer un nouveau PIN' : 'Générer mon PIN' }}
                </flux:button>
            </div>
        @endif
    @endif
</div>
