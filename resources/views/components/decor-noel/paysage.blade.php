{{--
    Thème « Noël » : un paysage enneigé au pied de la page (collines, sapins,
    un sapin décoré, un bonhomme de neige, la lune). Il a sa propre place sous
    le contenu : aucun texte ne passe dessus. Le dessin garde sa taille et
    reste centré ; les collines continuent des deux côtés sur un grand écran.

    Pur décor : caché hors du thème Noël (resources/css/theme-noel.css),
    jamais en mode service, ne reçoit aucun clic, ignoré des lecteurs d'écran.
    Couleurs : jetons du thème seulement (dans <defs>, en style direct : une
    règle CSS de la page n'atteint pas les copies faites par <use>).
--}}
@unless (app(\App\Domaines\Droits\ModeService::class)->estEnModeService())
    <div class="decor-noel noel-paysage" aria-hidden="true" data-test="decor-noel-paysage">
        <svg viewBox="0 0 720 96" focusable="false">
            <defs>
                <g id="noel-sapin">
                    <path style="fill:var(--mytbk-noel-sapin)" d="M10 0l5.500 9h-2.800L18 17h-3l5.500 9h-21L5 17H2l5.300-8H4.500z"/>
                    <path style="fill:var(--mytbk-neige);opacity:.9" d="M10 0l2.700 4.400c-1 .9-1.700-.4-2.700.4-1-.8-1.700.5-2.700-.4zM7.300 9h5.400l2.600 3.900c-1.300 1-2-.6-3.200.3-1.300-.9-2 .7-3.300-.2-1.300.9-2-.7-3.300.1z"/>
                    <path style="fill:var(--mytbk-noel-tronc)" d="M8.500 26h3v4h-3z"/>
                </g>
                <path id="noel-etoile" d="M0-3.200.9-.9 3.200 0 .9.9 0 3.200-.9.9-3.200 0-.9-.9z"/>
            </defs>
            <g class="noel-ciel">
                <use href="#noel-etoile" x="-240" y="22" opacity=".6"/>
                <use href="#noel-etoile" x="-100" y="14"/>
                <use href="#noel-etoile" x="40" y="20" opacity=".8"/>
                <use href="#noel-etoile" x="110" y="9" opacity=".5"/>
                <use href="#noel-etoile" x="205" y="26" opacity=".7"/>
                <use href="#noel-etoile" x="262" y="8"/>
                <use href="#noel-etoile" x="400" y="18" opacity=".6"/>
                <use href="#noel-etoile" x="470" y="7" opacity=".9"/>
                <use href="#noel-etoile" x="566" y="25" opacity=".5"/>
                <use href="#noel-etoile" x="684" y="15" opacity=".8"/>
                <use href="#noel-etoile" x="820" y="12" opacity=".6"/>
                <use href="#noel-etoile" x="960" y="21"/>
                <path d="M612 6.500a7 7 0 1 0 6.800 9.300 5.600 5.600 0 0 1-6.800-9.300z"/>
            </g>
            <path class="noel-colline-loin" d="M-1000 62H-40c80 0 120-18 190-16 80 2 120 18 200 16 80-2 120-22 210-20 80 2 120 16 200 18h960v36h-2720z"/>
            <use href="#noel-sapin" transform="translate(-400 38) scale(.8)"/>
            <use href="#noel-sapin" transform="translate(-262 42) scale(.65)"/>
            <use href="#noel-sapin" transform="translate(-122 36) scale(.85)"/>
            <use href="#noel-sapin" transform="translate(56 35) scale(.7)"/>
            <use href="#noel-sapin" transform="translate(122 20) scale(.9)"/>
            <use href="#noel-sapin" transform="translate(158 30) scale(.6)"/>
            <use href="#noel-sapin" transform="translate(488 22) scale(.8)"/>
            <use href="#noel-sapin" transform="translate(532 13) scale(1)"/>
            <use href="#noel-sapin" transform="translate(582 25) scale(.65)"/>
            <use href="#noel-sapin" transform="translate(684 36) scale(.7)"/>
            <use href="#noel-sapin" transform="translate(840 38) scale(.8)"/>
            <use href="#noel-sapin" transform="translate(934 43) scale(.6)"/>
            <use href="#noel-sapin" transform="translate(1080 37) scale(.85)"/>
            <path class="noel-colline-pres" d="M-1000 80H-60c90 0 150-12 240-10 90 2 140 14 230 12 90-2 150-16 230-14 60 2 100 10 160 12h920v16h-2720z"/>
            <use href="#noel-sapin" transform="translate(78 50) scale(.85)"/>
            <use href="#noel-sapin" transform="translate(206 49) scale(.75)"/>
            <use href="#noel-sapin" transform="translate(441 55) scale(.9)"/>
            <use href="#noel-sapin" transform="translate(618 36) scale(1.100)"/>
            <use href="#noel-sapin" transform="translate(656 52) scale(.6)"/>
            {{-- Le sapin décoré, avec son étoile. --}}
            <g transform="translate(284 33) scale(1.500)">
                <use href="#noel-sapin"/>
                <circle class="noel-boule-1" cx="6.500" cy="14" r="1.100"/>
                <circle class="noel-boule-2" cx="12.800" cy="12.300" r="1.100"/>
                <circle class="noel-boule-2" cx="4.500" cy="22.500" r="1.100"/>
                <circle class="noel-boule-1" cx="10" cy="20.500" r="1.100"/>
                <circle class="noel-boule-3" cx="15.500" cy="23" r="1.100"/>
                <use class="noel-ciel" href="#noel-etoile" x="10" y="-1.500"/>
            </g>
            {{-- Le bonhomme de neige. --}}
            <g class="noel-bonhomme">
                <circle cx="352" cy="75" r="7"/>
                <circle cx="352" cy="64.300" r="4.700"/>
                <path class="noel-chapeau" d="M347.800 60.600h8.400v-1.300h-1.700v-4.700h-5v4.700h-1.700z"/>
                <path class="noel-echarpe" d="M347.700 66.600c2.900 1.600 5.700 1.600 8.600 0M354.300 67.500l1.300 4.600"/>
                <path class="noel-carotte" d="M352.200 64l4 .9-4 .7z"/>
                <path class="noel-charbon" d="M350.300 62.700h.01M353.700 62.700h.01M352 72h.01M352 76h.01"/>
            </g>
        </svg>
    </div>
@endunless
