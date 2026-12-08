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

        @if ($peutBuquer)
            <a href="{{ route('service.caisse') }}" wire:navigate class="group flex items-center gap-4 rounded-panneau bg-marque p-5 text-marque-texte transition active:scale-[0.99]" data-test="ouvrir-la-caisse">
                <span class="flex size-12 items-center justify-center rounded-2xl bg-white/20">
                    <flux:icon.shopping-bag class="size-6" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-lg font-semibold tracking-tight">Ouvrir la caisse</span>
                    <span class="block text-sm opacity-80">Buquer pour {{ $appartenance->role->pians->nom }}, sans PIN : c’est toi qui sers.</span>
                </span>
                <flux:icon.chevron-right class="size-5 opacity-70 transition group-hover:translate-x-0.5" />
            </a>
        @endif

        <flux:card>
            <flux:heading>Tes permissions dans ce rôle</flux:heading>
            <ul class="mt-2 list-disc pl-6 text-sm">
                @forelse ($permissions as $permission)
                    <li>{{ $permission->libelle() }}</li>
                @empty
                    <li>Aucune pour l’instant.</li>
                @endforelse
            </ul>
            <flux:text class="mt-4">Les autres outils (panneau harpag’s, trésorerie, stock…) arrivent avec les prochaines étapes de la refonte.</flux:text>
        </flux:card>

        @can('gerer-role', $appartenance->role)
            <div>
                <flux:button :href="route('roles.gestion', $appartenance->role)" wire:navigate icon="users">Gérer le rôle {{ $appartenance->role->nom }}</flux:button>
            </div>
        @endcan
    @endif
</div>
