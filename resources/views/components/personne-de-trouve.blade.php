{{--
    Sous une barre de recherche de PG : dit que personne ne correspond, au lieu de laisser croire
    que la page n'a pas fini de chercher. Rien tant que la saisie est trop courte.
    Le contenu précise qui est cherché : « parmi les comptes actifs, ni ZK ».
--}}
@props(['resultats', 'recherche' => ''])
@if ($resultats->isEmpty() && \App\Domaines\Annuaire\RecherchePg::assezLongue($recherche))
    <flux:text size="sm" role="status" data-test="personne-de-trouve">Personne de trouvé{{ $slot->isEmpty() ? '' : ' ' }}{{ $slot }}. Essaie la buque, la fam’s ou le nom.</flux:text>
@endif
