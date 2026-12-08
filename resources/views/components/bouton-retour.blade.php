{{--
    Bouton « retour » : revient à la page précédente du site, comme la flèche
    du navigateur. Si on arrive directement sur la page (lien partagé, appli
    installée), il mène à $repli (l'accueil par défaut).
--}}
@props(['repli' => route('accueil')])

<flux:button
    variant="ghost"
    icon="arrow-left"
    :href="$repli"
    x-data
    x-on:click="if (document.referrer.startsWith(location.origin) && history.length > 1) { $event.preventDefault(); history.back(); }"
    aria-label="Retour"
    data-test="bouton-retour"
    {{ $attributes }}
/>
