{{-- Page refusée : dans l'appli installée il n'y a pas de bouton « précédent », il faut une sortie. --}}
@php
    $message = isset($exception) ? $exception->getMessage() : '';
    if ($message === '' || $message === 'This action is unauthorized.') {
        $message = 'Tu n’as pas le droit d’ouvrir cette page.';
    }
    if (isset($exception) && $exception instanceof \Illuminate\Routing\Exceptions\InvalidSignatureException) {
        $message = 'Ce lien a expiré ou il est incomplet. Refais la demande pour en recevoir un nouveau.';
    }
@endphp
<!DOCTYPE html>
<html lang="fr">
    <head>
        @include('partials.head', ['title' => 'Page refusée'])
    </head>
    <body class="flex min-h-screen items-center justify-center bg-surface p-6 text-texte">
        <main class="flex w-full max-w-md flex-col gap-4 text-center">
            <h1 class="text-xl font-semibold">Page refusée</h1>
            <p class="break-words text-texte-doux" data-test="motif-refus">{{ $message }}</p>
            <div class="flex flex-wrap justify-center gap-2">
                <flux:button type="button" onclick="history.back()">Revenir en arrière</flux:button>
                <flux:button variant="primary" :href="route('accueil')" data-test="retour-accueil">Aller à l’accueil</flux:button>
            </div>
        </main>
        @fluxScripts
    </body>
</html>
