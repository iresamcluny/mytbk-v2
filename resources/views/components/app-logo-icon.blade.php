{{--
    Icône de MyTBK : la barre oblique dégradée de l'I-Resam, reprise de l'ancien
    site. Les couleurs sont celles du logo (pas des jetons : un logo ne change pas
    avec le thème). Un identifiant unique par icône, sinon le dégradé disparaît
    quand une autre copie de l'icône est cachée (menu replié sur téléphone).
--}}
@php($degrade = 'logo-iresam-'.\Illuminate\Support\Str::random(6))
<svg {{ $attributes }} viewBox="0 0 24 32" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
    <defs>
        <linearGradient id="{{ $degrade }}" x1="1" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#54489a" />
            <stop offset="0.55" stop-color="#c9649e" />
            <stop offset="1" stop-color="#ea9ac0" />
        </linearGradient>
    </defs>
    <path d="M14 0h10L10 32H0z" fill="url(#{{ $degrade }})" />
</svg>
