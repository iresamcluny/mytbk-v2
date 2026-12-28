<section class="w-full">
    @include('partials.settings-heading', ['tuto' => 'bloquer-mon-compte'])

    <x-message-action />

    <x-settings.layout heading="Mon compte" subheading="Tes informations. Pour corriger ton prénom ou ton nom, va dans « Mes données ».">
        <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
            <dt class="text-texte-doux">Nom</dt><dd>{{ $pg->prenom }} {{ $pg->nom }}</dd>
            <dt class="text-texte-doux">Buque</dt><dd>{{ $pg->nomAffiche() }}</dd>
            <dt class="text-texte-doux">Mail</dt><dd>{{ $pg->email ?: 'aucun' }}</dd>
            @if ($pg->identifiant)
                <dt class="text-texte-doux">Identifiant</dt><dd data-test="identifiant">{{ $pg->identifiant }}</dd>
            @endif
            <dt class="text-texte-doux">État</dt><dd>{{ $pg->libelleEtat() }}</dd>
            <dt class="text-texte-doux">Alcool</dt><dd data-test="alcool">
                @if ($pg->avec_alcool)
                    Avec alcool
                @else
                    Sans alcool{{ $pg->sans_alcool_jusqu_au ? ' jusqu’au '.$pg->sans_alcool_jusqu_au->format('d/m/Y') : '' }}
                    @if ($pg->sans_alcool_impose_par_id)<span class="text-texte-doux">(décidé pour toi par un rôle)</span>@endif
                    @if ($pg->personneDeConfiance)<span class="text-texte-doux">(personne de confiance : {{ $pg->personneDeConfiance->nomAffiche() }})</span>@endif
                @endif
            </dd>
        </dl>

        <flux:separator class="my-6" />

        <div class="flex flex-col gap-6">
            @if ($absences)
                <div data-test="mode-absence">
                    <flux:heading>Mode absence</flux:heading>
                    <flux:text class="mb-3">Tu pars ? Bloque les débits de chaque compte. Ton solde ne bouge pas et tu débloques toi-même.</flux:text>
                    <div class="flex flex-col gap-2">
                        @foreach ($absences as $a)
                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-ligne p-3 ">
                                <div>
                                    <p class="font-medium">{{ $a['entite']->libelle() }}</p>
                                    <p class="text-sm text-texte-doux">{{ $a['actif'] ? 'Débits bloqués' : 'Débits possibles' }}</p>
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
                        <flux:text>La caisse et le micromarché refuseront l’alcool pendant la durée choisie. Tu ne peux pas l’enlever toi-même : seuls une personne de confiance que tu désignes, ou iresam, le peuvent.</flux:text>
                    </div>
                    <flux:input type="number" wire:model="dureeJours" label="Durée, en jours ({{ $duree['min'] }} à {{ $duree['max'] }})" min="{{ $duree['min'] }}" max="{{ $duree['max'] }}" class="max-w-48" />
                    @include('ecrans.sans-alcool._choix-personne')
                    @if ($erreurSansAlcool)<flux:text class="text-danger">{{ $erreurSansAlcool }}</flux:text>@endif
                    <div><flux:button wire:click="passerSansAlcool" wire:confirm="Passer ton compte en « sans alcool » ? Tu ne pourras pas l’enlever toi-même.">Passer en sans alcool</flux:button></div>
                </div>
            @endif

            <div id="adresse-mail" data-test="email" class="flex scroll-mt-20 flex-col gap-3">
                <div>
                    <flux:heading>Adresse mail <x-info>Tu reçois un lien sur la nouvelle adresse, à confirmer en étant connecté. Ton adresse actuelle reste valable jusque-là et elle est prévenue de la demande.</x-info></flux:heading>
                    <flux:text>Adresse actuelle : {{ $pg->email ?: 'aucune, ajoutes-en une pour retrouver ton mot de passe' }}</flux:text>
                </div>
                @if (session('erreur-email'))<flux:text class="text-danger" data-test="erreur-email-lien">{{ session('erreur-email') }}</flux:text>@endif
                @if ($changementEmail)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-ligne p-3" data-test="email-en-attente">
                        <flux:text>En attente de confirmation : <strong>{{ $changementEmail->nouvel_email }}</strong>. Ouvre le lien reçu à cette adresse.</flux:text>
                        <flux:button size="sm" variant="ghost" wire:click="annulerChangementEmail" data-test="annuler-email">Annuler</flux:button>
                    </div>
                @endif
                <flux:input type="email" wire:model="nouvelEmail" label="Nouvelle adresse" autocomplete="email" class="max-w-96" data-test="email-saisie" />
                <flux:input type="password" wire:model="motDePasseEmail" label="Ton mot de passe" viewable autocomplete="current-password" class="max-w-96" data-test="email-mot-de-passe" />
                @if ($erreurEmail)<flux:text class="text-danger" data-test="erreur-email">{{ $erreurEmail }}</flux:text>@endif
                <div>
                    <x-sauvegarde texte="Lien envoyé"><flux:button wire:click="demanderChangementEmail" x-on:click="demander()" data-test="demander-email">Envoyer le lien de confirmation</flux:button></x-sauvegarde>
                </div>
            </div>

            <div data-test="telephone" class="flex flex-col gap-3">
                <div>
                    <flux:heading>Téléphone (facultatif) <x-info>Ton numéro apparaît dans l’annuaire et dans la Vcard de ta prom’s, pour tous les PG connectés. Coche « Masquer » pour qu’ils ne le voient pas. Tu peux l’effacer quand tu veux.</x-info></flux:heading>
                </div>
                <flux:input type="tel" wire:model="telephone" label="Numéro" placeholder="06 12 34 56 78" class="max-w-64" data-test="telephone-saisie" />
                <flux:checkbox wire:model="telephoneMasque" label="Masquer mon numéro dans l’annuaire" data-test="telephone-masque" />
                @if ($erreurTelephone)<flux:text class="text-danger" data-test="erreur-telephone">{{ $erreurTelephone }}</flux:text>@endif
                <div class="flex flex-wrap gap-2">
                    <x-sauvegarde><flux:button wire:click="enregistrerTelephone" x-on:click="demander()" data-test="enregistrer-telephone">Enregistrer</flux:button></x-sauvegarde>
                    @if ($pg->telephone)
                        <flux:button variant="ghost" wire:click="effacerTelephone" wire:confirm="Effacer ton numéro de téléphone ?" data-test="effacer-telephone">Effacer mon numéro</flux:button>
                    @endif
                </div>
            </div>

            <x-installer-appli />

            <div data-test="notifications" class="flex flex-col gap-3">
                <div>
                    <flux:heading>Notifications <x-info tuto="regler-mes-notifications">Tes notifications (réponse à une contestation, réservation d’amphi, compte en négatif…) s’affichent en haut de l’accueil. Choisis ce que tu veux recevoir. Tu peux aussi les recevoir sur ton téléphone ou ton PC, appareil par appareil, et par mail. Les mails de sécurité (changement d’adresse, mot de passe oublié) partent toujours.</x-info></flux:heading>
                </div>
                @if ($clePush)
                    {{-- Abonnement de CET appareil (resources/js/appli.js). wire:ignore : l'état vient du navigateur. --}}
                    <div wire:ignore x-data="notificationsPush(@js($clePush))" data-test="notifications-push" class="flex flex-col gap-2">
                        <div x-show="etat === 'inactif'" x-cloak>
                            <flux:button icon="bell" x-on:click="activer()" x-bind:disabled="occupe" data-test="activer-push">Recevoir les notifications sur cet appareil</flux:button>
                        </div>
                        <div x-show="etat === 'actif'" x-cloak class="flex flex-wrap items-center gap-3">
                            <p class="text-sm text-texte-doux">Tu reçois les notifications sur cet appareil.</p>
                            <flux:button size="sm" variant="ghost" x-on:click="desactiver()" x-bind:disabled="occupe" data-test="desactiver-push">Ne plus les recevoir ici</flux:button>
                        </div>
                        <p x-show="etat === 'installer'" x-cloak class="text-sm text-texte-doux">Sur iPhone, installe d’abord l’appli MyTBK (juste au-dessus), puis ouvre-la et reviens ici pour activer les notifications.</p>
                        <p x-show="etat === 'refuse'" x-cloak class="text-sm text-texte-doux">Les notifications de MyTBK sont bloquées sur cet appareil. Autorise-les dans les réglages du téléphone ou du navigateur, puis reviens ici.</p>
                        <p x-show="etat === 'indisponible'" x-cloak class="text-sm text-texte-doux">Ce navigateur ne sait pas recevoir de notifications.</p>
                        <p x-show="erreur" x-text="erreur" x-cloak class="text-sm text-danger" role="alert"></p>
                    </div>
                @endif
                <flux:checkbox.group wire:model="notificationsActives" label="Ce que je veux recevoir" data-test="notifications-types">
                    @foreach (\App\Domaines\Notifications\TypeNotification::cases() as $type)
                        <flux:checkbox value="{{ $type->value }}" label="{{ $type->libelle() }}" description="{{ $type->description() }}" data-test="notification-{{ $type->value }}" />
                    @endforeach
                </flux:checkbox.group>
                <flux:checkbox wire:model="notificationsMail" label="Me les envoyer aussi par mail" data-test="notifications-mail" />
                <div>
                    <x-sauvegarde><flux:button wire:click="enregistrerNotifications" x-on:click="demander()" data-test="enregistrer-notifications">Enregistrer</flux:button></x-sauvegarde>
                </div>
            </div>

            <div data-test="profil-alcool" class="flex flex-col gap-3">
                <div>
                    <flux:heading>Alcoolémie estimée (facultatif)</flux:heading>
                    <flux:text>La caisse estime ton taux d’alcool. Avec ton poids et ton sexe c’est plus juste, sans elle prend des valeurs moyennes. Seul toi les vois et tu peux les effacer. Une estimation n’est ni une preuve ni un avis médical.</flux:text>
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
                @if ($erreurProfil)<flux:text class="text-danger" data-test="erreur-profil">{{ $erreurProfil }}</flux:text>@endif
                <div class="flex flex-wrap gap-2">
                    <x-sauvegarde><flux:button wire:click="enregistrerProfil" x-on:click="demander()" data-test="enregistrer-profil">Enregistrer</flux:button></x-sauvegarde>
                    @if ($pg->poids_kg !== null || $pg->sexe !== null)
                        <flux:button variant="ghost" wire:click="effacerProfil" wire:confirm="Effacer ton poids et ton sexe ? Tu pourras les remettre à partir de la date indiquée ci-dessus." data-test="effacer-profil">Effacer mes informations</flux:button>
                    @endif
                </div>
            </div>

            @if ($proteges->isNotEmpty())
                <div data-test="proteges">
                    <flux:heading>Tu es personne de confiance</flux:heading>
                    <flux:text class="mb-2">Ces PG t’ont désigné pour lever leur « sans alcool » s’ils te le demandent.</flux:text>
                    <div class="flex flex-col gap-2">
                        @foreach ($proteges as $p)
                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-ligne p-3 ">
                                <div>
                                    <p class="font-medium">{{ $p->nomAffiche() }}</p>
                                    <p class="text-sm text-texte-doux">{{ $p->sans_alcool_jusqu_au ? 'Jusqu’au '.$p->sans_alcool_jusqu_au->format('d/m/Y') : 'Sans date de fin' }}</p>
                                </div>
                                <flux:button size="sm" wire:click="leverPour({{ $p->id }})" wire:confirm="Lever le « sans alcool » de {{ $p->nomAffiche() }} ?">Lever</flux:button>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($absences)
                <div data-test="se-bloquer">
                    <flux:heading>Bloquer un compte (ZK)</flux:heading>
                    <flux:text class="mb-2">En cas de perte, ou pour te limiter. Chaque compte se bloque séparément. Pour débloquer, passe par iresam.</flux:text>
                    <div class="flex flex-wrap items-center gap-3">
                        @foreach ($absences as $a)
                            @if ($pg->estZk($a['entite']))
                                <flux:text>Compte {{ $a['entite']->libelle() }} bloqué (ZK)</flux:text>
                            @else
                                <flux:button variant="danger" wire:click="seBloquer({{ $a['entite']->value }})" wire:confirm="Bloquer ton compte {{ $a['entite']->libelle() }} ? Seul iresam ou le trésorier pourra le débloquer." data-test="se-bloquer-{{ $a['entite']->value }}">Bloquer mon compte {{ $a['entite']->libelle() }}</flux:button>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </x-settings.layout>
</section>
