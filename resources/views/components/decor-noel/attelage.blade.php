{{--
    Thème « Noël » : le traîneau et ses rennes, qui filent sur une ligne.
    $lieu = « toit » (PC : le bord haut de la feuille, avec un peu de neige
    posée dessus) ou « entete » (téléphone : le filet de l'en-tête).

    Pur décor : caché hors du thème Noël (resources/css/theme-noel.css),
    jamais en mode service, ne reçoit aucun clic, ignoré des lecteurs d'écran.
    Couleurs : jetons du thème seulement.
--}}
@props(['lieu' => 'toit'])
@unless (app(\App\Domaines\Droits\ModeService::class)->estEnModeService())
    <div class="decor-noel noel-piste noel-{{ $lieu }}" aria-hidden="true" data-test="decor-noel-{{ $lieu }}">
        @if ($lieu === 'toit')
            {{-- Neige posée sur le bord de la feuille. --}}
            <svg class="noel-congere" viewBox="0 0 1000 10" preserveAspectRatio="none" focusable="false">
                <path d="M0 10C14 5 40 2.500 84 4.500c40 1.800 62 5 110 5.100 52 .1 70-3.200 118-3.400 44-.2 70 3.500 118 3.600 60 .1 110 .2 170 0 46-.2 66-4.300 112-5.800 50-1.600 84 .2 126 1.900 62 2.600 122-1.400 162 4z"/>
            </svg>
        @endif
        <div class="noel-vol">
            <div class="noel-attelage">
                <svg viewBox="-48 0 232 36" focusable="false">
                    <defs>
                        <g id="noel-renne-{{ $lieu }}">
                            <path d="M8 14.200c4-1.900 9.600-1.900 14-1.100 2-1.600 3.900-4.300 5.300-6.600.7-1.200 2.400-1.700 3.900-1.200l3.900 2.100c.8.500.6 1.500-.3 1.600l-3.200.3c-1 1.600-2 4-3.400 6.400-1.100 2.400-2.700 3.900-5.200 4.400-4 1-9 .5-12-.5-2.500-1-4-3-3-5.400z"/>
                            <path d="M8.200 14.400 5.200 11.800l3.600 3.900zM28.100 6.300 25.700 5.300l1.800 2.100z"/>
                            <g fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                                <path stroke-width="1.500" d="M25 18.200l6 3.900 5.300-1.200M23.300 19.300l5 5.400 5 .3M11.500 18l-4.200 4.300-4.800 1.300M13.200 19 10 24.300l-4.800 2.300"/>
                                <path stroke-width=".9" d="M29.200 5.200c-.7-2.100-2.300-3.700-4.700-4.500M28.300 3.100l1.200-2.300M27 1.700l.4-1.700M30.500 4.900c-.1-1.600.7-3 2.100-3.800M30.700 3.200l-1-1.700"/>
                            </g>
                        </g>
                    </defs>
                    {{-- Poussière d'étoiles derrière le traîneau. --}}
                    <g class="noel-poussiere">
                        <path d="M-8 20l1 2.600 2.600 1-2.600 1-1 2.600-1-2.600-2.600-1 2.600-1z"/>
                        <path opacity=".8" d="M-21 13l.8 2 2 .8-2 .8-.8 2-.8-2-2-.8 2-.8z"/>
                        <path opacity=".6" d="M-31 23l.6 1.500 1.500.6-1.500.6-.6 1.500-.6-1.500-1.500-.6 1.500-.6z"/>
                        <path opacity=".4" d="M-41 16l.5 1.200 1.200.5-1.200.5-.5 1.200-.5-1.200-1.200-.5 1.200-.5z"/>
                    </g>
                    <g fill="currentColor">
                        {{-- Le traîneau, la hotte et le père Noël. --}}
                        <path d="M5.200 7.600C3.200 7.600 2 9.300 2.700 11.200c1.700-.5 3 .5 3.100 2.300C6.100 19.800 9.300 24 15 24h21c5 0 8.300-3.300 8.300-8.200 0-2.500-1.500-4.200-3.600-4.200-1.800 0-3 1.300-2.800 2.800 1.200-.5 2.300.2 2.300 1.500 0 1.700-1.400 2.800-3.700 2.800H19c-4.700 0-8-3.800-8.500-9.600-.2-1.700-2.700-2.300-5.300-1.500z"/>
                        <path d="M11.600 17.800c-1.700-3.900-.3-7.400 2.600-7.400 1.800 0 3 1.100 3.500 2.900.9-1.600 2.400-2.500 4.300-2.500 3.500 0 6 2.700 6 7z"/>
                        <circle cx="22.300" cy="7.700" r="2.500"/>
                        <path d="M19.900 6.900c.3-2.600 2.500-4 4.800-2.800l.5 2.300z"/>
                        <circle cx="16.200" cy="7.100" r="1.150"/>
                        <g fill="none" stroke="currentColor" stroke-linecap="round">
                            <path stroke-width="1.100" d="M20.600 5.300c-1.700-.9-3.300-.3-4.100 1.200"/>
                            <path stroke-width="1.300" d="M4 30.500h37c4 0 6.300-2.300 6.800-5.800M14 24v6.500M35 24v6.500"/>
                            <path stroke-width=".5" opacity=".7" d="M27 14.500l33 1h100"/>
                        </g>
                        <use href="#noel-renne-{{ $lieu }}" x="52" y="2"/>
                        <use href="#noel-renne-{{ $lieu }}" x="92" y="0"/>
                        <use href="#noel-renne-{{ $lieu }}" x="132" y="2"/>
                    </g>
                    {{-- Le nez rouge du renne de tête. --}}
                    <circle class="noel-nez" cx="167.200" cy="9.800" r="1.300"/>
                </svg>
            </div>
        </div>
    </div>
@endunless
