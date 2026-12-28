{{--
    Le résultat d'une action, sans recharger la page : « C'est fait » ou le refus, laissés par
    session()->flash('message' ou 'erreur', …). À poser une fois, en haut de la vue de l'écran.

    Le message reste collé en haut de l'écran : sur une longue page, on a cliqué bien plus bas.
    Au chargement complet d'une page (après une redirection), c'est le gabarit (layouts/app) qui
    l'affiche : ici, seulement après une action Livewire, sinon il se verrait deux fois.
--}}
@if (request()->hasHeader('X-Livewire') && (session('message') || session('erreur')))
    <div class="message-action" role="status">
        @if (session('erreur'))
            <flux:callout variant="danger" icon="x-circle" :heading="session('erreur')" data-test="erreur" />
        @else
            <flux:callout variant="success" icon="check-circle" :heading="session('message')" data-test="message" />
        @endif
    </div>
@endif
