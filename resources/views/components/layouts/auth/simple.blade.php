<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-surface text-texte antialiased">
        @include('partials.bandeau-environnement')
        {{-- La ligne en dégradé de l'I-Resam, comme sur l'ancien site. --}}
        <div class="h-1 w-full" style="background: var(--mytbk-degrade)" aria-hidden="true"></div>
        <div class="bg-background flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10">
            <div class="flex w-full max-w-sm flex-col gap-2">
                <a href="{{ route('home') }}" class="flex flex-col items-center gap-3" wire:navigate>
                    <x-app-logo-icon class="h-12 w-auto" />
                    <span class="sr-only">MyTBK</span>
                </a>
                <div class="flex flex-col gap-6">
                    {{ $slot }}
                </div>
                @include('ecrans.rgpd.liens-legaux')
            </div>
        </div>
        @fluxScripts
    </body>
</html>
