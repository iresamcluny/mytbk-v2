<div class="mx-auto flex max-w-md flex-col gap-6 px-6 pt-24">
    <flux:heading size="xl">Enregistrer ce PC comme caisse</flux:heading>
    <flux:text>Un admin iresam génère un code dans « Bars, services et caisses ». Tape-le ici : ce navigateur devient la caisse du local.</flux:text>
    <form wire:submit="enregistrer" class="flex flex-col gap-4">
        <flux:input wire:model="code" label="Code" placeholder="ABCD-EFGH" autofocus autocomplete="off" />
        <flux:button type="submit" variant="primary">Enregistrer</flux:button>
    </form>
</div>
