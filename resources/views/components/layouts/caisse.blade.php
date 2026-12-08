{{-- Écran caisse : mode kiosque, thème sombre, aucun menu ni accès aux comptes. --}}
<!DOCTYPE html>
<html lang="fr" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-900 text-white antialiased">
        @include('partials.bandeau-environnement')
        <main class="p-6">
            {{ $slot }}
        </main>
        @fluxScripts
    </body>
</html>
