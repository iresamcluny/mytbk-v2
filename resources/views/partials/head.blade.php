<meta charset="utf-8" />
{{-- interactive-widget : sur Android, le clavier réduit la page au lieu de la
     faire glisser sous lui ; la caisse (hauteur de l'écran, sans défilement
     de page) reste ainsi en place quand on le ferme. --}}
<meta name="viewport" content="width=device-width, initial-scale=1.0, interactive-widget=resizes-content" />

<title>{{ isset($title) ? $title.' · ' : '' }}MyTBK</title>

@vite(['resources/css/app.css', 'resources/js/app.js'])
{{-- L'écran caisse reste toujours sombre (§ 7.1) : il ne suit pas le réglage d'apparence. --}}
@unless ($toujoursSombre ?? false)
    @fluxAppearance
@endunless
{{-- Taille du texte choisie dans Apparence : appliquée avant l'affichage, pour que
     la page ne saute pas. Tout est en rem : changer la taille de base suffit. --}}
<script>
    (() => {
        try {
            const taille = localStorage.getItem('mytbk.taille');
            if (['grand', 'tres-grand'].includes(taille)) document.documentElement.dataset.taille = taille;
        } catch (e) {}
    })();
</script>
