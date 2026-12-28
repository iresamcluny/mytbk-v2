<div class="flex flex-col gap-6">
    <div>
        <flux:button :href="route('admin.pg')" wire:navigate variant="ghost" icon="arrow-left" size="sm">Comptes PG</flux:button>
        <div class="mt-2 flex flex-wrap items-center gap-3">
            <flux:heading size="xl">{{ $pg->nomAffiche() }}</flux:heading>
            <x-etat-compte :pg="$pg" />
            @unless ($pg->avec_alcool)<flux:badge size="sm" color="amber">Sans alcool</flux:badge>@endunless
            @if ($pg->expire_le)<flux:badge size="sm">Temporaire, expire le {{ $pg->expire_le->format('d/m/Y') }}</flux:badge>@endif
        </div>
        @if ($pg->anonymise_le)
            <flux:badge size="sm" color="zinc" class="mt-1">Anonymisé le {{ $pg->anonymise_le->format('d/m/Y') }}</flux:badge>
        @else
            <flux:text>{{ trim($pg->prenom.' '.$pg->nom) ?: 'Sans prénom ni nom' }}, {{ $pg->email ?: 'sans adresse mail' }}</flux:text>
        @endif
    </div>

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle" :heading="session('message')" data-test="message" />
    @endif

    <div class="grid gap-4 md:grid-cols-2">
        @foreach ($soldes as $s)
            <flux:card>
                <flux:subheading>Compte {{ $s['entite']->libelle() }}</flux:subheading>
                @if ($s['solde'] === null)
                    <flux:text class="my-2">Pas de compte.</flux:text>
                    <flux:button size="sm" wire:click="ouvrirCompte({{ $s['entite']->value }})">Ouvrir le compte {{ $s['entite']->libelle() }}</flux:button>
                @else
                    <p class="mt-1 text-2xl font-semibold tabular-nums">{{ \App\Domaines\Argent\Montant::formater($s['solde']) }}</p>
                    @if ($s['absence'])
                        <flux:badge color="amber" icon="pause-circle" class="mt-2">Mode absence : débits bloqués par le PG</flux:badge>
                    @endif
                @endif
            </flux:card>
        @endforeach
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        <flux:card>
            <form wire:submit="changerEtat" class="flex flex-col gap-3">
                <flux:heading>État du compte</flux:heading>
                <flux:select wire:model="nouvelEtat" label="Nouvel état">
                    @foreach ($etats as $e)
                        <option value="{{ $e->value }}">{{ $e->libelle() }}</option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="motifEtat" label="Motif" required />
                <div><flux:button type="submit" variant="primary">Changer l’état</flux:button></div>
            </form>
        </flux:card>

        <flux:card class="flex flex-col gap-3" data-test="zk">
            <flux:heading>Blocage (ZK) <x-info>Asso et MP se bloquent séparément : un compte ZK ne peut plus payer dans les bars et services de ce côté, l’autre compte n’est pas touché.</x-info></flux:heading>
            <flux:input wire:model="motifZk" label="Motif" required />
            @foreach ($soldes as $s)
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <flux:text>Compte {{ $s['entite']->libelle() }} : <strong>{{ $pg->estZk($s['entite']) ? 'ZK' : 'pas bloqué' }}</strong>{{ $pg->motifZk($s['entite']) ? ' ('.$pg->motifZk($s['entite']).')' : '' }}</flux:text>
                    <flux:button size="sm" wire:click="basculerZk({{ $s['entite']->value }})" data-test="zk-{{ $s['entite']->value }}">{{ $pg->estZk($s['entite']) ? 'Dzk' : 'Zk' }} {{ $s['entite']->libelle() }}</flux:button>
                </div>
            @endforeach
        </flux:card>

        @unless ($pg->anonymise_le)
            <flux:card class="flex flex-col gap-3" data-test="acces">
                <flux:heading>Mail et accès <x-info>Pour un PG sans adresse, ou qui a perdu sa boîte mail et son mot de passe. L’ancienne adresse est prévenue. Le mail d’accès contient un lien pour choisir un mot de passe : toi, tu ne le vois pas.</x-info></flux:heading>
                @if ($refusAcces)
                    <flux:text>{{ $refusAcces }}</flux:text>
                @else
                    <form wire:submit="changerEmail" class="flex flex-wrap items-end gap-2">
                        <div class="min-w-[min(14rem,100%)] flex-1">
                            <flux:input wire:model="nouvelEmail" type="email" label="{{ $pg->email ? 'Nouvelle adresse mail' : 'Adresse mail' }}" autocomplete="off" data-test="nouvel-email" />
                        </div>
                        <flux:button type="submit" data-test="changer-email">{{ $pg->email ? 'Changer l’adresse' : 'Enregistrer l’adresse' }}</flux:button>
                    </form>
                    @if ($pg->email)
                        <div>
                            <flux:button wire:click="renvoyerLAcces" wire:confirm="Envoyer à {{ $pg->email }} un lien pour choisir son mot de passe ?" icon="envelope" data-test="renvoyer-acces">Renvoyer le mail d’accès</flux:button>
                        </div>
                    @else
                        <flux:text>Sans adresse, ce PG ne peut pas recevoir de lien pour choisir son mot de passe.</flux:text>
                    @endif
                    @error('acces')<flux:text class="text-danger">{{ $message }}</flux:text>@enderror
                @endif
            </flux:card>
        @endunless

        <flux:card>
            <form wire:submit="basculerAlcool" class="flex flex-col gap-3">
                <flux:heading>Droit à l’alcool</flux:heading>
                <flux:text>Actuellement : <strong>{{ $pg->avec_alcool ? 'avec alcool' : 'sans alcool' }}</strong>.
                    @unless ($pg->avec_alcool)
                        {{ $pg->sans_alcool_jusqu_au ? 'Jusqu’au '.\App\Domaines\Amphis\Horloge::afficher($pg->sans_alcool_jusqu_au, 'd/m/Y H:i').'.' : 'Sans date de fin.' }}
                        {{ $pg->sans_alcool_impose_par_id ? 'Imposé par un rôle : le PG ne peut pas le lever.' : '' }}
                        {{ $pg->personneDeConfiance ? 'Personne de confiance : '.$pg->personneDeConfiance->nomAffiche().'.' : '' }}
                    @endunless
                </flux:text>
                <flux:input wire:model="motifAlcool" label="Motif" required />
                @error('motifAlcool')<flux:text class="text-danger">{{ $message }}</flux:text>@enderror
                <div><flux:button type="submit">{{ $pg->avec_alcool ? 'Passer en sans alcool' : 'Passer en avec alcool' }}</flux:button></div>
            </form>
        </flux:card>

        <flux:card>
            <flux:heading>Groupes</flux:heading>
            <ul class="my-3 flex flex-wrap gap-2">
                @forelse ($sesGroupes as $g)
                    <li><flux:badge>{{ $g->nom }} <flux:badge.close wire:click="retirerDuGroupe({{ $g->id }})" aria-label="Retirer du groupe {{ $g->nom }}" /></flux:badge></li>
                @empty
                    <li><flux:text>Aucun groupe.</flux:text></li>
                @endforelse
            </ul>
            @if ($groupes->isNotEmpty())
                <form wire:submit="ajouterAuGroupe" class="flex items-end gap-2">
                    <flux:select wire:model="groupeAAjouter" label="Ajouter à un groupe">
                        <option value="">Choisir…</option>
                        @foreach ($groupes as $g)
                            <option value="{{ $g->id }}">{{ $g->nom }}</option>
                        @endforeach
                    </flux:select>
                    <flux:button type="submit">Ajouter</flux:button>
                </form>
            @endif
        </flux:card>

        <flux:card>
            <flux:heading>Rôles</flux:heading>
            <ul class="mt-3 list-disc pl-6 text-sm">
                @forelse ($roles as $a)
                    <li><a class="underline" href="{{ route('roles.gestion', $a->role) }}" wire:navigate>{{ $a->role->nom }}</a> ({{ $a->niveau->nom }})</li>
                @empty
                    <li>Aucun rôle.</li>
                @endforelse
            </ul>
        </flux:card>
    </div>

    @unless ($pg->anonymise_le)
        <flux:card data-test="anonymisation">
            <flux:heading>Anonymiser ce compte</flux:heading>
            <flux:text class="mt-1">Efface prénom, nom, buque, fam’s, mail et mot de passe. Les mouvements restent dans la comptabilité, sans nom. <strong>Irréversible.</strong> Possible seulement si les deux soldes sont à zéro et si le PG n’est plus dans aucun rôle.</flux:text>
            @if ($empechementEffacement)
                <flux:text class="mt-2 text-alerte">{{ $empechementEffacement }}</flux:text>
            @else
                <form wire:submit="anonymiser" class="mt-3 flex flex-wrap items-end gap-2">
                    <flux:input wire:model="confirmationEffacement" label="Tape {{ $pg->id }} pour confirmer" inputmode="numeric" class="w-40" />
                    <flux:button type="submit" variant="danger">Anonymiser</flux:button>
                </form>
            @endif
            @if ($erreurEffacement)
                <flux:text class="mt-2 text-danger">{{ $erreurEffacement }}</flux:text>
            @endif
        </flux:card>
    @endunless

    <flux:card>
        <flux:heading>Historique</flux:heading>
        <x-historique :lignes="$historique" />
    </flux:card>
</div>
