@props(['message' => null, 'erreur' => null])
{{--
    Le résultat d'une action, sans recharger la page : « C'est fait » ou le refus. À poser une fois,
    en haut de la vue de l'écran. Lu dans session()->flash('message' ou 'erreur', …), ou donné par
    l'écran : :$erreur (un texte), :$message (un tableau type + texte).

    Le message reste collé en haut de l'écran : sur une longue page, on a cliqué bien plus bas.
    Au chargement complet d'une page (après une redirection), c'est le gabarit (layouts/app) qui
    affiche celui de la session : ici, seulement après une action Livewire, sinon il se verrait deux fois.
--}}
@php
    $deLaSession = request()->hasHeader('X-Livewire');
    if (($message['type'] ?? null) === 'erreur') {
        $erreur ??= $message['texte'];
    }
    $erreur = $erreur ?: ($deLaSession ? session('erreur') : null);
    $reussite = $message['texte'] ?? ($deLaSession ? session('message') : null);
@endphp
@if ($erreur || $reussite)
    <div class="message-action" role="status">
        @if ($erreur)
            <flux:callout variant="danger" icon="x-circle" :heading="\App\Domaines\Annuaire\Fams156::phrase($erreur)" data-test="{{ $message ? 'message' : 'erreur' }}" />
        @else
            <flux:callout variant="success" icon="check-circle" :heading="\App\Domaines\Annuaire\Fams156::phrase($reussite)" data-test="message" />
        @endif
    </div>
@endif
