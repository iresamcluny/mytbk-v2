@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Recharger par QR code <x-info tuto="recharger-par-qr-en-caisse" /></flux:heading>
        <flux:text class="texte-lu">{{ $bar->nom }}, le client paie sur son téléphone, son compte Asso est crédité dès que HelloAsso confirme.</flux:text>
    </div>

    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" data-test="erreur" />
    @endif

    @if ($enCours)
        @if ($enCours->estPaye())
            <flux:callout variant="success" icon="check-circle" :heading="'Payé : '.$m($enCours->montant_centimes).' crédités à '.$enCours->pg->nomAffiche().'.'" data-test="paye" />
            <div class="flex flex-wrap gap-2">
                <flux:button variant="primary" wire:click="nouveau" data-test="nouveau">Nouveau rechargement</flux:button>
                <flux:button :href="route('service.caisse')" wire:navigate>Retour à la caisse</flux:button>
            </div>
        @elseif ($codeQr)
            <section class="flex flex-col items-center gap-4" wire:poll.4s="verifier" data-test="qr">
                <p class="text-center text-lg font-semibold">{{ $enCours->pg->nomAffiche() }}, <span class="tabular-nums">{{ $m($enCours->montant_centimes) }}</span></p>
                {{-- Noir sur blanc quel que soit le thème : c'est ce que les appareils photo lisent le mieux. --}}
                <div class="w-full max-w-72 rounded-lg bg-white p-3 [&>svg]:h-auto [&>svg]:w-full" role="img" aria-label="QR code de paiement HelloAsso">{!! $codeQr !!}</div>
                <flux:text class="text-center">Le client scanne avec l’appareil photo de son téléphone et paie. Cet écran se met à jour tout seul.</flux:text>
                <flux:button wire:click="abandonner" icon="x-mark" data-test="abandonner">Annuler</flux:button>
            </section>
        @else
            <flux:callout icon="information-circle" heading="Paiement abandonné." text="Rien n’a été crédité. Si le client a quand même payé, son compte sera crédité automatiquement." />
            <div><flux:button wire:click="nouveau">Nouveau rechargement</flux:button></div>
        @endif
    @elseif (! $ouvert)
        <flux:callout icon="information-circle" heading="Le QR code de paiement n’est pas ouvert pour ce bar." text="Un admin l’ouvre dans les Réglages du site (rechargement en ligne et QR code en caisse), pour les bars du compte Asso." data-test="ferme" />
    @else
        <div class="flex flex-col gap-4" data-test="preparer">
            @if ($client)
                <div class="flex items-center justify-between gap-3 rounded-lg border border-ligne p-2" data-test="client">
                    <span class="min-w-0 break-words font-medium">{{ $client->nomAffiche() }}</span>
                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="changerClient">Changer</flux:button>
                </div>
            @else
                <flux:input wire:model.live.debounce.300ms="recherche" label="Qui ?" placeholder="Buque, fam’s, nom…" icon="magnifying-glass" data-test="recherche" />
                @foreach ($resultats as $r)
                    <button type="button" wire:click="choisirClient({{ $r->id }})" wire:key="client-{{ $r->id }}" class="appui rounded-lg border border-ligne p-2 text-left hover:bg-surface-2">{{ $r->nomAffiche() }}</button>
                @endforeach
                <x-personne-de-trouve :$resultats :$recherche />
            @endif

            <div class="flex flex-wrap gap-2">
                @foreach ($suggestions as $s)
                    <flux:button type="button" wire:click="choisir({{ $s }})" class="appui">{{ $m($s) }}</flux:button>
                @endforeach
            </div>
            <flux:input wire:model="montant" label="Montant (€)" placeholder="20,00" inputmode="decimal" class="sm:max-w-48" data-test="montant" />
            <flux:text size="sm">Entre {{ $m($minimum) }} et {{ $m($maximum) }}.</flux:text>
            <div>
                <flux:button variant="primary" icon="qr-code" wire:click="afficher" wire:loading.attr="disabled" data-test="afficher">Afficher le QR code</flux:button>
            </div>
            <a href="{{ route('service.payer-qr') }}" wire:navigate class="lien-action" data-test="lien-sans-compte">Pas de compte ? Payer une conso par QR code</a>
        </div>
    @endif
</div>
