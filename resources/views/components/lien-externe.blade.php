{{-- Lien vers un autre site, seulement si l'adresse (un réglage) commence par https:// : jamais de javascript: ni autre schéma. --}}
@props(['url' => null])
@if (is_string($url) && str_starts_with($url, 'https://'))
    <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" {{ $attributes->class(['underline']) }}>{{ $slot }}</a>
@endif
