{{-- Lien vers un autre site, seulement si l'adresse (un réglage) commence par https:// : jamais de javascript: ni autre schéma.
     bouton : une ligne cliquable (lien-action) au lieu d'un lien souligné. --}}
@props(['url' => null, 'bouton' => false])
@if (is_string($url) && str_starts_with($url, 'https://'))
    <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" {{ $attributes->class([$bouton ? 'lien-action' : 'underline']) }}>{{ $slot }}@if ($bouton)<flux:icon.arrow-up-right class="size-5 shrink-0" />@endif</a>
@endif
