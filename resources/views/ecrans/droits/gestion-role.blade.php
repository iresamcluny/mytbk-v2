<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">{{ $role->nom }} <x-info tuto="gerer-mon-equipe" /></flux:heading>
        <x-ouvrir-les-outils :role="$role" class="my-2" />
        <flux:text>
            Portée : {{ $role->pians?->nom ?? ($role->entite?->libelle() ?? 'globale') }}.
            Gestion déléguée au chef² : <strong>{{ $role->gestion_deleguee ? 'oui' : 'non (admins iresam uniquement)' }}</strong>.
        </flux:text>
    </div>

    <x-message-action />

    {{-- Membres --}}
    <flux:card class="flex flex-col gap-4">
        <flux:heading size="lg">Membres</flux:heading>
        <flux:table data-cartes>
            <flux:table.columns>
                <flux:table.column>PG</flux:table.column>
                <flux:table.column>Niveau</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($membres as $m)
                    <flux:table.row :key="$m->id">
                        <flux:table.cell>{{ $m->pg->nomEnHtml() }}</flux:table.cell>
                        <flux:table.cell data-label="Niveau">
                            <flux:select size="sm" wire:change="changerNiveau({{ $m->pg_id }}, $event.target.value)" class="max-w-48">
                                @foreach ($niveaux as $n)
                                    <option value="{{ $n->id }}" @selected($n->id === $m->niveau_id)>{{ $n->nom }}</option>
                                @endforeach
                            </flux:select>
                        </flux:table.cell>
                        <flux:table.cell>
                            <flux:button size="sm" variant="ghost" wire:click="retirerMembre({{ $m->pg_id }})" wire:confirm="Retirer {{ $m->pg->nomAffiche() }} du rôle ?">Retirer</flux:button>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>

        <form wire:submit="ajouterMembre" class="flex flex-wrap items-start gap-3">
            <div>
                <flux:input wire:model.live.debounce.300ms="recherche" wire:keydown="$set('pgChoisi', null)" label="Ajouter un PG" placeholder="Buque, nom, mail…" />
                <ul class="mt-1 text-sm">
                    @foreach ($candidats as $c)
                        <li><button type="button" class="underline" wire:click="choisirPg({{ $c->id }})">{{ $c->nomEnHtml() }} — {{ $c->prenom }} {{ $c->nom }}</button></li>
                    @endforeach
                </ul>
                <x-personne-de-trouve :resultats="$candidats" :recherche="$pgChoisi ? '' : $recherche" />
                <flux:error name="pgChoisi" />
            </div>
            <flux:select wire:model="niveauPourNouveau" label="Niveau" class="max-w-48">
                <option value="">Choisir…</option>
                @foreach ($niveaux as $n)
                    <option value="{{ $n->id }}">{{ $n->nom }}</option>
                @endforeach
            </flux:select>
            <flux:button type="submit" class="mt-6">Ajouter</flux:button>
        </form>
        <div class="flex flex-col gap-3 border-t border-ligne pt-4" data-test="ajout-en-lot">
            <flux:heading>Ajouter plusieurs PG, ou une promo entière</flux:heading>
            <div class="flex flex-wrap items-end gap-3">
                <div class="min-w-48 flex-1">
                    <flux:input wire:model.live.debounce.300ms="rechercheLot" label="Chercher des PG" placeholder="Buque, nom, mail…" icon="magnifying-glass" data-test="recherche-lot" />
                    <ul class="mt-1 text-sm">
                        @foreach ($candidatsLot as $c)
                            <li wire:key="lot-{{ $c->id }}"><button type="button" class="underline" wire:click="ajouterALaSelection({{ $c->id }})" data-test="ajouter-a-la-selection">{{ $c->nomEnHtml() }}</button></li>
                        @endforeach
                    </ul>
                    <x-personne-de-trouve :resultats="$candidatsLot" :recherche="$rechercheLot" />
                </div>
                <flux:select wire:model="promoLot" label="Ou une promo" class="max-w-40" data-test="promo-lot">
                    <option value="">Choisir…</option>
                    @foreach ($promos as $p)
                        <option value="{{ $p }}">Promo {{ $p }}</option>
                    @endforeach
                </flux:select>
                <flux:button type="button" wire:click="ajouterLaPromoALaSelection" data-test="ajouter-promo">Mettre la promo dans la sélection</flux:button>
            </div>
            <flux:error name="promoLot" />

            @if ($selectionPg->isNotEmpty())
                <div class="flex flex-wrap gap-2" data-test="selection">
                    @foreach ($selectionPg as $s)
                        <span class="inline-flex items-center gap-1 rounded-panneau border border-ligne bg-surface-2 px-2 py-1 text-sm" wire:key="sel-{{ $s->id }}">
                            {{ $s->nomEnHtml() }}
                            <button type="button" class="text-texte-doux" wire:click="retirerDeLaSelection({{ $s->id }})" aria-label="Retirer {{ $s->nomAffiche() }} de la sélection">×</button>
                        </span>
                    @endforeach
                </div>
                <div class="flex flex-wrap items-end gap-3">
                    <flux:select wire:model="niveauPourLot" label="Niveau pour tous" class="max-w-48" data-test="niveau-lot">
                        <option value="">Choisir…</option>
                        @foreach ($niveaux as $n)
                            <option value="{{ $n->id }}">{{ $n->nom }}</option>
                        @endforeach
                    </flux:select>
                    <flux:button wire:click="ajouterLaSelection" variant="primary" data-test="valider-lot">Ajouter ces {{ $selectionPg->count() }} PG</flux:button>
                    <flux:button wire:click="viderLaSelection" variant="ghost">Tout retirer de la sélection</flux:button>
                </div>
                <flux:error name="niveauPourLot" />
            @endif
        </div>
    </flux:card>

    {{-- Niveaux --}}
    <flux:card class="flex flex-col gap-4">
        <div class="flex items-center justify-between">
            <flux:heading size="lg">Niveaux</flux:heading>
            <flux:button size="sm" wire:click="editerNiveau" icon="plus">Nouveau niveau</flux:button>
        </div>
        <ul class="divide-y divide-ligne">
            @foreach ($niveaux as $n)
                <li class="flex flex-wrap items-start justify-between gap-2 py-3">
                    <div>
                        <span class="font-medium">{{ $n->rang }}. {{ $n->nom }}</span>
                        @if ($n->est_chef)<flux:badge size="sm" color="indigo">chef²</flux:badge>@endif
                        <span class="text-sm text-texte-doux">({{ $n->membres_count }} {{ $n->membres_count > 1 ? 'membres' : 'membre' }})</span>
                        <p class="text-sm text-texte-doux">
                            {{ collect(\App\Domaines\Droits\Permission::depuisCodes($n->permissions))->map->libelle()->join(', ') ?: 'Aucune permission' }}
                        </p>
                        @if ($n->expire_le)
                            <p class="text-sm text-texte-doux" data-test="niveau-expiration">Expire le {{ $n->expire_le->format('d/m/Y') }} au soir.</p>
                        @endif
                        @if ($n->rappel_le)
                            <p class="text-sm text-texte-doux" data-test="niveau-rappel">Rappel le {{ $n->rappel_le->format('d/m/Y') }}{{ $n->rappel_repetition ? ', puis '.mb_strtolower($n->rappel_repetition->libelle()) : '' }}.</p>
                        @endif
                    </div>
                    <div class="flex gap-2">
                        <flux:button size="sm" wire:click="editerNiveau({{ $n->id }})">Modifier</flux:button>
                        <flux:button size="sm" variant="ghost" wire:click="supprimerNiveau({{ $n->id }})" wire:confirm="Supprimer le niveau {{ $n->nom }} ?">Supprimer</flux:button>
                    </div>
                </li>
            @endforeach
        </ul>
    </flux:card>

    {{-- Passation --}}
    <flux:card class="flex flex-col gap-4">
        <flux:heading size="lg">Passer la main</flux:heading>
        <flux:text>Ton successeur devient chef². Toi, tu passes au niveau choisi, ou tu quittes le rôle.</flux:text>
        <form wire:submit="passerLaMain" class="flex flex-wrap items-start gap-3">
            <div>
                <flux:input wire:model.live.debounce.300ms="rechercheSuccesseur" wire:keydown="$set('successeurChoisi', null)" label="Successeur" placeholder="Buque, nom, mail…" />
                <ul class="mt-1 text-sm">
                    @foreach ($candidatsSuccesseur as $c)
                        <li><button type="button" class="underline" wire:click="choisirSuccesseur({{ $c->id }})">{{ $c->nomEnHtml() }} — {{ $c->prenom }} {{ $c->nom }}</button></li>
                    @endforeach
                </ul>
                <x-personne-de-trouve :resultats="$candidatsSuccesseur" :recherche="$successeurChoisi ? '' : $rechercheSuccesseur" />
                <flux:error name="successeurChoisi" />
            </div>
            <flux:select wire:model="niveauPourAncien" label="Ensuite, moi" class="max-w-56">
                <option value="">Je quitte le rôle</option>
                @foreach ($niveaux->where('est_chef', false) as $n)
                    <option value="{{ $n->id }}">Je reste, au niveau {{ $n->nom }}</option>
                @endforeach
            </flux:select>
            <flux:button type="submit" class="mt-6" wire:confirm="Confirmer la passation ?">Passer la main</flux:button>
        </form>
    </flux:card>

    @if ($peutRegler)
        <flux:card class="flex flex-col gap-4">
            <flux:heading size="lg">Réglages du rôle</flux:heading>
            <form wire:submit="enregistrerPortee" class="flex flex-col items-start gap-3" data-test="role-portee">
                <div class="flex w-full flex-wrap items-end gap-3">
                    <div class="min-w-[min(12rem,100%)] flex-1">
                        <flux:select wire:model="piansId" label="Bar ou service">
                            <flux:select.option value="">Aucun</flux:select.option>
                            @foreach ($bars as $b)
                                <flux:select.option value="{{ $b->id }}">{{ $b->nom }} ({{ $b->entite->libelle() }})</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                    <div class="min-w-[min(12rem,100%)] flex-1">
                        <flux:select wire:model="entite" label="Entité">
                            <flux:select.option value="">Aucune</flux:select.option>
                            @foreach (\App\Domaines\Argent\Entite::cases() as $e)
                                <flux:select.option value="{{ $e->value }}">{{ $e->libelle() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                </div>
                <flux:button type="submit" wire:confirm="Changer le bar ou l’entité ? Les droits de tous les membres du rôle s’appliqueront là." data-test="enregistrer-portee">Enregistrer le bar et l’entité</flux:button>
            </form>
            <div>
                <flux:button wire:click="basculerGestionDeleguee">
                    {{ $role->gestion_deleguee ? 'Retirer la gestion déléguée au chef²' : 'Rendre la gestion au chef²' }}
                </flux:button>
            </div>
            <div class="flex flex-col items-start gap-2" data-test="role-annuaire">
                <flux:text>
                    Dans l’annuaire : <strong>{{ $role->dans_annuaire ? 'affiché' : 'caché' }}</strong>.
                    <x-info>Un rôle caché n’apparaît plus dans l’annuaire ni dans les Vcards. Ses membres et leurs droits ne changent pas.</x-info>
                </flux:text>
                <flux:button wire:click="basculerDansAnnuaire" data-test="basculer-annuaire">
                    {{ $role->dans_annuaire ? 'Cacher de l’annuaire' : 'Afficher dans l’annuaire' }}
                </flux:button>
            </div>
            <form wire:submit="enregistrerPermissionsAutorisees" class="flex flex-col gap-3">
                <flux:legend>Permissions autorisées pour ce rôle <x-info tuto="donner-des-droits">🔒 = jamais déléguée par un chef² : réservée aux admins iresam.</x-info></flux:legend>
                <x-permissions-par-section :sections="\App\Domaines\Droits\Permission::parSections($toutesPermissions)" modele="permissionsAutorisees" ferme verrous colonnes />
                <div><x-sauvegarde><flux:button type="submit" x-on:click="demander()">Enregistrer</flux:button></x-sauvegarde></div>
            </form>
        </flux:card>
    @endif

    <flux:card>
        <flux:heading size="lg">Historique du rôle</flux:heading>
        <x-historique :lignes="$historique" />
    </flux:card>

    <flux:modal name="niveau" class="md:w-[32rem]">
        <form wire:submit="enregistrerNiveau" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $niveauEdite ? 'Modifier le niveau' : 'Nouveau niveau' }}</flux:heading>
            <flux:input wire:model="nomNiveau" label="Nom" placeholder="zident, motiv'ss…" required />
            <flux:fieldset>
                <flux:legend>Permissions</flux:legend>
                <x-permissions-par-section :sections="\App\Domaines\Droits\Permission::parSections($permissionsDuRole)" modele="permissionsNiveau" />
                <flux:description>Seulement celles autorisées pour ce rôle, et que tu as toi-même.</flux:description>
            </flux:fieldset>
            @unless ($niveauEditeEstChef)
                <flux:input type="date" wire:model="expireLe" label="Expire le (facultatif)" description="Le soir de cette date, les membres du niveau sortent du rôle." data-test="champ-expiration" />
            @endunless
            <div class="flex flex-wrap items-end gap-3">
                <div class="min-w-[min(12rem,100%)] flex-1">
                    <flux:input type="date" wire:model="rappelLe" label="Rappel au chef² le (facultatif)" data-test="champ-rappel" />
                </div>
                <div class="min-w-[min(12rem,100%)] flex-1">
                    <flux:select wire:model="repetition" label="Répéter" data-test="champ-repetition">
                        <flux:select.option value="">Jamais</flux:select.option>
                        @foreach (\App\Domaines\Droits\RepetitionRappel::cases() as $r)
                            <flux:select.option value="{{ $r->value }}">{{ $r->libelle() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
            </div>
            <div class="flex justify-end"><flux:button type="submit" variant="primary">Enregistrer</flux:button></div>
        </form>
    </flux:modal>
</div>
