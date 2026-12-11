{{-- Page de texte (confidentialité, mentions légales, charte) : lisible
     sans être connecté, une seule colonne, rien d'autre autour. --}}
@props(['title' => null])
<!DOCTYPE html>
<html lang="fr" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-fond text-texte antialiased">
        @include('partials.bandeau-environnement')
        <main class="mx-auto w-full max-w-2xl px-5 py-10 md:py-16">
            <div class="mb-8 flex items-center justify-between gap-4">
                <a href="{{ auth()->check() ? route('accueil') : route('login') }}" class="flex items-center gap-2 text-sm text-texte-doux hover:text-texte" wire:navigate>
                    <flux:icon.chevron-left variant="micro" />
                    {{ auth()->check() ? 'MyTBK' : 'Se connecter' }}
                </a>
                <x-app-logo-icon class="size-7 fill-current text-texte" />
            </div>
            {{ $slot }}
            @include('ecrans.rgpd.liens-legaux')
        </main>
        @fluxScripts
    </body>
</html>
