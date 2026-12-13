{{-- Page de projection d'un amphi : plein écran, sans menu, pour le PC de l'amphi. --}}
<!DOCTYPE html>
<html lang="fr">
    <head>
        @include('partials.head')
    </head>
    <body class="flex h-dvh flex-col overflow-hidden bg-fond text-texte antialiased">
        <main class="flex min-h-0 flex-1 flex-col">
            {{ $slot }}
        </main>
        @fluxScripts
    </body>
</html>
