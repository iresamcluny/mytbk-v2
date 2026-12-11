<nav class="mt-12 flex flex-wrap gap-x-4 gap-y-1 border-t border-ligne pt-4 text-xs text-texte-doux" aria-label="Pages légales" data-test="liens-legaux">
    <a href="{{ route('confidentialite') }}" class="hover:text-texte" wire:navigate>Confidentialité</a>
    <a href="{{ route('charte') }}" class="hover:text-texte" wire:navigate>Charte</a>
    <a href="{{ route('mentions-legales') }}" class="hover:text-texte" wire:navigate>Mentions légales</a>
</nav>
