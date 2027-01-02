{{-- $plein : sur grand écran, la page occupe tout l'écran sans défiler (caisse en
     mode service) ; sur téléphone, elle défile normalement. --}}
@props(['plein' => false])
@php
    $pg = auth()->user();
    $modeService = app(\App\Domaines\Droits\ModeService::class)->actif($pg);
@endphp
<!DOCTYPE html>
<html lang="fr">
    <head>
        @include('partials.head')
    </head>
    {{-- socle : sur PC, la page est une feuille posée sur un fond gris (voir app.css, « Feuille posée »). --}}
    <body @if ($modeService) data-service @endif @class(['socle flex flex-col text-texte', 'page-pleine min-h-dvh lg:h-dvh lg:overflow-hidden' => $plein, 'min-h-screen' => ! $plein])>
        @include('partials.bandeau-environnement')

        {{-- Le bandeau reste HORS de ce bloc : Flux range le menu, l'en-tête et
             la page dans une grille, et un élément de plus la décale. --}}
@php
    $rolesDuPg = $pg->rolesPourModeService();
                // Chaque groupe : ['titre' => ..., 'items' => [[icône, route, motif « actif », libellé, data-test, badge], …]]
                $groupes = [];
                $ligne = fn (bool $ok, string $icone, string $route, string|array $motif, string $libelle, ?string $test = null, $badge = null) => $ok ? compact('icone', 'route', 'motif', 'libelle', 'test', 'badge') : null;

                if ($modeService) {
                    $ps = $modeService->niveau->permissions;
                    $a = fn (\App\Domaines\Droits\Permission $p) => in_array($p->value, $ps, true);
                    // Le bar du rôle, ou celui choisi par un rôle « tous les bars ».
                    $pians = app(\App\Domaines\Droits\ModeService::class)->bar($modeService);
                    $bar = $pians !== null;
                    $commandes = $bar && \App\Domaines\Reglages\Modules::actif('commandes') && \App\Domaines\Commandes\ServiceCommandes::where('pians_id', $pians->id)->exists();
                    $libreService = $bar && \App\Domaines\Reglages\Modules::actif('micromarche') && $pians->libre_service;
                    $boutique = \App\Domaines\Reglages\Modules::actif('boutique') && (($bar && $pians->boutique) || ($modeService->role->pians_id === null && app(\App\Domaines\Boutique\Boutique::class)->pians()) || auth()->user()->estAdminIresam());
                    $entite = $modeService->role->entite;
                    $P = \App\Domaines\Droits\Permission::class;

                    $groupes[] = ['titre' => null, 'items' => [
                        $ligne(true, 'briefcase', 'service.tableau', 'service.tableau', 'Outils du rôle'),
                    ]];
                    $groupes[] = ['titre' => 'Au bar', 'items' => [
                        $ligne($bar && $a($P::Buquer), 'shopping-bag', 'service.caisse', 'service.caisse', 'Caisse'),
                        $ligne(($pians?->a_une_caisse && ($a($P::Buquer) || $a($P::AnnulerHorsDelai))) || (! $bar && $a($P::Tresorerie) && \App\Domaines\Pians\Pians::avecCaisse($entite)->exists()), 'lifebuoy', 'service.secours', 'service.secours*', 'Secours de la caisse', 'menu-secours'),
                        $ligne($commandes && $a($P::PrendreCommande), 'ticket', 'service.commandes.prise', 'service.commandes.prise', 'Commandes', 'menu-commandes'),
                        $ligne($commandes && $a($P::Cuisine), 'fire', 'service.commandes.cuisine', 'service.commandes.cuisine', 'Cuisine', 'menu-cuisine'),
                        $ligne($bar && $a($P::GererProduits), 'squares-2x2', 'service.consos', 'service.consos', 'Consos et tuiles'),
                        $ligne($bar && $a($P::GererProduits) && $pians->repro, 'printer', 'service.repro', 'service.repro', 'Prix du Repro'),
                        $ligne($bar && $a($P::GererStock), 'archive-box', 'service.stock', 'service.stock*', 'Stock'),
                        $ligne($bar && $a($P::VoirStats), 'chart-bar', 'service.stats', 'service.stats', 'Stats', 'menu-stats'),
                        $ligne($boutique && ($a($P::GererBoutique) || auth()->user()->estAdminIresam()), 'building-storefront', 'service.boutique', 'service.boutique*', 'E-boutique', 'menu-gestion-boutique'),
                        $ligne($libreService && $a($P::GererStock), 'eye', 'service.micromarche', 'service.micromarche', 'Suivi du micromarché', 'menu-suivi-micromarche'),
                        $ligne($libreService && $a($P::GererProduits), 'printer', 'service.micromarche.codes', 'service.micromarche.codes', 'Codes à imprimer'),
                    ]];
                    $groupes[] = ['titre' => 'Suivi', 'items' => [
                        $ligne($bar && $a($P::SoumettreListeBuquage), 'clipboard-document-list', 'service.liste-nouvelle', 'service.liste-nouvelle', 'Liste de buquage'),
                        $ligne($bar && $a($P::ContesterPourLeService), 'receipt-percent', 'service.buquages-du-service', 'service.buquages-du-service', 'Buquages pour mon service'),
                        $ligne($a($P::RechargerALAncienne) || $a($P::ApproLiquideMp), 'banknotes', 'service.recharger', 'service.recharger', 'Recharger un compte', 'menu-recharger'),
                        $ligne($a($P::BuquageLibre), 'pencil-square', 'service.buquage-libre', 'service.buquage-libre', 'Buquage libre', 'menu-buquage-libre'),
                        $ligne($a($P::Tresorerie), 'users', 'service.comptes', 'service.comptes', 'Comptes des PG', 'menu-comptes'),
                        $ligne($a($P::Tresorerie), 'clock', 'service.comptes.historique', 'service.comptes.historique', 'Historique et annulations', 'menu-historique-comptes'),
                        $ligne($a($P::Tresorerie), 'scale', 'service.contestations', 'service.contestations', 'Contestations'),
                        $ligne($a($P::Tresorerie) && \App\Domaines\Reglages\Modules::actif('envois'), 'arrows-right-left', 'service.envois', 'service.envois', 'Envois entre PG', 'menu-envois-tresorier'),
                        $ligne($a($P::GererAmphis) && \App\Domaines\Reglages\Modules::actif('amphis'), 'calendar-days', 'service.amphis', 'service.amphis*', 'Gérer les amphis', 'menu-gestion-amphis'),
                    ]];
                    $groupes[] = ['titre' => 'Harpag’s', 'items' => $entite ? [
                        $ligne($a($P::BuquerPourUnService), 'receipt-percent', 'service.buquer-service', 'service.buquer-service', 'Buquer pour un service'),
                        $ligne($a($P::ValiderListesHarpags), 'clipboard-document-check', 'service.listes-a-valider', 'service.listes-a-valider', 'Listes à valider'),
                        $ligne($entite === \App\Domaines\Argent\Entite::Asso && ($a($P::DeclarerDepenseCb) || $a($P::GererCarteBleue)), 'credit-card', 'service.carte-bleue', 'service.carte-bleue*', 'Carte bleue'),
                        $ligne($a($P::VerifierJustificatifs), 'document-check', 'service.justificatifs', 'service.justificatifs', 'Justificatifs'),
                        $ligne($a($P::SuivreLesBars), 'presentation-chart-line', 'service.suivi-bars', 'service.suivi-bars', 'Suivi des bars', 'menu-suivi-bars'),
                        $ligne($a($P::ExporterCompta), 'table-cells', 'service.exports-compta', 'service.exports-compta', 'Exports compta'),
                        $ligne($a($P::VoirNegatss), 'arrow-trending-down', 'service.negatss', 'service.negatss', 'Negat’ss'),
                    ] : []];
                } else {
                    $aVoter = app(\App\Domaines\Sondages\Sondages::class)->aVoter($pg)->count();

                    $groupes[] = ['titre' => null, 'items' => [
                        $ligne(true, 'home', 'accueil', 'accueil', 'Accueil'),
                        $ligne(true, 'scale', 'contestations', 'contestations', 'Mes buquages'),
                        $ligne(app(\App\Domaines\Rechargement\RechargementsEnLigne::class)->ouvert(), 'credit-card', 'recharger', 'recharger', 'Recharger mon compte', 'menu-recharger'),
                        $ligne((bool) app(\App\Domaines\Micromarche\Micromarche::class)->bar(), 'shopping-cart', 'micromarche', 'micromarche', 'Micromarché', 'menu-micromarche'),
                        $ligne(auth()->user()->can('acheter-boutique') && (bool) app(\App\Domaines\Boutique\Boutique::class)->pians(), 'building-storefront', 'boutique', 'boutique', 'C-vis', 'menu-boutique'),
                        $ligne(\App\Domaines\Reglages\Modules::actif('wifi'), 'wifi', 'wifi', 'wifi', 'Mon Wi-Fi', 'menu-wifi'),
                    ]];
                    $groupes[] = ['titre' => 'Vie de l’école', 'items' => [
                        $ligne(true, 'megaphone', 'annonces', 'annonces*', 'Annonces', 'menu-annonces'),
                        $ligne(\App\Domaines\Reglages\Modules::actif('sondages'), 'chart-pie', 'sondages', 'sondages*', 'Sondages', 'menu-sondages', $aVoter ?: null),
                        $ligne(\App\Domaines\Reglages\Modules::actif('amphis'), 'calendar-days', 'amphis', ['amphis', 'amphis.*'], 'Amphis', 'menu-amphis'),
                        $ligne(true, 'book-open', 'annuaire', 'annuaire', 'Annuaire & Vcard'),
                        $ligne(auth()->user()->can('voir-tuysse'), 'academic-cap', 'tuysse', 'tuysse', 'Tuysse'),
                        $ligne(auth()->user()->can('voir-qveur'), 'folder', 'qveur', 'qveur*', 'Ressources'),
                    ]];

                    // Chef² d'un rôle sans mode service : sans ces liens, pas d'accès à la gestion de ses membres.
                    $groupes[] = ['titre' => 'Mes rôles', 'items' => $pg->tousSesRoles()
                        ->filter(fn ($m) => ! $m->donneUnModeService() && $m->role->gestion_deleguee && $m->niveau->est_chef)
                        ->map(fn ($m) => [
                            'icone' => 'users', 'route' => 'roles.gestion', 'parametres' => $m->role, 'motif' => 'roles.gestion',
                            'libelle' => 'Gérer '.$m->role->nom, 'test' => 'menu-gerer-role', 'badge' => null,
                        ])->all()];
                }

                $groupes[] = ['titre' => 'Prévention', 'items' => [
                    $ligne(auth()->user()->can('imposer-sans-alcool'), 'no-symbol', 'sans-alcool', 'sans-alcool', 'Sans alcool'),
                ]];

                // Les tutos en PDF : dans les deux modes, c'est en service qu'on en a le plus besoin.
                $groupes[] = ['titre' => 'Aide', 'items' => [
                    $ligne(true, 'question-mark-circle', 'aide', 'aide', 'Tutos', 'menu-aide'),
                    $ligne(! $modeService, 'light-bulb', 'propositions', 'propositions', 'Proposer une amélioration', 'menu-propositions'),
                ]];

                $comptes = auth()->user()->can('gerer-comptes');
                $admin = [
                    $ligne($comptes, 'users', 'admin.pg', 'admin.pg*', 'Comptes PG'),
                    $ligne($comptes, 'user-group', 'admin.groupes', 'admin.groupes', 'Groupes'),
                    $ligne($comptes, 'arrow-up-tray', 'admin.import-comptes', 'admin.import-comptes', 'Importer des comptes'),
                    $ligne($comptes, 'shield-exclamation', 'admin.demandes-effacement', 'admin.demandes-effacement', 'Demandes d’effacement'),
                    $ligne(auth()->user()->can('gerer-roles'), 'shield-check', 'admin.roles', ['admin.roles', 'roles.*'], 'Rôles'),
                    $ligne(auth()->user()->can('gerer-bars'), 'building-storefront', 'admin.pians', 'admin.pians', 'Bars et caisses'),
                    $ligne(auth()->user()->can('reglages-avances'), 'adjustments-horizontal', 'admin.reglages', 'admin.reglages', 'Réglages du site'),
                    $ligne(auth()->user()->can('reglages-avances'), 'chart-bar', 'admin.usage', 'admin.usage', 'Usage du site'),
                    $ligne(auth()->user()->can('reglages-avances'), 'cube', 'admin.biaude', 'admin.biaude', 'Biaude en 3D (fichiers)'),
                ];
                $admin = array_values(array_filter($admin));
                $surAdmin = collect($admin)->contains(fn ($i) => request()->routeIs(...(array) $i['motif']));
            @endphp

        <div class="min-h-0 flex-1">
        <flux:sidebar sticky stashable class="max-lg:border-r max-lg:border-ligne">
            <flux:sidebar.toggle class="lg:hidden" icon="x-mark" />

            <a href="{{ route('accueil') }}" class="mr-5 flex items-center space-x-2" wire:navigate>
                <x-app-logo />
            </a>

            {{-- Sélecteur de mode : PG ou l'un de ses rôles (mode service). --}}
            @if ($rolesDuPg->isNotEmpty())
                <flux:dropdown position="bottom" align="start" class="w-full">
                    <button type="button" class="menu-mode appui" data-test="selecteur-de-mode">
                        <span class="menu-mode-pastille" aria-hidden="true">
                            @if ($modeService)
                                <flux:icon.briefcase variant="micro" />
                            @else
                                <flux:icon.user variant="micro" />
                            @endif
                        </span>
                        <span class="min-w-0 flex-1 text-left">
                            <span class="block truncate text-sm font-medium text-texte">{{ $modeService ? $modeService->role->nom : 'Mode PG' }}</span>
                            <span class="block truncate text-xs text-texte-doux">{{ $modeService ? 'Mode service · '.($modeService->role->pians_id === null && $pians ? $pians->nom : $modeService->niveau->nom) : 'Mon compte' }}</span>
                        </span>
                        <flux:icon.chevrons-up-down variant="micro" class="shrink-0 text-texte-doux" />
                    </button>
                    <flux:menu class="w-[240px]">
                        <form method="POST" action="{{ route('mode.pg') }}" class="w-full">
                            @csrf
                            <flux:menu.item as="button" type="submit" :icon="$modeService ? 'user' : 'check'" class="w-full">Mode PG</flux:menu.item>
                        </form>
                        <flux:menu.separator />
                        @foreach ($rolesDuPg as $appartenance)
                            <form method="POST" action="{{ route('mode.service') }}" class="w-full">
                                @csrf
                                <input type="hidden" name="membre_role_id" value="{{ $appartenance->id }}">
                                <flux:menu.item as="button" type="submit" :icon="$modeService?->id === $appartenance->id ? 'check' : 'briefcase'" class="w-full">{{ $appartenance->role->nom }} ({{ $appartenance->niveau->nom }})</flux:menu.item>
                            </form>
                        @endforeach
                        @if ($pg->estAdminIresam())
                            <flux:menu.separator />
                            <flux:menu.item :href="route('admin.roles')" icon="shield-check" wire:navigate data-test="menu-tous-les-roles">Tous les rôles</flux:menu.item>
                        @endif
                    </flux:menu>
                </flux:dropdown>
            @endif


            <flux:navlist variant="outline">
                @foreach ($groupes as $groupe)
                    @php
                        $items = array_values(array_filter($groupe['items']));
                    @endphp
                    @continue(empty($items))
                    <flux:navlist.group :class="$groupe['titre'] ? 'grid mt-3' : 'grid'">
                        @if ($groupe['titre'])
                            <div class="menu-titre">{{ $groupe['titre'] }}</div>
                        @endif
                        @foreach ($items as $i)
                            <flux:navlist.item :icon="$i['icone']" :href="route($i['route'], $i['parametres'] ?? [])" :current="isset($i['parametres']) ? request()->route('role')?->is($i['parametres']) : request()->routeIs(...(array) $i['motif'])" :badge="$i['badge']" wire:navigate :data-test="$i['test']">{{ $i['libelle'] }}</flux:navlist.item>
                        @endforeach
                    </flux:navlist.group>
                @endforeach

                {{-- Administration : repliée, sauf quand on est sur l'une de ses pages. --}}
                @if ($admin)
                    <div class="mt-3" x-data="{ ouvert: {{ $surAdmin ? 'true' : 'false' }} }">
                        <button type="button" class="menu-titre menu-titre-bouton appui" x-on:click="ouvert = ! ouvert" x-bind:aria-expanded="ouvert" data-test="menu-administration">
                            <span>Administration</span>
                            <flux:icon.chevron-down variant="micro" class="menu-chevron" x-bind:class="ouvert && 'menu-chevron-ouvert'" />
                        </button>
                        <div class="repli" x-bind:data-ouvert="ouvert ? '' : null" x-bind:inert="! ouvert">
                            <div>
                                <flux:navlist.group class="grid">
                                    @foreach ($admin as $i)
                                        <flux:navlist.item :icon="$i['icone']" :href="route($i['route'])" :current="request()->routeIs(...(array) $i['motif'])" wire:navigate>{{ $i['libelle'] }}</flux:navlist.item>
                                    @endforeach
                                </flux:navlist.group>
                            </div>
                        </div>
                    </div>
                @endif
            </flux:navlist>

            <flux:spacer />

            <flux:dropdown position="bottom" align="start">
                <flux:profile :name="$pg->nomAffiche()" :initials="$pg->initiales()" icon-trailing="chevrons-up-down" />
                @include('partials.menu-profil')
            </flux:dropdown>
        </flux:sidebar>

        {{-- En-tête du téléphone : menu, retour, et accès à son compte. --}}
        <flux:header class="sticky top-0 z-10 border-b border-ligne bg-surface/95 backdrop-blur lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />
            @unless (request()->routeIs('accueil'))
                <x-bouton-retour />
            @endunless
            <flux:spacer />
            {{-- Tuto « Installer l'appli » : caché une fois dans l'appli, et en mode service (on sert au bar). --}}
            @unless ($modeService || request()->routeIs('aide.installer'))
                <div x-data="installerAppli" x-show="etat !== 'installee'" x-cloak>
                    <flux:button variant="ghost" square icon="arrow-down-tray" class="zone-tactile" :href="route('aide.installer')" wire:navigate aria-label="Installer l’appli" data-test="entete-installer" data-stat="installer-appli" />
                </div>
            @endunless
            <flux:dropdown position="bottom" align="end">
                <flux:profile :initials="$pg->initiales()" icon-trailing="chevron-down" />
                @include('partials.menu-profil')
            </flux:dropdown>

            {{-- Thème « Noël » : le traîneau file sur le filet de l'en-tête (pur décor, caché hors du thème). --}}
            @unless ($plein)
                <x-decor-noel.attelage lieu="entete" />
            @endunless
        </flux:header>

        {{ $slot }}
        </div>

        @fluxScripts
    </body>
</html>
