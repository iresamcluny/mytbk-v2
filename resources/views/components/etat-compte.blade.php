@props(['etat'])
<flux:badge size="sm" :color="match($etat) {
    \App\Domaines\Annuaire\EtatCompte::Actif => 'green',
    \App\Domaines\Annuaire\EtatCompte::Bloque => 'red',
    \App\Domaines\Annuaire\EtatCompte::Desactive => 'zinc',
    \App\Domaines\Annuaire\EtatCompte::Archive => 'zinc',
}">{{ $etat->libelle() }}</flux:badge>
