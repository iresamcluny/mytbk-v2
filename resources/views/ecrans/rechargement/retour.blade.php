@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<x-layouts.page>
    <div class="flex flex-col gap-4" data-test="retour-helloasso">
        @if ($rechargement->estPaye())
            <flux:heading size="xl">Paiement reçu</flux:heading>
            <flux:callout variant="success" icon="check-circle" :heading="$rechargement->origine === \App\Domaines\Rechargement\RechargementEnLigne::ORIGINE_PASSAGE ? 'Merci ! '.$m($rechargement->montant_centimes).' payés.' : 'Le compte est crédité de '.$m($rechargement->montant_centimes).'.'" data-test="paye" />
            <flux:text class="texte-lu">Tu peux fermer cette page.</flux:text>
        @elseif ($echec)
            <flux:heading size="xl">Paiement non abouti</flux:heading>
            <flux:text class="texte-lu" data-test="echec">Carte refusée ou paiement arrêté en route : rien n’a été crédité. Essaie avec une autre carte, ou paie autrement au bar.</flux:text>
            @if (app(\App\Domaines\Rechargement\RechargementsEnLigne::class)->peutReprendre($rechargement))
                <div><flux:button variant="primary" :href="$rechargement->lien_paiement" icon="arrow-path" data-test="reessayer">Réessayer</flux:button></div>
            @endif
        @elseif ($rechargement->statut === \App\Domaines\Rechargement\StatutRechargementEnLigne::Abandonne)
            <flux:heading size="xl">Paiement abandonné</flux:heading>
            <flux:text class="texte-lu">Rien n’a été crédité. Si tu as quand même payé, le compte sera crédité dès que HelloAsso nous le confirme.</flux:text>
        @else
            <flux:heading size="xl">Paiement en attente</flux:heading>
            <flux:text class="texte-lu" data-test="en-attente">
                HelloAsso ne nous a pas encore confirmé le paiement. Le compte sera crédité automatiquement dès la confirmation, en général en moins d’une minute.
            </flux:text>
            <div>
                <flux:button :href="request()->url()" icon="arrow-path">Revérifier</flux:button>
            </div>
        @endif
    </div>
</x-layouts.page>
