<div class="flex flex-col gap-6">
    <div>
        <flux:button :href="route('admin.pg')" wire:navigate variant="ghost" icon="arrow-left" size="sm">Comptes PG</flux:button>
        <div class="mt-2 flex flex-wrap items-center gap-3">
            <flux:heading size="xl">{{ $pg->nomAffiche() }}</flux:heading>
            <x-etat-compte :etat="$pg->etat" />
            @unless ($pg->avec_alcool)<flux:badge size="sm" color="amber">Sans alcool</flux:badge>@endunless
            @if ($pg->expire_le)<flux:badge size="sm">Temporaire, expire le {{ $pg->expire_le->format('d/m/Y') }}</flux:badge>@endif
        </div>
        <flux:text>{{ $pg->prenom }} {{ $pg->nom }} · {{ $pg->email }}</flux:text>
    </div>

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

        <flux:card>
            <form wire:submit="basculerAlcool" class="flex flex-col gap-3">
                <flux:heading>Droit à l’alcool</flux:heading>
                <flux:text>Actuellement : <strong>{{ $pg->avec_alcool ? 'avec alcool' : 'sans alcool' }}</strong>.</flux:text>
                <flux:input wire:model="motifAlcool" label="Motif" required />
                <div><flux:button type="submit">{{ $pg->avec_alcool ? 'Passer en sans alcool' : 'Passer en avec alcool' }}</flux:button></div>
            </form>
        </flux:card>

        <flux:card>
            <flux:heading>Groupes</flux:heading>
            <ul class="my-3 flex flex-wrap gap-2">
                @forelse ($sesGroupes as $g)
                    <li><flux:badge>{{ $g->nom }} <flux:badge.close wire:click="retirerDuGroupe({{ $g->id }})" /></flux:badge></li>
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

    <flux:card>
        <flux:heading>Historique</flux:heading>
        <x-historique :lignes="$historique" />
    </flux:card>
</div>
