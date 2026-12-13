<div class="flex flex-col gap-8">
    <div>
        <x-bouton-retour :repli="route('service.tableau')" class="max-lg:hidden" />
        <flux:heading size="xl">
            Suivi du {{ $bar->nom }}
            <x-info>En libre-service, l’écart entre le stock théorique et le stock compté, c’est ce qui n’a pas été scanné : oublis ou vols. Compte régulièrement (Inventaire) : si le taux monte, renforce le rappel affiché sur place et les inventaires.</x-info>
        </flux:heading>
        @unless ($ouvert)
            <flux:text data-test="ferme">Le micromarché est fermé aux achats (réglage « Micromarché » des réglages avancés).</flux:text>
        @endunless
    </div>

    <div class="flex flex-wrap gap-2">
        <flux:button :href="route('service.stock.reception')" wire:navigate icon="truck">Réception</flux:button>
        <flux:button :href="route('service.stock.inventaire')" wire:navigate icon="clipboard-document-check" variant="primary">Faire l’inventaire</flux:button>
        <flux:button :href="route('service.stock')" wire:navigate icon="archive-box">
            Stock @if ($aRacheter > 0)<span class="ml-1 text-alerte" data-test="a-racheter">({{ $aRacheter }} à racheter)</span>@endif
        </flux:button>
        @if ($peutImprimer)
            <flux:button :href="route('service.micromarche.codes')" wire:navigate icon="printer" data-test="lien-codes">Codes à imprimer</flux:button>
        @endif
    </div>

    <section class="bloc" data-test="ventes">
        <flux:heading>Ventes</flux:heading>
        <div class="grid gap-4 sm:grid-cols-3">
            @foreach ($ventes as $titre => $v)
                <div>
                    <div class="text-sm text-texte-doux">{{ $titre }}</div>
                    <div class="text-2xl font-semibold tabular-nums">{{ App\Domaines\Argent\Montant::formater($v['centimes']) }}</div>
                    <div class="text-sm text-texte-doux">{{ $v['achats'] }} {{ $v['achats'] > 1 ? 'achats' : 'achat' }}, {{ $v['acheteurs'] }} PG</div>
                </div>
            @endforeach
        </div>
    </section>

    <section class="bloc" data-test="ecarts">
        <flux:heading>Écarts d’inventaire</flux:heading>

        @if ($releves->isEmpty())
            <flux:text>Pas encore d’inventaire. Le premier donne le point de départ : compte tout ce qui est sur l’étagère.</flux:text>
        @else
            @if ($releves->first()['alerte'])
                <flux:callout icon="exclamation-triangle" variant="warning" data-test="alerte-ecart">
                    <flux:callout.heading>Il manque plus que prévu au dernier inventaire.</flux:callout.heading>
                    <flux:callout.text>{{ $releves->first()['manquants'] }} articles manquent, soit {{ number_format($releves->first()['taux'], 1, ',', ' ') }} % de ce qui est sorti (seuil {{ $seuil }} %). Renforce : inventaires plus fréquents, rappel affiché sur place, présence aux heures de pointe.</flux:callout.text>
                </flux:callout>
            @endif

            <div class="overflow-x-auto">
                <table class="w-full min-w-[34rem] text-left text-sm">
                    <thead class="text-texte-doux">
                        <tr>
                            <th class="py-2 pr-3 font-medium">Inventaire</th>
                            <th class="py-2 pr-3 text-right font-medium">Vendus</th>
                            <th class="py-2 pr-3 text-right font-medium">Manquants</th>
                            <th class="py-2 pr-3 text-right font-medium">Valeur</th>
                            <th class="py-2 pr-3 text-right font-medium">Taux</th>
                            <th class="py-2 text-right font-medium">En trop</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ligne">
                        @foreach ($releves as $r)
                            <tr wire:key="releve-{{ $r['inventaire']->id }}" data-test="releve">
                                <td class="py-2 pr-3">
                                    <details>
                                        <summary class="cursor-pointer">{{ $r['inventaire']->created_at->format('d/m/Y') }}<span class="text-texte-doux"> par {{ $r['inventaire']->auteur?->nomAffiche() ?? 'un PG' }}</span></summary>
                                        <ul class="mt-1 flex flex-col gap-0.5 text-texte-doux">
                                            @forelse ($r['articles'] as $a)
                                                <li>{{ $a['ecart'] > 0 ? '+' : '' }}{{ $a['ecart'] }} {{ $a['nom'] }}</li>
                                            @empty
                                                <li>Aucun écart : le stock compté était le stock théorique.</li>
                                            @endforelse
                                        </ul>
                                    </details>
                                </td>
                                <td class="py-2 pr-3 text-right tabular-nums">{{ $r['vendus'] }}</td>
                                <td class="py-2 pr-3 text-right tabular-nums" data-test="manquants">{{ $r['manquants'] }}</td>
                                <td class="py-2 pr-3 text-right tabular-nums">{{ App\Domaines\Argent\Montant::formater($r['manquantsCentimes']) }}</td>
                                <td class="py-2 pr-3 text-right tabular-nums {{ $r['alerte'] ? 'font-semibold text-alerte' : '' }}" data-test="taux">{{ $r['taux'] === null ? '—' : number_format($r['taux'], 1, ',', ' ').' %' }}</td>
                                <td class="py-2 text-right tabular-nums">{{ $r['surplus'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <flux:text class="text-sm">« Vendus » : articles sortis par achat depuis l’inventaire précédent. « Taux » : manquants sur (vendus + manquants). La valeur est au prix d’achat moyen.</flux:text>
        @endif
    </section>
</div>
