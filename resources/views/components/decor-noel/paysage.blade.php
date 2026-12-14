{{--
    Thème « Noël » : un petit paysage enneigé au pied du menu (collines,
    sapins, un sapin décoré, la lune). Il a sa propre place, sous le nom du
    PG : aucun texte ne passe dessus.

    Pur décor : caché hors du thème Noël (resources/css/theme-noel.css),
    jamais en mode service, ne reçoit aucun clic, ignoré des lecteurs d'écran.
    Couleurs : jetons du thème seulement (dans <defs>, en style direct : une
    règle CSS de la page n'atteint pas les copies faites par <use>).
--}}
<div class="decor-noel noel-paysage" aria-hidden="true" data-test="decor-noel-paysage">
    <svg viewBox="0 0 256 92" preserveAspectRatio="xMidYMax slice" focusable="false">
        <defs>
            <g id="noel-sapin">
                <path style="fill:var(--mytbk-noel-sapin)" d="M10 0l5.500 9h-2.800L18 17h-3l5.500 9h-21L5 17H2l5.300-8H4.500z"/>
                <path style="fill:var(--mytbk-neige);opacity:.9" d="M10 0l2.700 4.400c-1 .9-1.700-.4-2.700.4-1-.8-1.700.5-2.700-.4zM7.300 9h5.400l2.600 3.900c-1.300 1-2-.6-3.200.3-1.300-.9-2 .7-3.300-.2-1.300.9-2-.7-3.300.1z"/>
                <path style="fill:var(--mytbk-noel-tronc)" d="M8.500 26h3v4h-3z"/>
            </g>
            <path id="noel-etoile" d="M0-3.200.9-.9 3.200 0 .9.9 0 3.200-.9.9-3.200 0-.9-.9z"/>
        </defs>
        <g class="noel-ciel">
            <use href="#noel-etoile" x="28" y="14"/>
            <use href="#noel-etoile" x="92" y="8" opacity=".7"/>
            <use href="#noel-etoile" x="150" y="20" opacity=".5"/>
            <use href="#noel-etoile" x="226" y="10" opacity=".8"/>
            <path d="M196 6.500a7 7 0 1 0 6.800 9.300 5.600 5.600 0 0 1-6.800-9.300z"/>
        </g>
        <path class="noel-colline-loin" d="M0 58c30-14 62-12 96-2 38 11 70 3 104-8 22-7 40-6 56-1v45H0z"/>
        <use href="#noel-sapin" transform="translate(18 34) scale(.8)"/>
        <use href="#noel-sapin" transform="translate(206 26) scale(.9)"/>
        <use href="#noel-sapin" transform="translate(228 34) scale(.62)"/>
        <path class="noel-colline-pres" d="M0 74c26-9 50-10 78-4 40 9 72 12 110 2 26-7 48-8 68-3v23H0z"/>
        {{-- Le sapin décoré, avec son étoile. --}}
        <g transform="translate(52 30) scale(1.350)">
            <use href="#noel-sapin"/>
            <circle class="noel-boule-1" cx="6.500" cy="14" r="1.100"/>
            <circle class="noel-boule-2" cx="12.800" cy="12.300" r="1.100"/>
            <circle class="noel-boule-2" cx="4.500" cy="22.500" r="1.100"/>
            <circle class="noel-boule-1" cx="10" cy="20.500" r="1.100"/>
            <circle class="noel-boule-3" cx="15.500" cy="23" r="1.100"/>
            <use class="noel-ciel" href="#noel-etoile" x="10" y="-1.500"/>
        </g>
        <use href="#noel-sapin" transform="translate(98 48) scale(.7)"/>
        <use href="#noel-sapin" transform="translate(160 44) scale(1)"/>
    </svg>
</div>
