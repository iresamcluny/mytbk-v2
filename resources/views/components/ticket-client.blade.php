{{-- Un ticket de commande vu par le client : numéro, étape en toutes lettres, lignes, montant.
     Utilisé à l'accueil (Commandes\MesCommandes) et dans « Mes commandes ». --}}
@props(['commande'])
@php($statut = $commande->statut)
@php($prete = $statut === \App\Domaines\Commandes\StatutCommande::Prete)
<div class="flex flex-col gap-1.5 border-b border-ligne py-3 last:border-b-0" data-test="ticket-client" data-ticket="{{ $commande->ticket }}" data-statut="{{ $statut->value }}">
    <div class="flex items-baseline justify-between gap-3">
        <span class="text-xl font-semibold tabular-nums">{{ $commande->ticket }}</span>
        <span class="text-sm text-texte-doux">{{ $commande->service->nom }}, {{ \App\Domaines\Amphis\Horloge::afficher($commande->prise_le, 'H:i') }}</span>
    </div>
    <div class="flex items-center gap-2 {{ $prete ? 'text-succes' : ($statut === \App\Domaines\Commandes\StatutCommande::Annulee ? 'text-texte-doux' : '') }}" data-test="etape">
        @if ($prete)
            <flux:icon.check-circle class="size-5" />
            <span class="font-medium">Prête : à retirer au comptoir</span>
        @elseif ($statut === \App\Domaines\Commandes\StatutCommande::Annulee)
            <flux:icon.arrow-uturn-left class="size-5" />
            <span>Annulée, {{ \App\Domaines\Argent\Montant::formater($commande->montant_centimes) }} remboursés</span>
        @elseif ($statut === \App\Domaines\Commandes\StatutCommande::Retiree)
            <flux:icon.check class="size-5" />
            <span>Retirée</span>
        @elseif ($statut === \App\Domaines\Commandes\StatutCommande::EnPreparation)
            <flux:icon.fire class="size-5" />
            <span>En préparation</span>
        @else
            <flux:icon.clock class="size-5" />
            <span>En attente</span>
        @endif
    </div>
    <div class="text-sm text-texte-doux">
        {{ $commande->lignes->map(fn ($l) => $l->quantite.' × '.$l->libelleComplet())->join(', ') }}
        <span class="tabular-nums">({{ \App\Domaines\Argent\Montant::formater($commande->montant_centimes) }})</span>
    </div>
</div>
