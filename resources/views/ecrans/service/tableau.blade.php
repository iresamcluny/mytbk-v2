<div class="flex flex-col gap-6">
    @if ($appartenance)
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <flux:heading size="xl">{{ $appartenance->role->nom }}</flux:heading>
                <flux:subheading>Mode service · niveau {{ $appartenance->niveau->nom }}</flux:subheading>
            </div>
            <form method="POST" action="{{ route('mode.pg') }}">
                @csrf
                <flux:button type="submit">Revenir au mode PG</flux:button>
            </form>
        </div>

        <flux:card>
            <flux:heading>Tes permissions dans ce rôle</flux:heading>
            <ul class="mt-2 list-disc pl-6 text-sm">
                @forelse ($permissions as $permission)
                    <li>{{ $permission->libelle() }}</li>
                @empty
                    <li>Aucune pour l’instant.</li>
                @endforelse
            </ul>
            <flux:text class="mt-4">Les outils (buqueur, panneau harpag’s, trésorerie…) arrivent avec les prochaines étapes de la refonte.</flux:text>
        </flux:card>

        @can('gerer-role', $appartenance->role)
            <div>
                <flux:button :href="route('roles.gestion', $appartenance->role)" wire:navigate icon="users">Gérer le rôle {{ $appartenance->role->nom }}</flux:button>
            </div>
        @endcan
    @endif
</div>
