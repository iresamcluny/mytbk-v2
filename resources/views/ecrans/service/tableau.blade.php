<div class="flex flex-col gap-6">
    @if ($appartenance)
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <flux:heading size="xl">{{ $appartenance->role->nom }}</flux:heading>
            </div>
            <form method="POST" action="{{ route('mode.pg') }}">
                @csrf
                <flux:button type="submit">Revenir au mode PG</flux:button>
            </form>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @if ($peutBuquer)
                <a href="{{ route('service.caisse') }}" wire:navigate class="group flex items-center gap-4 rounded-panneau bg-marque p-4 text-marque-texte transition hover:opacity-95" data-test="ouvrir-la-caisse">
                    <flux:icon.shopping-bag class="size-6 shrink-0" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">Ouvrir la caisse</span>
                    </span>
                    <flux:icon.chevron-right class="size-5 opacity-70" />
                </a>
            @endif
            @if ($peutPrendreCommande ?? false)
                <a href="{{ route('service.commandes.prise') }}" wire:navigate class="group flex items-center gap-4 rounded-panneau bg-marque p-4 text-marque-texte transition hover:opacity-95" data-test="ouvrir-prise-de-commande">
                    <flux:icon.ticket class="size-6 shrink-0" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">Prendre une commande</span>
                    </span>
                    <flux:icon.chevron-right class="size-5 opacity-70" />
                </a>
            @endif
            @if ($peutGererConsos)
                <a href="{{ route('service.consos') }}" wire:navigate class="group flex items-center gap-4 rounded-panneau border border-ligne p-4 transition hover:bg-surface-2" data-test="ouvrir-consos">
                    <flux:icon.squares-2x2 class="size-6 shrink-0 text-texte-doux" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">Consos et tuiles</span>
                    </span>
                    <flux:icon.chevron-right class="size-5 text-texte-doux" />
                </a>
            @endif
            @if ($peutCuisine ?? false)
                <a href="{{ route('service.commandes.cuisine') }}" wire:navigate class="group flex items-center gap-4 rounded-panneau bg-marque p-4 text-marque-texte transition hover:opacity-95" data-test="ouvrir-cuisine">
                    <flux:icon.fire class="size-6 shrink-0" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">Écran cuisine</span>
                    </span>
                    <flux:icon.chevron-right class="size-5 opacity-70" />
                </a>
            @endif
            @if ($peutGererOptions ?? false)
                <a href="{{ route('service.commandes.options') }}" wire:navigate class="group flex items-center gap-4 rounded-panneau border border-ligne p-4 transition hover:bg-surface-2" data-test="ouvrir-options-commandes">
                    <flux:icon.adjustments-horizontal class="size-6 shrink-0 text-texte-doux" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">Options de la carte</span>
                    </span>
                    <flux:icon.chevron-right class="size-5 text-texte-doux" />
                </a>
            @endif
            @if ($peutVoirStats)
                <a href="{{ route('service.stats') }}" wire:navigate class="group flex items-center gap-4 rounded-panneau border border-ligne p-4 transition hover:bg-surface-2" data-test="ouvrir-stats">
                    <flux:icon.chart-bar class="size-6 shrink-0 text-texte-doux" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">Stats</span>
                    </span>
                    <flux:icon.chevron-right class="size-5 text-texte-doux" />
                </a>
            @endif
            @if (in_array(\App\Domaines\Droits\Permission::GererAmphis, $permissions, true) && \App\Domaines\Reglages\Modules::actif('amphis'))
                <a href="{{ route('service.amphis') }}" wire:navigate class="group flex items-center gap-4 rounded-panneau border border-ligne p-4 transition hover:bg-surface-2" data-test="ouvrir-amphis">
                    <flux:icon.calendar-days class="size-6 shrink-0 text-texte-doux" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">Gérer les amphis</span>
                    </span>
                    <flux:icon.chevron-right class="size-5 text-texte-doux" />
                </a>
            @endif
            @if ($peutGererStock)
                <a href="{{ route('service.stock') }}" wire:navigate class="group flex items-center gap-4 rounded-panneau border border-ligne p-4 transition hover:bg-surface-2" data-test="ouvrir-stock">
                    <flux:icon.archive-box class="size-6 shrink-0 text-texte-doux" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">Stock</span>
                    </span>
                    <flux:icon.chevron-right class="size-5 text-texte-doux" />
                </a>
            @endif
            @if ($peutSuivreMicromarche)
                <a href="{{ route('service.micromarche') }}" wire:navigate class="group flex items-center gap-4 rounded-panneau border border-ligne p-4 transition hover:bg-surface-2" data-test="ouvrir-suivi-micromarche">
                    <flux:icon.eye class="size-6 shrink-0 text-texte-doux" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">Suivi du micromarché</span>
                    </span>
                    <flux:icon.chevron-right class="size-5 text-texte-doux" />
                </a>
            @endif
            @if ($peutBuquerPourUnService)
                <a href="{{ route('service.buquer-service') }}" wire:navigate class="group flex items-center gap-4 rounded-panneau border border-ligne p-4 transition hover:bg-surface-2" data-test="ouvrir-buquer-service">
                    <flux:icon.receipt-percent class="size-6 shrink-0 text-texte-doux" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">Buquer pour un service</span>
                    </span>
                    <flux:icon.chevron-right class="size-5 text-texte-doux" />
                </a>
            @endif
            @if ($peutValiderListes)
                <a href="{{ route('service.listes-a-valider') }}" wire:navigate class="group flex items-center gap-4 rounded-panneau border border-ligne p-4 transition hover:bg-surface-2" data-test="ouvrir-listes">
                    <flux:icon.clipboard-document-check class="size-6 shrink-0 text-texte-doux" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">Listes à valider</span>
                    </span>
                    <flux:icon.chevron-right class="size-5 text-texte-doux" />
                </a>
            @endif
            @if ($peutSoumettreListe)
                <a href="{{ route('service.liste-nouvelle') }}" wire:navigate class="group flex items-center gap-4 rounded-panneau border border-ligne p-4 transition hover:bg-surface-2" data-test="ouvrir-liste-nouvelle">
                    <flux:icon.clipboard-document-list class="size-6 shrink-0 text-texte-doux" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">Liste de buquage</span>
                    </span>
                    <flux:icon.chevron-right class="size-5 text-texte-doux" />
                </a>
            @endif
            @if ($peutTraiterContestations)
                <a href="{{ route('service.contestations') }}" wire:navigate class="group flex items-center gap-4 rounded-panneau border border-ligne p-4 transition hover:bg-surface-2" data-test="ouvrir-contestations">
                    <flux:icon.scale class="size-6 shrink-0 text-texte-doux" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">Contestations</span>
                    </span>
                    <flux:icon.chevron-right class="size-5 text-texte-doux" />
                </a>
            @endif
            @if ($peutVoirBuquagesDuService)
                <a href="{{ route('service.buquages-du-service') }}" wire:navigate class="group flex items-center gap-4 rounded-panneau border border-ligne p-4 transition hover:bg-surface-2" data-test="ouvrir-buquages-service">
                    <flux:icon.receipt-percent class="size-6 shrink-0 text-texte-doux" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">Buquages pour mon service</span>
                    </span>
                    <flux:icon.chevron-right class="size-5 text-texte-doux" />
                </a>
            @endif
            @if ($peutUtiliserCarteBleue)
                <a href="{{ route('service.carte-bleue') }}" wire:navigate class="group flex items-center gap-4 rounded-panneau border border-ligne p-4 transition hover:bg-surface-2" data-test="ouvrir-carte-bleue">
                    <flux:icon.credit-card class="size-6 shrink-0 text-texte-doux" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">Carte bleue de l’asso</span>
                    </span>
                    <flux:icon.chevron-right class="size-5 text-texte-doux" />
                </a>
            @endif
            @if ($peutVerifierJustificatifs)
                <a href="{{ route('service.justificatifs') }}" wire:navigate class="group flex items-center gap-4 rounded-panneau border border-ligne p-4 transition hover:bg-surface-2" data-test="ouvrir-justificatifs">
                    <flux:icon.document-check class="size-6 shrink-0 text-texte-doux" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">Justificatifs</span>
                    </span>
                    <flux:icon.chevron-right class="size-5 text-texte-doux" />
                </a>
            @endif
            @if ($peutExporterCompta)
                <a href="{{ route('service.exports-compta') }}" wire:navigate class="group flex items-center gap-4 rounded-panneau border border-ligne p-4 transition hover:bg-surface-2" data-test="ouvrir-exports">
                    <flux:icon.table-cells class="size-6 shrink-0 text-texte-doux" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">Exports compta</span>
                    </span>
                    <flux:icon.chevron-right class="size-5 text-texte-doux" />
                </a>
            @endif
            @if ($peutVoirNegatss)
                <a href="{{ route('service.negatss') }}" wire:navigate class="group flex items-center gap-4 rounded-panneau border border-ligne p-4 transition hover:bg-surface-2" data-test="ouvrir-negatss">
                    <flux:icon.arrow-trending-down class="size-6 shrink-0 text-texte-doux" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">Negat’ss</span>
                    </span>
                    <flux:icon.chevron-right class="size-5 text-texte-doux" />
                </a>
            @endif
            @if ($peutRecharger ?? false)
                <a href="{{ route('service.recharger') }}" wire:navigate class="group flex items-center gap-4 rounded-panneau border border-ligne p-4 transition hover:bg-surface-2" data-test="ouvrir-recharger">
                    <flux:icon.banknotes class="size-6 shrink-0 text-texte-doux" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">Recharger un compte</span>
                    </span>
                    <flux:icon.chevron-right class="size-5 text-texte-doux" />
                </a>
            @endif
        </div>

        @if (($outilsAdmin ?? []) !== [])
            <div class="flex flex-col gap-3">
                <flux:heading>Administration</flux:heading>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($outilsAdmin as $outil)
                        <a href="{{ route($outil['route']) }}" wire:navigate class="group flex items-center gap-4 rounded-panneau border border-ligne p-4 transition hover:bg-surface-2" data-test="{{ $outil['test'] }}">
                            <flux:icon :name="$outil['icone']" class="size-6 shrink-0 text-texte-doux" />
                            <span class="min-w-0 flex-1">
                                <span class="block font-semibold">{{ $outil['libelle'] }}</span>
                            </span>
                            <flux:icon.chevron-right class="size-5 text-texte-doux" />
                        </a>
                    @endforeach
                </div>
            </div>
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
        </flux:card>

        @can('gerer-role', $appartenance->role)
            <div>
                <flux:button :href="route('roles.gestion', $appartenance->role)" wire:navigate icon="users">Gérer le rôle {{ $appartenance->role->nom }}</flux:button>
            </div>
        @endcan
    @endif
</div>
