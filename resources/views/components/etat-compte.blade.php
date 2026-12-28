@props(['pg'])
{{-- L'état du PG, puis ses comptes ZK (Asso, MP) s'il y en a. --}}
<span class="inline-flex flex-wrap gap-1">
    <flux:badge size="sm" :color="$pg->etat === \App\Domaines\Annuaire\EtatCompte::Actif ? 'green' : 'zinc'">{{ $pg->etat->libelle() }}</flux:badge>
    @foreach ($pg->comptesZk() as $entite)
        <flux:badge size="sm" color="red">ZK {{ $entite->libelle() }}</flux:badge>
    @endforeach
</span>
