{{-- Écran caisse : mode kiosque, thème sombre, aucun menu ni accès aux comptes. --}}
<!DOCTYPE html>
<html lang="fr" class="dark">
    <head>
        @include('partials.head', ['toujoursSombre' => true])
        <meta name="theme-color" content="#000000" />
    </head>
    <body class="flex h-dvh flex-col overflow-hidden bg-fond text-texte antialiased">
        @include('partials.bandeau-environnement')
        <main class="min-h-0 flex-1">
            {{ $slot }}
        </main>
        @fluxScripts
    </body>
</html>
