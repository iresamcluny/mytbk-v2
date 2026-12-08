{{-- § 12.1 : impossible de confondre un environnement de test avec la prod. --}}
@unless (app()->isProduction())
    <div class="sticky top-0 z-50 w-full bg-orange-500 px-4 py-1 text-center text-sm font-bold uppercase tracking-widest text-black" data-test="bandeau-test">
        Environnement de test ({{ app()->environment() }}) · rien n’est réel
    </div>
@endunless
