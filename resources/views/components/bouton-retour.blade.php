{{--
    Bouton « retour » : mène à la page PARENTE de la page affichée, avec son
    nom (« Outils », « Accueil »…), jamais à la page précédente de
    l'historique, qui ramènerait sur un formulaire déjà envoyé.
    La table « page → parente » est dans App\Domaines\Navigation\PageParente.
    Rien à afficher à l'accueil (rien au-dessus).
--}}
@php($parente = \App\Domaines\Navigation\PageParente::pour(request()))
@if ($parente)
    <flux:button
        variant="ghost"
        icon="chevron-left"
        :href="$parente['url']"
        wire:navigate
        :aria-label="'Retour : '.$parente['libelle']"
        data-test="bouton-retour"
        {{ $attributes }}
    >{{ $parente['libelle'] }}</flux:button>
@endif
