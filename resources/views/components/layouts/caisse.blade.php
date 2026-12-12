{{-- Écran caisse : mode kiosque, thème sombre, aucun menu ni accès aux comptes. --}}
<!DOCTYPE html>
<html lang="fr" class="dark">
    <head>
        @include('partials.head', ['toujoursSombre' => true])
        <meta name="theme-color" content="#000000" />
    </head>
    <body class="flex min-h-dvh flex-col bg-fond text-texte antialiased lg:h-dvh lg:overflow-hidden">
        @include('partials.bandeau-environnement')
        <main class="flex min-h-0 flex-1 flex-col">
            {{ $slot }}
        </main>
        @fluxScripts
    </body>
</html>
