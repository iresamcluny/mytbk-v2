@props(['pg', 'entites' => \App\Domaines\Argent\Entite::cases()])
{{-- Un compte ZK (bloqué à la main) : pourquoi, et qui voir. Le blocage automatique des negat'ss a son propre message (alerte-negatif). --}}
@foreach ($entites as $entite)
    @if ($pg->estZk($entite) && $pg->motifZk($entite) !== \App\Domaines\Annuaire\BlocageNegatss::MOTIF)
        <flux:callout variant="danger" icon="lock-closed" heading="Ton compte {{ $entite->libelle() }} est ZK (bloqué)" data-test="compte-bloque-{{ $entite->value }}">
            <flux:callout.text>{{ $pg->motifZk($entite) ? $pg->motifZk($entite).' : tu' : 'Tu' }} peux encore recharger. Pour le débloquer, vois le trésorier ou l’I-Resam.</flux:callout.text>
        </flux:callout>
    @endif
@endforeach
