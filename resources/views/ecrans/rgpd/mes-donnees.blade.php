<section class="w-full">
    @include('partials.settings-heading', ['tuto' => 'recuperer-mes-donnees'])

    <x-settings.layout heading="Mes données" subheading="Ce que MyTBK garde sur toi, et ce que tu peux en faire.">
        <div class="flex flex-col gap-8">

            {{-- Identité : prénom et nom corrigés par le PG lui-même --}}
            <div data-test="identite">
                <div class="flex items-center justify-between gap-3">
                    <flux:heading>Identité</flux:heading>
                    @unless ($enModification)
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="modifier">Corriger</flux:button>
                    @endunless
                </div>

                @if ($enModification)
                    <form wire:submit="enregistrer" class="mt-3 flex flex-col gap-3">
                        <flux:input wire:model="prenom" label="Prénom" autocomplete="given-name" />
                        <flux:input wire:model="nom" label="Nom" autocomplete="family-name" />
                        <div class="flex gap-2">
                            <flux:button type="submit" variant="primary" size="sm">Enregistrer</flux:button>
                            <flux:button size="sm" variant="ghost" wire:click="abandonner">Abandonner</flux:button>
                        </div>
                    </form>
                @else
                    <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
                        <dt class="text-texte-doux">Prénom et nom</dt><dd>{{ trim($pg->prenom.' '.$pg->nom) ?: '—' }}</dd>
                        <dt class="text-texte-doux">Buque</dt><dd>{{ $pg->buque ?: '—' }}</dd>
                        <dt class="text-texte-doux">Fam’s, prom’s</dt><dd>@if ($pg->fams || $pg->promo){{ \App\Domaines\Annuaire\Fams156::fams($pg->fams) }} {{ $pg->tbk }}{{ $pg->promo }}@else—@endif</dd>
                        <dt class="text-texte-doux">Mail</dt><dd>{{ $pg->email ?: '—' }}</dd>
                        @if ($pg->identifiant)
                            <dt class="text-texte-doux">Identifiant</dt><dd>{{ $pg->identifiant }}</dd>
                        @endif
                    </dl>
                    <flux:text class="mt-2 text-xs">Ta buque et ta fam’s se corrigent par iresam : ce sont elles qui te reconnaissent en caisse. Ton mail se change dans « Mon compte ».</flux:text>
                @endif

                @if ($avantCorrection)
                    <div class="mt-3 flex items-center justify-between gap-3 rounded-lg border border-ligne bg-surface-2 px-3 py-2 text-sm" data-test="correction-enregistree">
                        <span>Correction enregistrée.</span>
                        <flux:button size="xs" variant="ghost" wire:click="annulerCorrection">Annuler</flux:button>
                    </div>
                @endif
            </div>

            <flux:separator variant="subtle" />

            {{-- Ce qui est gardé --}}
            <div>
                <flux:heading>Ce que MyTBK garde</flux:heading>
                <ul class="mt-3 flex flex-col gap-2 text-sm">
                    @forelse ($comptes as $c)
                        <li class="flex justify-between gap-3"><span>Compte {{ $c['entite']->value }}, {{ $c['entite']->libelle() }}</span><span class="tabular-nums text-texte-doux">{{ $c['mouvements'] }} mouvement{{ $c['mouvements'] > 1 ? 's' : '' }}</span></li>
                    @empty
                        <li class="text-texte-doux">Aucun compte ouvert.</li>
                    @endforelse
                    <li class="flex justify-between gap-3"><span>Groupes</span><span class="text-right text-texte-doux">{{ $pg->groupes->pluck('nom')->join(', ') ?: 'aucun' }}</span></li>
                    <li class="flex justify-between gap-3"><span>Rôles</span><span class="text-right text-texte-doux">{{ $pg->appartenances->pluck('role.nom')->join(', ') ?: 'aucun' }}</span></li>
                    <li class="flex justify-between gap-3"><span>Charte</span><span class="text-right text-texte-doux">acceptée le {{ $charteAccepteeLe?->format('d/m/Y') }}, <a href="{{ route('charte') }}" class="underline" wire:navigate>relire</a></span></li>
                </ul>
                <flux:text class="mt-3 text-sm">Pourquoi et combien de temps : voir <a href="{{ route('confidentialite') }}" class="underline" wire:navigate>Confidentialité</a>.</flux:text>
            </div>

            <flux:separator variant="subtle" />

            {{-- Export --}}
            <div>
                <flux:heading>Télécharger mes données</flux:heading>
                <flux:text class="mt-1 mb-3">Un fichier avec tout ce qui est gardé : ton compte, tous tes mouvements et leur détail, l’historique de ton compte.</flux:text>
                <flux:button size="sm" icon="arrow-down-tray" :href="route('settings.donnees.export')" data-test="exporter">Télécharger (JSON)</flux:button>
            </div>

            <flux:separator variant="subtle" />

            {{-- Effacement --}}
            <div data-test="effacement">
                <flux:heading>Effacer mes données</flux:heading>
                @if ($demande)
                    <div class="mt-3 rounded-lg border border-ligne p-3 text-sm">
                        <p class="font-medium">Demande envoyée le {{ $demande->demandee_le->format('d/m/Y') }}</p>
                        <p class="mt-1 text-texte-doux">iresam la traite sous un mois. Tant qu’elle n’est pas traitée, tu peux changer d’avis.</p>
                        <flux:button class="mt-3" size="sm" wire:click="retirerDemande">Retirer ma demande</flux:button>
                    </div>
                @else
                    <flux:text class="mt-1 mb-3">Ton prénom, ton nom, ta buque, ta fam’s et ton mail sont effacés, et ton compte est fermé. Tes mouvements restent dans la comptabilité, sans ton nom. Ton solde doit être à zéro : sinon, il faut d’abord le régler ou te le faire rembourser.</flux:text>
                    @if ($dernierRefus)
                        <flux:callout variant="warning" icon="exclamation-triangle" class="mb-3">
                            <flux:callout.text>Ta demande du {{ $dernierRefus->demandee_le->format('d/m/Y') }} n’a pas pu être traitée : {{ $dernierRefus->reponse }}</flux:callout.text>
                        </flux:callout>
                    @endif
                    <flux:button size="sm" variant="danger" wire:click="demanderEffacement" wire:confirm="Demander l’effacement de tes données ? iresam fermera ton compte. Tu pourras retirer ta demande tant qu’elle n’est pas traitée.">Demander l’effacement</flux:button>
                @endif
            </div>
        </div>
    </x-settings.layout>
</section>
