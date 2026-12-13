{{--
    Le bilan d'une journée du service burger (§ 5). Logique : Commandes::bilan.
    Les montants viennent du journal des commandes, jamais recalculés ici.
--}}
<div class="flex flex-col gap-6" data-test="bilan">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <x-bouton-retour :repli="route('service.commandes.cuisine')" class="max-lg:hidden" />
            <flux:heading size="xl">Bilan {{ $service->nom }}</flux:heading>
            <flux:text class="first-letter:uppercase" data-test="bilan-jour">{{ $dateLisible }}</flux:text>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <flux:button size="sm" class="min-h-11" wire:click="veille" icon="chevron-left" data-test="veille">Jour d’avant</flux:button>
            @unless ($estAujourdhui)
                <flux:button size="sm" class="min-h-11" wire:click="lendemain" icon-trailing="chevron-right" data-test="lendemain">Jour d’après</flux:button>
                <flux:button size="sm" variant="ghost" class="min-h-11" wire:click="aujourdhui">Aujourd’hui</flux:button>
            @endunless
        </div>
    </div>

    <flux:card>
        <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
            <div>
                <flux:text>Tickets</flux:text>
                <flux:heading size="lg" data-test="bilan-tickets">{{ $bilan['tickets'] }}</flux:heading>
            </div>
            <div>
                <flux:text>Consos servies</flux:text>
                <flux:heading size="lg" data-test="bilan-consos">{{ $bilan['total_consos'] }}</flux:heading>
            </div>
            <div>
                <flux:text>Encaissé</flux:text>
                <flux:heading size="lg" data-test="bilan-encaisse">{{ \App\Domaines\Argent\Montant::formater($bilan['encaisse_centimes']) }}</flux:heading>
            </div>
            <div>
                <flux:text>Remboursé</flux:text>
                <flux:heading size="lg" data-test="bilan-rembourse">{{ \App\Domaines\Argent\Montant::formater($bilan['rembourse_centimes']) }}</flux:heading>
            </div>
        </div>
        <flux:text class="mt-3" data-test="bilan-attente">
            @if ($bilan['attente_moyenne'] === null)
                Aucune commande n’est encore prête : pas d’attente à calculer.
            @else
                Attente moyenne : {{ $bilan['attente_moyenne'] }} min entre la commande et « prête », la plus longue : {{ $bilan['attente_max'] }} min.
            @endif
        </flux:text>
    </flux:card>

    <section class="flex flex-col gap-2">
        <flux:heading>Ce qui s’est vendu <x-info>Les tickets annulés ne comptent pas ici : ils sont remboursés et listés plus bas.</x-info></flux:heading>
        <flux:card>
            @forelse ($bilan['consos'] as $conso)
                <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-ligne py-2 last:border-b-0" data-test="bilan-conso">
                    <div>
                        <span class="font-medium">{{ $conso['quantite'] }} × {{ $conso['libelle'] }}</span>
                        @if ($conso['options'])
                            <flux:text class="text-sm">
                                @foreach ($conso['options'] as $nom => $quantite){{ $quantite }} {{ $nom }}@unless ($loop->last), @endunless @endforeach
                            </flux:text>
                        @endif
                    </div>
                    <span>{{ \App\Domaines\Argent\Montant::formater($conso['montant_centimes']) }}</span>
                </div>
            @empty
                <flux:text>Aucune commande ce jour-là.</flux:text>
            @endforelse
        </flux:card>
    </section>

    @if ($bilan['annulations'])
        <section class="flex flex-col gap-2">
            <flux:heading>Annulations</flux:heading>
            <flux:card>
                @foreach ($bilan['annulations'] as $annulation)
                    <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-ligne py-2 last:border-b-0" data-test="bilan-annulation">
                        <div>
                            <span class="font-medium">{{ $annulation['ticket'] }}</span>
                            <flux:text class="text-sm">
                                {{ $annulation['apres_preparation'] ? 'Annulé après le début de la préparation' : 'Annulé avant la préparation' }}@if ($annulation['motif']) : {{ $annulation['motif'] }}@endif
                            </flux:text>
                        </div>
                        <span>{{ \App\Domaines\Argent\Montant::formater($annulation['montant_centimes']) }}</span>
                    </div>
                @endforeach
            </flux:card>
        </section>
    @endif
</div>
