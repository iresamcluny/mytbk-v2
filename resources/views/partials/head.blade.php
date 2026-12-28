<meta charset="utf-8" />
{{-- interactive-widget : sur Android, le clavier réduit la page au lieu de la
     faire glisser sous lui ; la caisse (hauteur de l'écran, sans défilement
     de page) reste ainsi en place quand on le ferme. --}}
<meta name="csrf-token" content="{{ csrf_token() }}" />
@if (config('app.debug'))
    <meta name="mytbk-debug" content="1" />
@endif
<meta name="viewport" content="width=device-width, initial-scale=1.0, interactive-widget=resizes-content" />

<title>{{ isset($title) ? $title.' · ' : '' }}MyTBK</title>

{{-- Icône : la barre oblique d’iresam (reprise de l'ancien site). --}}
<link rel="icon" href="/favicon.svg" type="image/svg+xml" />
<link rel="icon" href="/favicon.ico" sizes="32x32" />
<link rel="apple-touch-icon" href="/apple-touch-icon.png" />
<meta name="theme-color" content="#54489a" />
{{-- Appli installable (Android, iPhone, Windows) : manifeste + service worker (resources/js/appli.js). --}}
<link rel="manifest" href="/manifest.json" />
<meta name="apple-mobile-web-app-capable" content="yes" />
<meta name="apple-mobile-web-app-title" content="MyTBK" />

@vite(['resources/css/app.css', 'resources/js/app.js'])
{{-- L'écran caisse reste toujours sombre (§ 7.1) : il ne suit pas le réglage d'apparence. --}}
@unless ($toujoursSombre ?? false)
    @fluxAppearance
@endunless
{{-- Taille du texte, thème et animations choisis dans Apparence : appliquées avant
     l'affichage, pour que la page ne saute pas. Tout est en rem : changer la
     taille de base suffit. --}}
<script>
    // Appliquée au chargement et après chaque navigation (wire:navigate remplace
    // la page et efface les attributs posés sur <html>, comme la taille du texte).
    (() => {
        const appliquer = () => {
            try {
                const taille = localStorage.getItem('mytbk.taille');
                if (['grand', 'tres-grand'].includes(taille)) document.documentElement.dataset.taille = taille;
                // Animations : « reduit » ou « normal » choisi dans Apparence ; sinon le réglage du téléphone.
                // Thème choisi dans Apparence (« noel ») ; jamais sur l'écran caisse, qui reste sobre.
                if (!@json($toujoursSombre ?? false) && localStorage.getItem('mytbk.theme') === 'noel') {
                    document.documentElement.dataset.theme = 'noel';
                    // Le traîneau passe à heure fixe (toutes les 48 s) : changer de page ne le relance pas.
                    document.documentElement.style.setProperty('--noel-depart', -(Date.now() % 48000) + 'ms');
                }
                const mouvement = localStorage.getItem('mytbk.mouvement');
                if (['reduit', 'normal'].includes(mouvement)) document.documentElement.dataset.mouvement = mouvement;
            } catch (e) {}
        };
        appliquer();
        document.addEventListener('livewire:navigated', appliquer);
    })();
</script>
