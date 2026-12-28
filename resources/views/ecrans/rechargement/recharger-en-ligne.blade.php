@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Recharger mon compte <x-info tuto="recharger-mon-compte" /></flux:heading>
        @if ($solde !== null)
            <flux:text class="texte-lu">Solde Asso : <strong @class(['tabular-nums', 'text-danger' => $solde < 0]) data-test="solde">{{ $m($solde) }}</strong>. Le compte MP se recharge en liquide, au bar MP.</flux:text>
        @endif
    </div>

    @if (\App\Domaines\Reglages\Modules::actif('envois'))
        <div>
            <flux:button icon="paper-airplane" :href="route('envoyer')" wire:navigate data-test="lien-envoyer">Envoyer de l’argent à un PG</flux:button>
        </div>
    @endif

    @if ($retour)
        @if ($retour->estPaye())
            <flux:callout variant="success" icon="check-circle" :heading="'Paiement reçu : '.$m($retour->montant_centimes).' crédités sur ton compte Asso.'" data-test="retour-paye" />
        @elseif (session('echec'))
            <flux:callout variant="danger" icon="x-circle" heading="Paiement non abouti : rien n’a été crédité." text="Carte refusée ou paiement arrêté en route. Réessaie avec une autre carte, ou recharge au bar ou auprès des harpag’s." data-test="retour-echec" />
        @else
            <flux:callout icon="clock" heading="Paiement en attente de confirmation" text="Ton compte sera crédité dès que HelloAsso nous le confirme, en général en moins d’une minute." data-test="retour-en-attente" />
        @endif
    @endif
    <x-message-action :$erreur />

    @if (! $ouvert)
        <flux:callout icon="information-circle" heading="Le rechargement en ligne est fermé pour l’instant." text="Recharge au bar, ou auprès des harpag’s (liquide, chèque, virement, CB)." data-test="ferme" />
    @elseif ($solde === null)
        <flux:callout icon="information-circle" heading="Tu n’as pas de compte Asso." text="Demande aux harpag’s de l’ouvrir." />
    @else
        <form wire:submit="payer" class="flex flex-col gap-4" data-test="payer">
            @if ($bacASable)
                <flux:callout variant="warning" icon="beaker" heading="Mode test : paiements HelloAsso fictifs (bac à sable)." />
            @endif
            <div class="flex flex-wrap gap-2">
                @foreach ($suggestions as $s)
                    <flux:button type="button" wire:click="choisir({{ $s }})" class="appui" data-test="suggestion">{{ $m($s) }}</flux:button>
                @endforeach
            </div>
            <flux:input wire:model="montant" label="Montant (€)" placeholder="20,00" inputmode="decimal" class="sm:max-w-48" data-test="montant" />
            <flux:text size="sm">
                Entre {{ $m($minimum) }} et {{ $m($maximum) }}. Le paiement se fait sur le site de HelloAsso, qui te proposera une contribution volontaire pour son fonctionnement : elle est facultative, tu peux la mettre à 0 €.
            </flux:text>
            <div>
                <flux:button type="submit" variant="primary" icon="credit-card" wire:loading.attr="disabled" data-test="valider">Payer avec HelloAsso</flux:button>
            </div>
        </form>
    @endif

    @if ($derniers->isNotEmpty())
        <section class="flex flex-col gap-3" data-test="derniers">
            <flux:heading size="lg">Mes rechargements en ligne</flux:heading>
            @foreach ($derniers as $r)
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-ligne p-3" wire:key="en-ligne-{{ $r->id }}" data-cadre>
                    <div class="min-w-0">
                        <p class="font-medium tabular-nums">{{ $m($r->montant_centimes) }}</p>
                        <p class="text-sm text-texte-doux">{{ $r->statut->libelle() }}, {{ \App\Domaines\Amphis\Horloge::afficher($r->created_at, 'd/m H:i') }}</p>
                    </div>
                    @if ($r->statut === \App\Domaines\Rechargement\StatutRechargementEnLigne::EnAttente)
                        <div class="flex flex-wrap gap-2">
                            @if ($service->peutReprendre($r))
                                <flux:button size="sm" variant="primary" wire:click="reprendre('{{ $r->uuid }}')" data-test="reprendre">Reprendre le paiement</flux:button>
                            @endif
                            <flux:button size="sm" wire:click="reverifier('{{ $r->uuid }}')" icon="arrow-path" data-test="reverifier">Revérifier</flux:button>
                            <flux:button size="sm" variant="ghost" wire:click="annuler('{{ $r->uuid }}')" wire:confirm="Annuler ce paiement ? Si tu as déjà payé, ton compte sera quand même crédité." data-test="annuler">Annuler</flux:button>
                        </div>
                    @endif
                </div>
            @endforeach
        </section>
    @endif
</div>
