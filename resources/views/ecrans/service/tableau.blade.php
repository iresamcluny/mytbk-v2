<div class="flex flex-col gap-6">
    @if ($appartenance)
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <flux:heading size="xl">{{ $appartenance->role->nom }} @if ($peutBuquer)<x-info tuto="servir-au-bar" />@endif</flux:heading>
            </div>
            <form method="POST" action="{{ route('mode.pg') }}">
                @csrf
                <flux:button type="submit">Revenir au mode PG</flux:button>
            </form>
        </div>

        {{-- Rôle « tous les bars » : choisir le bar sur lequel travaillent les outils. --}}
        @if ($barsAuChoix->isNotEmpty())
            <form method="POST" action="{{ route('mode.bar') }}" class="flex flex-col gap-3" data-test="choix-du-bar">
                @csrf
                <flux:heading>{{ $bar ? 'Bar ouvert : '.$bar->nom : 'Choisis un bar' }}</flux:heading>
                <div class="flex flex-wrap gap-2">
                    @foreach ($barsAuChoix as $choix)
                        <flux:button type="submit" name="pians_id" :value="$choix->id" :variant="$bar?->id === $choix->id ? 'primary' : 'outline'" :aria-pressed="$bar?->id === $choix->id ? 'true' : 'false'" data-test="choisir-bar-{{ $choix->slug }}">Ouvrir {{ $choix->nom }}</flux:button>
                    @endforeach
                </div>
            </form>
        @endif

        {{-- Les outils les plus utilisés (caisse, commandes, cuisine) en dégradé plein, puis les autres en lignes. --}}
        @php
            $outils = [
                [$peutBuquer, 'service.caisse', 'shopping-bag', 'Ouvrir la caisse', 'ouvrir-la-caisse', true],
                [$peutPrendreCommande ?? false, 'service.commandes.prise', 'ticket', 'Prendre une commande', 'ouvrir-prise-de-commande', true],
                [$peutCuisine ?? false, 'service.commandes.cuisine', 'fire', 'Écran cuisine', 'ouvrir-cuisine', true],
                [$peutGererConsos, 'service.consos', 'squares-2x2', 'Consos et tuiles', 'ouvrir-consos', false],
                [$peutGererRepro ?? false, 'service.repro', 'printer', 'Prix du Repro', 'ouvrir-repro', false],
                [$peutGererOptions ?? false, 'service.commandes.options', 'adjustments-horizontal', 'Options de la carte', 'ouvrir-options-commandes', false],
                [$peutVoirStats, 'service.stats', 'chart-bar', 'Stats', 'ouvrir-stats', false],
                [in_array(\App\Domaines\Droits\Permission::GererAmphis, $permissions, true) && \App\Domaines\Reglages\Modules::actif('amphis'), 'service.amphis', 'calendar-days', 'Gérer les amphis', 'ouvrir-amphis', false],
                [$peutGererStock, 'service.stock', 'archive-box', 'Stock', 'ouvrir-stock', false],
                [$peutGererBoutique ?? false, 'service.boutique', 'building-storefront', 'Commandes de l’e-boutique', 'ouvrir-boutique', false],
                [$peutSuivreMicromarche, 'service.micromarche', 'eye', 'Suivi du micromarché', 'ouvrir-suivi-micromarche', false],
                [$peutBuquerPourUnService, 'service.buquer-service', 'receipt-percent', 'Buquer pour un service', 'ouvrir-buquer-service', false],
                [$peutValiderListes, 'service.listes-a-valider', 'clipboard-document-check', 'Listes à valider', 'ouvrir-listes', false],
                [$peutSoumettreListe, 'service.liste-nouvelle', 'clipboard-document-list', 'Liste de buquage', 'ouvrir-liste-nouvelle', false],
                [$peutTraiterContestations, 'service.comptes', 'users', 'Comptes des PG', 'ouvrir-comptes', false],
                [$peutTraiterContestations, 'service.comptes.historique', 'clock', 'Historique et annulations', 'ouvrir-historique-comptes', false],
                [$peutTraiterContestations, 'service.contestations', 'scale', 'Contestations', 'ouvrir-contestations', false],
                [$peutVoirBuquagesDuService, 'service.buquages-du-service', 'receipt-percent', 'Buquages pour mon service', 'ouvrir-buquages-service', false],
                [$peutUtiliserCarteBleue, 'service.carte-bleue', 'credit-card', 'Carte bleue de l’asso', 'ouvrir-carte-bleue', false],
                [$peutVerifierJustificatifs, 'service.justificatifs', 'document-check', 'Justificatifs', 'ouvrir-justificatifs', false],
                [$peutSuivreLesBars ?? false, 'service.suivi-bars', 'presentation-chart-line', 'Suivi des bars', 'ouvrir-suivi-bars', false],
                [$peutExporterCompta, 'service.exports-compta', 'table-cells', 'Exports compta', 'ouvrir-exports', false],
                [$peutVoirNegatss, 'service.negatss', 'arrow-trending-down', 'Negat’ss', 'ouvrir-negatss', false],
                [$peutSecourir, 'service.secours', 'lifebuoy', 'Secours de la caisse'.($ventesARegler ? " ($ventesARegler à traiter)" : ''), 'ouvrir-secours', false],
                [$peutRecharger ?? false, 'service.recharger', 'banknotes', 'Recharger un compte', 'ouvrir-recharger', false],
                [$peutBuquageLibre ?? false, 'service.buquage-libre', 'pencil-square', 'Buquage libre', 'ouvrir-buquage-libre', false],
            ];
        @endphp
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($outils as [$visible, $route, $icone, $libelle, $test, $principal])
                @if ($visible)
                    <x-lien-outil :route="route($route)" :icone="$icone" :libelle="$libelle" :test="$test" :principal="$principal" />
                @endif
            @endforeach
        </div>

        @if (($outilsAdmin ?? []) !== [])
            <div class="flex flex-col gap-3">
                <flux:heading>Administration</flux:heading>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($outilsAdmin as $outil)
                        <x-lien-outil :route="route($outil['route'])" :icone="$outil['icone']" :libelle="$outil['libelle']" :test="$outil['test']" />
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Rarement utile : repliée. --}}
        <div x-data="repliables">
            <x-repli cle="permissions" titre="Tes permissions dans ce rôle" :compte="count($permissions)" ferme>
                <ul class="texte-lu mt-2 text-sm">
                    @forelse ($permissions as $permission)
                        <li>{{ $permission->libelle() }}</li>
                    @empty
                        <li>Aucune pour l’instant.</li>
                    @endforelse
                </ul>
            </x-repli>
        </div>

        @can('gerer-role', $appartenance->role)
            <div>
                <flux:button :href="route('roles.gestion', $appartenance->role)" wire:navigate icon="users">Gérer le rôle {{ $appartenance->role->nom }}</flux:button>
            </div>
        @endcan
    @endif
</div>
