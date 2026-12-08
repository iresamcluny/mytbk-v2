{{--
    § 12.1 : impossible de confondre un environnement de test avec la prod.

    Deux repères :
    - une bande de texte en haut de page (dans le flux normal : elle ne passe
      jamais par-dessus le menu latéral du téléphone) ;
    - un liseré orange fixé en haut de l'écran, toujours visible, qui laisse
      passer les clics (pointer-events-none).
--}}
@unless (app()->isProduction())
    <div class="pointer-events-none fixed inset-x-0 top-0 z-50 h-1 bg-orange-500" aria-hidden="true"></div>
    <div class="w-full bg-orange-500 px-4 py-1 text-center text-xs font-bold uppercase tracking-wider text-black sm:text-sm sm:tracking-widest" data-test="bandeau-test">
        Environnement de test ({{ app()->environment() }}) · rien n’est réel
    </div>
@endunless
