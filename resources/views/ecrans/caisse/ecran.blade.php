<div class="flex min-h-[80vh] flex-col items-center justify-center gap-4 text-center">
    <flux:heading size="xl">{{ $caisse->nom }}</flux:heading>
    <flux:text>Ce PC est bien enregistré comme caisse de {{ $caisse->pians->nom }}.</flux:text>
    <flux:text>L’écran de buquage arrive avec l’étape 2 de la refonte.</flux:text>
</div>
