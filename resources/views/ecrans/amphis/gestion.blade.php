@php($h = fn ($instant) => \App\Domaines\Amphis\Horloge::heure($instant))
@php($jour = fn ($instant) => \Illuminate\Support\Str::ucfirst(\App\Domaines\Amphis\Horloge::jour($instant)))
<div class="mx-auto flex w-full max-w-3xl flex-col gap-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading size="xl">Gérer les amphis <x-info tuto="ouvrir-des-creneaux-d-amphi" /></flux:heading>
        <a href="{{ route('amphis') }}" wire:navigate class="lien-action">Voir le calendrier</a>
    </div>

    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" role="status" data-test="erreur" />
    @endif

    <section class="bloc" data-test="plages-a-venir">
        <flux:heading>Plages à venir</flux:heading>
        @forelse ($plagesAVenir as $p)
            @include('ecrans.amphis._ligne-plage', ['p' => $p])
        @empty
            <div class="mt-2 text-texte-doux">Aucune plage ouverte. Ouvres-en une ci-dessous : en dehors des plages, rien n’est réservable.</div>
        @endforelse
    </section>

    <section class="bloc" data-test="ouvrir-plage">
        <flux:heading>Ouvrir une plage <x-info>Une plage est un moment où l’amphi est réservable. Les PG y prennent des créneaux de {{ \App\Domaines\Reglages\Reglages::valeur('amphis.duree_min_minutes') }} à {{ \App\Domaines\Reglages\Reglages::valeur('amphis.duree_max_minutes') }} minutes. Tu peux l’annuler ensuite, avec une raison.</x-info></flux:heading>
        @if ($geres->where('actif', true)->isEmpty())
            <div class="mt-2 text-texte-doux">Tu n’as pas encore d’amphi. Crée-en un plus bas.</div>
        @else
            <form wire:submit="ouvrirPlage" class="mt-3 flex flex-col gap-4">
                <flux:select wire:model="amphiPlage" label="Amphi" data-test="champ-amphi">
                    @foreach ($geres->where('actif', true) as $a)
                        <flux:select.option :value="$a->id">{{ $a->nom }}</flux:select.option>
                    @endforeach
                </flux:select>
                <div class="flex flex-wrap gap-3">
                    <div class="min-w-40 flex-1"><flux:input type="date" wire:model="jour" label="Jour" required data-test="champ-jour" /></div>
                    <div class="min-w-28 flex-1"><flux:input type="time" wire:model="heureDebut" label="De" step="300" required data-test="champ-heure-debut" /></div>
                    <div class="min-w-28 flex-1"><flux:input type="time" wire:model="heureFin" label="À" step="300" required data-test="champ-heure-fin" /></div>
                </div>
                <flux:input wire:model="titrePlage" label="Titre (facultatif)" maxlength="120" placeholder="Soutenances de projet" data-test="champ-titre-plage" />
                <div class="flex flex-col gap-3">
                    <flux:heading>Qui peut réserver ?</flux:heading>
                    <x-choix-des-cibles :possibles="$possibles" :public="$public" />
                    <flux:switch wire:model="prevenir" label="Prévenir ces PG par une notification" data-test="prevenir" />
                </div>
                <div><flux:button type="submit" variant="primary" wire:loading.attr="disabled" data-test="ouvrir">Ouvrir la plage</flux:button></div>
            </form>
        @endif
    </section>

    <section class="bloc" data-test="amphis">
        <flux:heading>Les amphis</flux:heading>
        <div class="mt-2 divide-y divide-ligne">
            @forelse ($geres as $a)
                <div class="flex flex-col gap-2 py-3" wire:key="amphi-{{ $a->id }}" data-test="amphi">
                    @if ($enEdition === $a->id)
                        <form wire:submit="renommer" class="flex flex-col gap-3">
                            <flux:input wire:model="nomEdite" label="Nom" maxlength="80" required />
                            <flux:input wire:model="lieuEdite" label="Lieu" maxlength="120" />
                            <div class="flex flex-wrap gap-2">
                                <flux:button type="submit" variant="primary">Enregistrer</flux:button>
                                <flux:button type="button" variant="ghost" wire:click="fermer">Annuler</flux:button>
                            </div>
                        </form>
                    @else
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <span class="font-medium">{{ $a->nom }}</span>
                            @if ($a->lieu)<span class="text-texte-doux">{{ $a->lieu }}</span>@endif
                            @unless ($a->actif)<flux:badge size="sm" color="zinc">Archivé</flux:badge>@endunless
                            <span class="text-texte-doux">Rôle : {{ $rolesDesAmphis[$a->role_id] ?? 'aucun (admins iresam)' }}</span>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <flux:button size="sm" wire:click="editer({{ $a->id }})">Renommer</flux:button>
                            @if ($a->actif)
                                <flux:button size="sm" variant="ghost" wire:click="archiver({{ $a->id }}, true)" wire:confirm="Archiver cet amphi ? Plus personne ne pourra le réserver ; tu pourras le remettre en service.">Archiver</flux:button>
                            @else
                                <flux:button size="sm" wire:click="archiver({{ $a->id }}, false)">Remettre en service</flux:button>
                            @endif
                        </div>
                    @endif
                </div>
            @empty
                <div class="py-2 text-texte-doux">Aucun amphi.</div>
            @endforelse
        </div>

        <form wire:submit="creerAmphi" class="mt-4 flex flex-col gap-3 border-t border-ligne pt-4" data-test="nouvel-amphi">
            <flux:heading>Nouvel amphi</flux:heading>
            <div class="flex flex-wrap gap-3">
                <div class="min-w-48 flex-1"><flux:input wire:model="nom" label="Nom" maxlength="80" required data-test="champ-nom" /></div>
                <div class="min-w-48 flex-1"><flux:input wire:model="lieu" label="Lieu (facultatif)" maxlength="120" /></div>
            </div>
            @if ($estAdmin)
                <flux:select wire:model="roleId" label="Rôle gestionnaire" data-test="champ-role">
                    <flux:select.option value="">Aucun (admins iresam seulement)</flux:select.option>
                    @foreach ($tousLesRoles as $r)
                        <flux:select.option :value="$r->id">{{ $r->nom }}</flux:select.option>
                    @endforeach
                </flux:select>
            @elseif ($rolesGerables->count() > 1)
                <flux:select wire:model="roleId" label="Rôle gestionnaire" data-test="champ-role">
                    @foreach ($rolesGerables as $r)
                        <flux:select.option :value="$r->id">{{ $r->nom }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            <div><flux:button type="submit" wire:loading.attr="disabled" data-test="creer-amphi">Créer l’amphi</flux:button></div>
        </form>
    </section>

    @if ($plagesPassees->isNotEmpty())
        <section class="bloc" data-test="plages-passees">
            <flux:heading>Plages de la semaine passée</flux:heading>
            @foreach ($plagesPassees as $p)
                @include('ecrans.amphis._ligne-plage', ['p' => $p])
            @endforeach
        </section>
    @endif
</div>
