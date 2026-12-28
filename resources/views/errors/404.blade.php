{{-- Un message écrit par le site (« Pas de PDF pour cette réservation. ») reste ; ceux de Laravel sont en anglais. --}}
@php
    $message = isset($exception) ? $exception->getMessage() : '';
    if ($message === '' || str_starts_with($message, 'No query results') || str_starts_with($message, 'The route')) {
        $message = 'Cette page n’existe pas, ou n’existe plus. Vérifie l’adresse ou repars de l’accueil.';
    }
@endphp
@include('errors._page', ['titre' => 'Page introuvable', 'texte' => $message])
