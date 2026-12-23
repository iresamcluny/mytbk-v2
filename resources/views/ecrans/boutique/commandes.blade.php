@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <x-bouton-retour class="max-lg:hidden" />
            <flux:heading size="xl">Commandes de l’e-boutique</flux:heading>
            <flux:text class="texte-lu">Les commandes sont déjà payées. Indique la date estimée et le lieu : l’acheteur est prévenu. Une commande annulée est remboursée et le stock remonte.</flux:text>
        </div>
        <flux:button icon="squares-2x2" :href="route('service.boutique.catalogue')" wire:navigate data-test="vers-catalogue">Catalogue et stock</flux:button>
    </div>

    @if ($message)
        <flux:callout :variant="$message['type'] === 'erreur' ? 'danger' : 'success'" :icon="$message['type'] === 'erreur' ? 'x-circle' : 'check-circle'" :heading="$message['texte']" data-test="message" />
    @endif

    <section class="flex flex-col gap-3" data-test="a-suivre">
        <flux:heading size="lg">À traiter ({{ $aSuivre->count() }})</flux:heading>
        @forelse ($aSuivre as $c)
            <div class="flex flex-col gap-3 rounded-lg border border-ligne p-3" wire:key="commande-{{ $c->id }}" data-cadre data-test="commande">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-medium">{{ $c->client->nomAffiche() }}</span>
                    <span class="text-sm text-texte-doux">{{ \App\Domaines\Amphis\Horloge::afficher($c->passee_le, 'd/m H:i') }} · <flux:badge size="sm">{{ $c->statut->libelle() }}</flux:badge></span>
                </div>
                <ul class="list-disc ps-5">
                    @foreach ($c->lignes as $l)
                        <li>{{ $l->quantite }} × {{ $l->libelle }}</li>
                    @endforeach
                </ul>
                <p class="tabular-nums text-texte-doux">{{ $m($c->montant_centimes) }}</p>

                <div class="flex flex-wrap items-end gap-2">
                    <flux:input type="date" wire:model="livraison.{{ $c->id }}.date" label="Livraison estimée le" class="sm:max-w-48" data-test="date" />
                    <flux:input wire:model="livraison.{{ $c->id }}.lieu" label="Lieu" placeholder="Foy’s, hall, casert…" class="sm:max-w-64" data-test="lieu" />
                    <flux:button wire:click="planifier({{ $c->id }})" data-test="planifier">{{ $c->statut === \App\Domaines\Boutique\StatutBoutique::Planifiee ? 'Changer' : 'Enregistrer' }}</flux:button>
                </div>
                @if ($c->statut === \App\Domaines\Boutique\StatutBoutique::Planifiee)
                    <p class="text-sm" data-test="livraison">Prévue le {{ $c->livraison_estimee_le->format('d/m/Y') }}, {{ $c->lieu_livraison }}.</p>
                @endif

                <div class="flex flex-wrap items-end gap-2">
                    <flux:button variant="primary" icon="check" wire:click="livrer({{ $c->id }})" data-test="livrer">Livrée</flux:button>
                    <flux:input wire:model="motifs.{{ $c->id }}" label="Motif d’annulation" placeholder="Rupture, erreur…" class="sm:max-w-64" data-test="motif" />
                    <flux:button wire:click="annuler({{ $c->id }})" wire:confirm="Annuler et rembourser cette commande ?" data-test="annuler">Annuler</flux:button>
                </div>
            </div>
        @empty
            <flux:text data-test="rien">Aucune commande à traiter.</flux:text>
        @endforelse
    </section>

    @if ($terminees->isNotEmpty())
        <section class="flex flex-col gap-2" data-test="terminees">
            <flux:heading size="lg">Dernières commandes terminées</flux:heading>
            @foreach ($terminees as $c)
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-ligne p-3" wire:key="terminee-{{ $c->id }}">
                    <span>{{ $c->client->nomAffiche() }} : {{ $c->lignes->map(fn ($l) => $l->quantite.' × '.$l->libelle)->join(', ') }}</span>
                    <span class="text-sm text-texte-doux">{{ $c->statut->libelle() }}, {{ $m($c->montant_centimes) }}</span>
                </div>
            @endforeach
        </section>
    @endif
</div>
