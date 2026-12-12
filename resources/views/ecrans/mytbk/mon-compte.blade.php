<section class="w-full">
    @include('partials.settings-heading')

    <x-settings.layout heading="Mon compte" subheading="Tes informations. Pour corriger ton prénom ou ton nom, va dans « Mes données ».">
        <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
            <dt class="text-zinc-500">Nom</dt><dd>{{ $pg->prenom }} {{ $pg->nom }}</dd>
            <dt class="text-zinc-500">Buque</dt><dd>{{ $pg->nomAffiche() }}</dd>
            <dt class="text-zinc-500">Mail</dt><dd>{{ $pg->email }}</dd>
            <dt class="text-zinc-500">État</dt><dd>{{ $pg->etat->libelle() }}</dd>
            <dt class="text-zinc-500">Alcool</dt><dd data-test="alcool">
                @if ($pg->avec_alcool)
                    Avec alcool
                @else
                    Sans alcool{{ $pg->sans_alcool_jusqu_au ? ' jusqu’au '.$pg->sans_alcool_jusqu_au->format('d/m/Y') : '' }}
                    @if ($pg->sans_alcool_impose_par_id)<span class="text-zinc-500">(décidé pour toi par un rôle)</span>@endif
                    @if ($pg->personneDeConfiance)<span class="text-zinc-500">· personne de confiance : {{ $pg->personneDeConfiance->nomAffiche() }}</span>@endif
                @endif
            </dd>
        </dl>

        <flux:separator class="my-6" />

        <div class="flex flex-col gap-6">
            @if ($absences)
                <div data-test="mode-absence">
                    <flux:heading>Mode absence</flux:heading>
                    <flux:text class="mb-3">Tu pars (stage, vacances…) ? Bloque les débits de chaque compte : plus aucune conso ni aucun envoi ne passe. Ton solde ne bouge pas, et tu débloques toi-même quand tu reviens.</flux:text>
                    <div class="flex flex-col gap-2">
                        @foreach ($absences as $a)
                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                                <div>
                                    <p class="font-medium">Compte {{ $a['entite']->value }} · {{ $a['entite']->libelle() }}</p>
                                    <p class="text-sm text-zinc-500">{{ $a['actif'] ? 'Débits bloqués' : 'Débits possibles' }}</p>
                                </div>
                                @if ($a['actif'])
                                    <flux:button size="sm" variant="primary" icon="play" wire:click="changerModeAbsence({{ $a['entite']->value }}, false)">Débloquer</flux:button>
                                @else
                                    <flux:button size="sm" icon="pause" wire:click="changerModeAbsence({{ $a['entite']->value }}, true)" wire:confirm="Bloquer tous les débits de ton compte {{ $a['entite']->libelle() }} ?">Bloquer les débits</flux:button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($pg->avec_alcool)
                <div data-test="passer-sans-alcool" class="flex flex-col gap-3">
                    <div>
                        <flux:heading>Passer en « sans alcool »</flux:heading>
                        <flux:text>La caisse et le micromarché refuseront les produits alcoolisés pendant la durée choisie, puis tout redevient normal. Tu ne peux pas l’enlever toi-même : seuls une personne de confiance que tu désignes ici, ou l’I-Resam, le peuvent.</flux:text>
                    </div>
                    <flux:input type="number" wire:model="dureeJours" label="Durée, en jours ({{ $duree['min'] }} à {{ $duree['max'] }})" min="{{ $duree['min'] }}" max="{{ $duree['max'] }}" class="max-w-48" />
                    @include('ecrans.sans-alcool._choix-personne')
                    @if ($erreurSansAlcool)<flux:text class="text-red-600">{{ $erreurSansAlcool }}</flux:text>@endif
                    <div><flux:button wire:click="passerSansAlcool" wire:confirm="Passer ton compte en « sans alcool » ? Tu ne pourras pas l’enlever toi-même.">Passer en sans alcool</flux:button></div>
                </div>
            @endif

            <div data-test="profil-alcool" class="flex flex-col gap-3">
                <div>
                    <flux:heading>Alcoolémie estimée (facultatif)</flux:heading>
                    <flux:text>La caisse estime ton taux d’alcool à partir de ce que tu bois. Avec ton poids et ton sexe, l’estimation est plus juste ; sans, elle utilise des valeurs moyennes et tu n’es pas pénalisé. Seul toi vois ces informations (les serveurs voient seulement « valeurs moyennes » ou non). Tu peux les effacer quand tu veux. Une estimation n’est jamais une preuve ni un avis médical.</flux:text>
                </div>
                <div class="flex flex-wrap items-end gap-3">
                    <flux:input type="number" wire:model="poids" label="Poids, en kg ({{ $profilBornes['min'] }} à {{ $profilBornes['max'] }})" min="{{ $profilBornes['min'] }}" max="{{ $profilBornes['max'] }}" class="max-w-40" data-test="poids" />
                    <flux:select wire:model="sexe" label="Sexe" class="max-w-40" data-test="sexe">
                        <flux:select.option value="">Non précisé</flux:select.option>
                        <flux:select.option value="h">Homme</flux:select.option>
                        <flux:select.option value="f">Femme</flux:select.option>
                    </flux:select>
                </div>
                <flux:text class="text-sm">Un changement par semaine au plus, et pas plus de {{ \App\Domaines\Reglages\Reglages::valeur('alcoolemie.poids_variation_max_kg') }} kg d’écart avec le poids précédent.
                    @if ($profilProchainChangement) Prochain changement possible à partir du {{ $profilProchainChangement->format('d/m/Y') }}.@endif
                </flux:text>
                @if ($erreurProfil)<flux:text class="text-red-600" data-test="erreur-profil">{{ $erreurProfil }}</flux:text>@endif
                <div class="flex flex-wrap gap-2">
                    <flux:button wire:click="enregistrerProfil" data-test="enregistrer-profil">Enregistrer</flux:button>
                    @if ($pg->poids_kg !== null || $pg->sexe !== null)
                        <flux:button variant="ghost" wire:click="effacerProfil" wire:confirm="Effacer ton poids et ton sexe ? Tu pourras les remettre à partir de la date indiquée ci-dessus." data-test="effacer-profil">Effacer mes informations</flux:button>
                    @endif
                </div>
            </div>

            @if ($accesCaisse)
                <div data-test="preferences-caisse" class="flex flex-col gap-3">
                    <div>
                        <flux:heading>Ma caisse</flux:heading>
                        <flux:text>Ce que tu veux voir quand tu sers en mode service. Tu peux changer quand tu veux.</flux:text>
                    </div>
                    <flux:switch wire:model="commeDHabitude" label="« Comme d’habitude »" description="Un bouton pour remettre le dernier buquage du client." data-test="pref-habitude" />
                    <flux:switch wire:model="enCeMoment" label="« En ce moment »" description="Une bande avec les consos les plus vendues à cette heure-ci." data-test="pref-en-ce-moment" />
                    <div><flux:button wire:click="enregistrerPreferencesCaisse" data-test="enregistrer-preferences-caisse">Enregistrer</flux:button></div>
                </div>
            @endif

            @if ($proteges->isNotEmpty())
                <div data-test="proteges">
                    <flux:heading>Tu es personne de confiance</flux:heading>
                    <flux:text class="mb-2">Ces PG t’ont désigné pour lever leur « sans alcool » s’ils te le demandent. Ne le fais que s’ils te le demandent vraiment.</flux:text>
                    <div class="flex flex-col gap-2">
                        @foreach ($proteges as $p)
                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                                <div>
                                    <p class="font-medium">{{ $p->nomAffiche() }}</p>
                                    <p class="text-sm text-zinc-500">{{ $p->sans_alcool_jusqu_au ? 'Jusqu’au '.$p->sans_alcool_jusqu_au->format('d/m/Y') : 'Sans date de fin' }}</p>
                                </div>
                                <flux:button size="sm" wire:click="leverPour({{ $p->id }})" wire:confirm="Lever le « sans alcool » de {{ $p->nomAffiche() }} ?">Lever</flux:button>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @unless ($bloque)
                <div>
                    <flux:heading>Bloquer mon compte</flux:heading>
                    <flux:text class="mb-2">En cas de perte, ou pour te limiter. Plus aucun buquage en caisse. Pour débloquer, passe par l’I-Resam.</flux:text>
                    <flux:button variant="danger" wire:click="seBloquer" wire:confirm="Bloquer ton compte ?">Bloquer mon compte</flux:button>
                </div>
            @endunless
        </div>
    </x-settings.layout>
</section>
