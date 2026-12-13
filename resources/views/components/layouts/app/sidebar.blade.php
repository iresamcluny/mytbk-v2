{{-- $plein : sur grand écran, la page occupe tout l'écran sans défiler (caisse en
     mode service) ; sur téléphone, elle défile normalement. --}}
@props(['plein' => false])
@php($pg = auth()->user())
@php($modeService = app(\App\Domaines\Droits\ModeService::class)->actif($pg))
<!DOCTYPE html>
<html lang="fr">
    <head>
        @include('partials.head')
    </head>
    {{-- socle : sur PC, la page est une feuille posée sur un fond gris (voir app.css, « Feuille posée »). --}}
    <body @class(['socle flex flex-col text-texte', 'page-pleine min-h-dvh lg:h-dvh lg:overflow-hidden' => $plein, 'min-h-screen' => ! $plein])>
        @include('partials.bandeau-environnement')

        {{-- Le bandeau reste HORS de ce bloc : Flux range le menu, l'en-tête et
             la page dans une grille, et un élément de plus la décale. --}}
        <div class="min-h-0 flex-1">
        <flux:sidebar sticky stashable class="max-lg:border-r max-lg:border-ligne">
            <flux:sidebar.toggle class="lg:hidden" icon="x-mark" />

            <a href="{{ route('accueil') }}" class="mr-5 flex items-center space-x-2" wire:navigate>
                <x-app-logo />
            </a>

            <flux:navlist variant="outline">
                @if ($modeService)
                    <flux:navlist.group :heading="'Mode service : '.$modeService->role->nom" class="grid">
                        <flux:navlist.item icon="briefcase" :href="route('service.tableau')" :current="request()->routeIs('service.tableau')" wire:navigate>Outils du rôle</flux:navlist.item>
                        @if ($modeService->role->pians_id)
                            @php($permsService = $modeService->niveau->permissions)
                            @if (in_array(\App\Domaines\Droits\Permission::Buquer->value, $permsService, true))
                                <flux:navlist.item icon="shopping-bag" :href="route('service.caisse')" :current="request()->routeIs('service.caisse')" wire:navigate>Caisse</flux:navlist.item>
                            @endif
                            @if (in_array(\App\Domaines\Droits\Permission::GererProduits->value, $permsService, true))
                                <flux:navlist.item icon="squares-2x2" :href="route('service.consos')" :current="request()->routeIs('service.consos')" wire:navigate>Consos et tuiles</flux:navlist.item>
                            @endif
                            @if (in_array(\App\Domaines\Droits\Permission::VoirStats->value, $permsService, true))
                                <flux:navlist.item icon="chart-bar" :href="route('service.stats')" :current="request()->routeIs('service.stats')" wire:navigate data-test="menu-stats">Stats</flux:navlist.item>
                            @endif
                            @if (in_array(\App\Domaines\Droits\Permission::GererStock->value, $permsService, true))
                                <flux:navlist.item icon="archive-box" :href="route('service.stock')" :current="request()->routeIs('service.stock*')" wire:navigate>Stock</flux:navlist.item>
                            @endif
                            @if ($modeService->role->pians?->libre_service)
                                @if (in_array(\App\Domaines\Droits\Permission::GererStock->value, $permsService, true))
                                    <flux:navlist.item icon="eye" :href="route('service.micromarche')" :current="request()->routeIs('service.micromarche')" wire:navigate data-test="menu-suivi-micromarche">Suivi du micromarché</flux:navlist.item>
                                @endif
                                @if (in_array(\App\Domaines\Droits\Permission::GererProduits->value, $permsService, true))
                                    <flux:navlist.item icon="printer" :href="route('service.micromarche.codes')" :current="request()->routeIs('service.micromarche.codes')" wire:navigate>Codes à imprimer</flux:navlist.item>
                                @endif
                            @endif
                        @endif
                        @if ($modeService->role->pians_id && in_array(\App\Domaines\Droits\Permission::SoumettreListeBuquage->value, $modeService->niveau->permissions, true))
                            <flux:navlist.item icon="clipboard-document-list" :href="route('service.liste-nouvelle')" :current="request()->routeIs('service.liste-nouvelle')" wire:navigate>Liste de buquage</flux:navlist.item>
                        @endif
                        @if (in_array(\App\Domaines\Droits\Permission::Tresorerie->value, $modeService->niveau->permissions, true))
                            <flux:navlist.item icon="scale" :href="route('service.contestations')" :current="request()->routeIs('service.contestations')" wire:navigate>Contestations</flux:navlist.item>
                        @endif
                        @if ($modeService->role->pians_id && in_array(\App\Domaines\Droits\Permission::ContesterPourLeService->value, $modeService->niveau->permissions, true))
                            <flux:navlist.item icon="receipt-percent" :href="route('service.buquages-du-service')" :current="request()->routeIs('service.buquages-du-service')" wire:navigate>Buquages pour mon service</flux:navlist.item>
                        @endif
                        @if (in_array(\App\Domaines\Droits\Permission::GererAmphis->value, $modeService->niveau->permissions, true))
                            <flux:navlist.item icon="calendar-days" :href="route('service.amphis')" :current="request()->routeIs('service.amphis*')" wire:navigate data-test="menu-gestion-amphis">Gérer les amphis</flux:navlist.item>
                        @endif
                        @if ($modeService->role->entite)
                            @php($permsService = $modeService->niveau->permissions)
                            @if (in_array(\App\Domaines\Droits\Permission::BuquerPourUnService->value, $permsService, true))
                                <flux:navlist.item icon="receipt-percent" :href="route('service.buquer-service')" :current="request()->routeIs('service.buquer-service')" wire:navigate>Buquer pour un service</flux:navlist.item>
                            @endif
                            @if (in_array(\App\Domaines\Droits\Permission::ValiderListesHarpags->value, $permsService, true))
                                <flux:navlist.item icon="clipboard-document-check" :href="route('service.listes-a-valider')" :current="request()->routeIs('service.listes-a-valider')" wire:navigate>Listes à valider</flux:navlist.item>
                            @endif
                            @if ($modeService->role->entite === \App\Domaines\Argent\Entite::Asso && (in_array(\App\Domaines\Droits\Permission::DeclarerDepenseCb->value, $permsService, true) || in_array(\App\Domaines\Droits\Permission::GererCarteBleue->value, $permsService, true)))
                                <flux:navlist.item icon="credit-card" :href="route('service.carte-bleue')" :current="request()->routeIs('service.carte-bleue*')" wire:navigate>Carte bleue</flux:navlist.item>
                            @endif
                            @if (in_array(\App\Domaines\Droits\Permission::VerifierJustificatifs->value, $permsService, true))
                                <flux:navlist.item icon="document-check" :href="route('service.justificatifs')" :current="request()->routeIs('service.justificatifs')" wire:navigate>Justificatifs</flux:navlist.item>
                            @endif
                            @if (in_array(\App\Domaines\Droits\Permission::ExporterCompta->value, $permsService, true))
                                <flux:navlist.item icon="table-cells" :href="route('service.exports-compta')" :current="request()->routeIs('service.exports-compta')" wire:navigate>Exports compta</flux:navlist.item>
                            @endif
                            @if (in_array(\App\Domaines\Droits\Permission::VoirNegatss->value, $permsService, true))
                                <flux:navlist.item icon="arrow-trending-down" :href="route('service.negatss')" :current="request()->routeIs('service.negatss')" wire:navigate>Negat’ss</flux:navlist.item>
                            @endif
                        @endif
                    </flux:navlist.group>
                    <form method="POST" action="{{ route('mode.pg') }}" class="mt-2">
                        @csrf
                        <flux:button type="submit" size="sm" class="w-full">Revenir au mode PG</flux:button>
                    </form>
                @else
                    <flux:navlist.group heading="MyTBK" class="grid">
                        <flux:navlist.item icon="home" :href="route('accueil')" :current="request()->routeIs('accueil')" wire:navigate>Accueil</flux:navlist.item>
                        <flux:navlist.item icon="scale" :href="route('contestations')" :current="request()->routeIs('contestations')" wire:navigate>Mes buquages</flux:navlist.item>
                        <flux:navlist.item icon="key" :href="route('mon-pin')" :current="request()->routeIs('mon-pin')" wire:navigate>Mon PIN serveur</flux:navlist.item>
                        <flux:navlist.item icon="book-open" :href="route('annuaire')" :current="request()->routeIs('annuaire')" wire:navigate>Annuaire</flux:navlist.item>
                        @if (app(\App\Domaines\Micromarche\Micromarche::class)->bar())
                            <flux:navlist.item icon="shopping-cart" :href="route('micromarche')" :current="request()->routeIs('micromarche')" wire:navigate data-test="menu-micromarche">Micromarché</flux:navlist.item>
                        @endif
                        <flux:navlist.item icon="calendar-days" :href="route('amphis')" :current="request()->routeIs('amphis', 'amphis.*')" wire:navigate data-test="menu-amphis">Amphis</flux:navlist.item>
                        <flux:navlist.item icon="chart-pie" :href="route('sondages')" :current="request()->routeIs('sondages*')" wire:navigate data-test="menu-sondages">Sondages</flux:navlist.item>
                        @can('voir-tuysse')
                            <flux:navlist.item icon="academic-cap" :href="route('tuysse')" :current="request()->routeIs('tuysse')" wire:navigate>Tuysse</flux:navlist.item>
                        @endcan
                        @can('voir-qveur')
                            <flux:navlist.item icon="folder" :href="route('qveur')" :current="request()->routeIs('qveur*')" wire:navigate>Qveur</flux:navlist.item>
                        @endcan
                    </flux:navlist.group>
                @endif

                @can('imposer-sans-alcool')
                    <flux:navlist.group heading="Prévention" class="mt-4 grid">
                        <flux:navlist.item icon="no-symbol" :href="route('sans-alcool')" :current="request()->routeIs('sans-alcool')" wire:navigate>Sans alcool</flux:navlist.item>
                    </flux:navlist.group>
                @endcan

                @can('gerer-comptes')
                    <flux:navlist.group heading="Admin iresam" class="mt-4 grid">
                        <flux:navlist.item icon="users" :href="route('admin.pg')" :current="request()->routeIs('admin.pg*')" wire:navigate>Comptes PG</flux:navlist.item>
                        <flux:navlist.item icon="user-group" :href="route('admin.groupes')" :current="request()->routeIs('admin.groupes')" wire:navigate>Groupes</flux:navlist.item>
                        <flux:navlist.item icon="arrow-up-tray" :href="route('admin.import-comptes')" :current="request()->routeIs('admin.import-comptes')" wire:navigate>Importer des comptes</flux:navlist.item>
                        <flux:navlist.item icon="shield-exclamation" :href="route('admin.demandes-effacement')" :current="request()->routeIs('admin.demandes-effacement')" wire:navigate>Demandes d’effacement</flux:navlist.item>
                        @can('admin-iresam')
                            <flux:navlist.item icon="shield-check" :href="route('admin.roles')" :current="request()->routeIs('admin.roles', 'roles.*')" wire:navigate>Rôles</flux:navlist.item>
                            <flux:navlist.item icon="building-storefront" :href="route('admin.pians')" :current="request()->routeIs('admin.pians')" wire:navigate>Bars et caisses</flux:navlist.item>
                        @endcan
                        @can('reglages-avances')
                            <flux:navlist.item icon="adjustments-horizontal" :href="route('admin.reglages')" :current="request()->routeIs('admin.reglages')" wire:navigate>Réglages</flux:navlist.item>
                        @endcan
                    </flux:navlist.group>
                @endcan
            </flux:navlist>

            <flux:spacer />

            <flux:dropdown position="bottom" align="start">
                <flux:profile :name="$pg->nomAffiche()" :initials="$pg->initiales()" icon-trailing="chevrons-up-down" />
                <flux:menu class="w-[220px]">
                    <flux:menu.item :href="route('settings.compte')" icon="cog" wire:navigate>Réglages</flux:menu.item>
                    <flux:menu.separator />
                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">Se déconnecter</flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:sidebar>

        {{-- En-tête du téléphone : menu, retour, et accès à son compte. --}}
        <flux:header class="sticky top-0 z-10 border-b border-ligne bg-surface/95 backdrop-blur lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />
            @unless (request()->routeIs('accueil'))
                <x-bouton-retour />
            @endunless
            <flux:spacer />
            <flux:dropdown position="bottom" align="end">
                <flux:profile :initials="$pg->initiales()" icon-trailing="chevron-down" />
                <flux:menu class="w-[220px]">
                    <flux:menu.item :href="route('settings.compte')" icon="cog" wire:navigate>Réglages</flux:menu.item>
                    <flux:menu.separator />
                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">Se déconnecter</flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}
        </div>

        @fluxScripts
    </body>
</html>
