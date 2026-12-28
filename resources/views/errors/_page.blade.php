{{--
    Une page d'erreur du site, en français, avec une sortie (404, 419, 429, 500, 503).
    Aucune requête en base ici : elle doit s'afficher même quand la base est tombée.
    Variables : titre, message, et « reessayer » (vrai : recharger la page a un sens).
--}}
<!DOCTYPE html>
<html lang="fr">
    <head>
        @include('partials.head', ['title' => $titre])
    </head>
    <body class="flex min-h-screen items-center justify-center bg-surface p-6 text-texte">
        <main class="flex w-full max-w-md flex-col gap-4 text-center">
            <h1 class="text-xl font-semibold">{{ $titre }}</h1>
            <p class="break-words text-texte-doux" data-test="motif-erreur">{{ $message }}</p>
            <div class="flex flex-wrap justify-center gap-2">
                @if ($reessayer ?? false)
                    <flux:button type="button" onclick="window.top.location.reload()">Réessayer</flux:button>
                @endif
                <flux:button variant="primary" :href="route('accueil')" data-test="retour-accueil">Aller à l’accueil</flux:button>
            </div>
        </main>
        @fluxScripts
    </body>
</html>
