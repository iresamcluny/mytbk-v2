{{-- Page d'erreur autonome : ni CSS du site, ni JavaScript, ni base. Elle s'affiche aussi pendant
     une mise à jour (les fichiers du site sont alors absents) ou quand la base ne répond pas. --}}
@php($recharger ??= false)
<!DOCTYPE html>
<html lang="fr">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>{{ $titre }} · MyTBK</title>
        <style>
            :root { color-scheme: light dark; }
            body { margin: 0; min-height: 100vh; display: grid; place-items: center; box-sizing: border-box; padding: 1.5rem; font-family: system-ui, sans-serif; text-align: center; }
            main { max-width: 24rem; }
            h1 { font-size: 1.25rem; margin: 0 0 .5rem; }
            p { line-height: 1.5; }
            a { display: inline-block; min-height: 44px; box-sizing: border-box; padding: .65rem 1.25rem; border: 1px solid; border-radius: .5rem; font-weight: 600; color: inherit; text-decoration: none; }
        </style>
    </head>
    <body>
        <main data-test="page-erreur">
            <h1>{{ $titre }}</h1>
            <p>{{ $texte }}</p>
            <p>
                @if ($recharger)
                    <a href="">Réessayer</a>
                @else
                    <a href="/accueil">Aller à l’accueil</a>
                @endif
            </p>
        </main>
    </body>
</html>
