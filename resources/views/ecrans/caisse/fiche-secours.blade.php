{{-- La fiche à garder près de la caisse, et la feuille à remplir. S'imprime avec le navigateur. --}}
<x-layouts.app title="Fiche de secours">
    <div class="flex flex-col gap-6" data-test="fiche-secours">
        <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
            <flux:heading size="xl">Fiche de secours</flux:heading>
            <flux:button variant="primary" icon="printer" x-on:click="window.print()">Imprimer</flux:button>
        </div>

        <section class="bloc flex flex-col gap-2">
            <flux:heading size="lg">Le réseau est coupé, le PC marche</flux:heading>
            <ol class="texte-lu list-decimal pl-5">
                <li>Ne ferme pas la caisse et ne recharge pas la page.</li>
                <li>Buque comme d’habitude : le bandeau « Hors ligne » confirme que les ventes sont gardées. Pas de PIN demandé.</li>
                <li>Une même personne est limitée à {{ $plafond }} pendant la coupure.</li>
                <li>Au retour du réseau, tout part seul. Vérifie que le bandeau disparaît.</li>
                <li>S’il reste des ventes « à traiter », le zident ou le trésorier les voit dans Outils, Secours de la caisse.</li>
            </ol>
        </section>

        <section class="bloc flex flex-col gap-2">
            <flux:heading size="lg">Le PC est mort, ou la page a été fermée sans réseau</flux:heading>
            <ol class="texte-lu list-decimal pl-5">
                <li>Note chaque vente sur la feuille ci-dessous, avec l’heure.</li>
                <li>Après minuit, écris la date du lendemain.</li>
                <li>Le lendemain, recopie la feuille dans le modèle CSV et importe-la dans Outils, Secours de la caisse.</li>
            </ol>
        </section>

        @if ($consos->isNotEmpty())
            <section class="bloc flex flex-col gap-2" data-test="consos-du-bar">
                <flux:heading size="lg">Consos du {{ $bar->nom }} et prix d’aujourd’hui</flux:heading>
                <ul class="grid gap-x-6 text-sm sm:grid-cols-2 print:grid-cols-3">
                    @foreach ($consos as $c)
                        <li class="flex justify-between gap-3 border-b border-ligne py-1"><span class="min-w-0 break-words">{{ $c->nom }}</span><span class="shrink-0 tabular-nums">{{ \App\Domaines\Argent\Montant::formater($c->prix_centimes) }}</span></li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="flex flex-col gap-2 break-before-page">
            <flux:heading size="lg">Feuille de la soirée</flux:heading>
            <p>Bar : ……………………… Date : ……………………… Feuille n° ………</p>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[min(34rem,100%)] border-collapse text-sm">
                    <thead>
                        <tr>
                            @foreach (['Heure', 'Client (buque, fam’s, prom’s)', 'Conso', 'Quantité', 'Serveur'] as $titre)
                                <th class="border border-ligne px-2 py-1 text-left">{{ $titre }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @for ($i = 0; $i < 28; $i++)
                            <tr class="h-8">
                                @for ($c = 0; $c < 5; $c++)
                                    <td class="border border-ligne"></td>
                                @endfor
                            </tr>
                        @endfor
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-layouts.app>
