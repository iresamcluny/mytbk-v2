@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Payer une conso sans compte <x-info tuto="faire-payer-sans-compte" /></flux:heading>
        <flux:text class="texte-lu">{{ $bar->nom }}, pour quelqu’un qui n’a pas de compte : il paie sur son téléphone, la conso est buquée dès que HelloAsso confirme.</flux:text>
    </div>

    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" data-test="erreur" />
    @endif

    @if ($enCours)
        @if ($enCours->estPaye())
            <flux:callout variant="success" icon="check-circle" :heading="'Payé : '.$m($enCours->montant_centimes).($enCours->buquage_id ? ', '.$servi : '')" data-test="paye" />
            @unless ($enCours->buquage_id)
                <flux:callout variant="warning" icon="exclamation-triangle" heading="Paiement reçu, mais la conso n’a pas pu être buquée." text="Prépare-la quand même ; le trésorier retrouve ce paiement dans l’historique." data-test="non-buque" wire:poll.4s="verifier" />
            @endunless
            <div class="flex flex-wrap gap-2">
                <flux:button variant="primary" wire:click="nouveau" data-test="nouveau">Nouvelle conso</flux:button>
                <flux:button :href="route('service.caisse')" wire:navigate>Retour à la caisse</flux:button>
            </div>
        @elseif ($codeQr)
            <section class="flex flex-col items-center gap-4" wire:poll.4s="verifier" data-test="qr">
                <p class="text-center text-lg font-semibold"><span class="tabular-nums">{{ $m($enCours->montant_centimes) }}</span></p>
                <div class="w-full max-w-72 rounded-lg bg-white p-3 [&>svg]:h-auto [&>svg]:w-full" role="img" aria-label="QR code de paiement HelloAsso">{!! $codeQr !!}</div>
                <flux:text class="text-center">Le client scanne avec l’appareil photo de son téléphone et paie. Cet écran se met à jour tout seul.</flux:text>
                <flux:button wire:click="abandonner" icon="x-mark" data-test="abandonner">Annuler</flux:button>
            </section>
        @else
            <flux:callout icon="information-circle" heading="Paiement abandonné." text="Rien n’a été buqué. Si le client a quand même payé, la conso sera buquée automatiquement." />
            <div><flux:button wire:click="nouveau">Nouvelle conso</flux:button></div>
        @endif
    @elseif (! $ouvert)
        <flux:callout icon="information-circle" heading="Le QR code de paiement n’est pas ouvert pour ce bar." text="Un admin l’ouvre dans les Réglages du site (rechargement en ligne et QR code en caisse), pour les bars du compte Asso." data-test="ferme" />
    @else
        <div class="flex flex-col gap-4" data-test="preparer">
            <flux:input wire:model.live.debounce.250ms="filtre" placeholder="Chercher une conso" icon="magnifying-glass" data-test="filtre" />

            <ul class="flex flex-col divide-y divide-ligne">
                @foreach ($produits as $p)
                    <li class="flex items-center gap-3 py-2" wire:key="conso-{{ $p->id }}">
                        <div class="min-w-0 flex-1">
                            <div class="truncate font-medium">{{ $p->nom }}</div>
                            <div class="text-sm text-texte-doux tabular-nums">{{ $p->prixAffiche() }}</div>
                        </div>
                        <div class="flex items-center rounded-md border border-ligne">
                            <button type="button" wire:click="moins({{ $p->id }})" class="flex size-11 items-center justify-center rounded-md text-lg text-texte-doux hover:bg-surface-2" aria-label="Un de moins : {{ $p->nom }}">−</button>
                            <span class="w-7 text-center font-semibold tabular-nums" data-test="quantite-{{ $p->id }}">{{ $quantites[$p->id] ?? 0 }}</span>
                            <button type="button" wire:click="plus({{ $p->id }})" class="flex size-11 items-center justify-center rounded-md text-lg text-texte-doux hover:bg-surface-2" aria-label="Un de plus : {{ $p->nom }}" data-test="plus-{{ $p->id }}">+</button>
                        </div>
                    </li>
                @endforeach
            </ul>

            <div class="sticky bottom-0 flex flex-wrap items-center justify-between gap-3 border-t border-ligne bg-surface py-3">
                <div>
                    <div class="text-sm text-texte-doux">{{ $nombre }} {{ $nombre > 1 ? 'articles' : 'article' }}</div>
                    <div class="text-2xl font-semibold tabular-nums" data-test="total">{{ $m($total) }}</div>
                </div>
                <div class="flex gap-2">
                    @if ($nombre > 0)
                        <flux:button wire:click="vider">Vider</flux:button>
                    @endif
                    <flux:button variant="primary" icon="qr-code" wire:click="afficher" wire:loading.attr="disabled" :disabled="$nombre === 0" data-test="afficher">Afficher le QR code</flux:button>
                </div>
            </div>
        </div>
    @endif
</div>
