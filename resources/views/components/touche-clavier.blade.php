{{-- Une touche du clavier affichée à l'écran (« F1 », « ⏎ », « Échap »). Masquée sur téléphone. --}}
<kbd {{ $attributes->class('hidden min-w-5 items-center justify-center rounded-md border border-ligne px-1 font-sans text-[0.6875rem] leading-5 font-medium text-texte-doux lg:inline-flex') }}>{{ $slot }}</kbd>
