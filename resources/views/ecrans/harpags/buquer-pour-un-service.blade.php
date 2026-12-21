@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Buquer pour un service <x-info tuto="buquer-pour-un-service" /></flux:heading>
        <flux:text>
            Compte {{ $role->entite->libelle() }}. Le PG voit « Harpag’s (nom du service) : description » dans son historique ;
            la recette compte pour le service. Tout s’annule en un clic.
        </flux:text>
    </div>

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle" :heading="session('message')" data-test="message" />
    @endif
    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" data-test="erreur" />
    @endif

    @if ($services->isEmpty())
        <flux:callout icon="information-circle" heading="Aucun service autorisé pour ta série." text="Un admin iresam choisit les services pour lesquels tu peux buquer." data-test="aucun-service" />
    @else
        <flux:select wire:model.live="serviceId" label="Pour quel service ?" class="sm:max-w-80" data-test="service">
            @foreach ($services as $s)
                <flux:select.option :value="$s->id">{{ $s->nom }}</flux:select.option>
            @endforeach
        </flux:select>

        {{-- Un PG à la fois --}}
        <flux:card class="flex flex-col gap-4" data-test="un-buquage">
            <flux:heading size="lg">Un PG</flux:heading>
            @if ($cible)
                <div class="flex items-center justify-between gap-3 rounded-lg border border-ligne p-2">
                    <span class="min-w-0 break-words font-medium">{{ $cible->nomAffiche() }}
                        @if ($cible->etat !== \App\Domaines\Annuaire\EtatCompte::Actif)
                            <span class="ml-1 rounded-md bg-danger/15 px-2 py-0.5 text-xs font-semibold text-danger">{{ $cible->etat->libelle() }}</span>
                        @endif
                    </span>
                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="changerCible">Changer</flux:button>
                </div>
            @else
                <flux:input wire:model.live.debounce.300ms="recherche" label="Qui ?" placeholder="Buque, fam’s, nom…" icon="magnifying-glass" />
                @foreach ($resultats as $r)
                    <button type="button" wire:click="choisirCible({{ $r->id }})" wire:key="cible-{{ $r->id }}" class="rounded-lg border border-ligne p-2 text-left hover:bg-surface-2">
                        {{ $r->nomAffiche() }}{{ $r->etat !== \App\Domaines\Annuaire\EtatCompte::Actif ? ' ('.$r->etat->libelle().')' : '' }}
                    </button>
                @endforeach
            @endif

            <div class="grid gap-3 sm:grid-cols-3">
                <flux:input wire:model="montant" label="Montant (€)" placeholder="25,00" inputmode="decimal" />
                <flux:input wire:model="description" label="Description" placeholder="Pull taille M" class="sm:col-span-2" />
            </div>
            @if ($cible && $cible->etat !== \App\Domaines\Annuaire\EtatCompte::Actif)
                <flux:input wire:model="motif" label="Motif (obligatoire : compte {{ mb_strtolower($cible->etat->libelle()) }})" placeholder="Récupération d’un negat’ss" />
            @endif
            <flux:text size="sm">Maximum {{ $m($maximum) }} par buquage.</flux:text>
            <div>
                <flux:button variant="primary" wire:click="buquer" wire:loading.attr="disabled" data-test="buquer">Buquer</flux:button>
            </div>
        </flux:card>

        {{-- Un fichier --}}
        <flux:card class="flex flex-col gap-4" data-test="import">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <flux:heading size="lg">Une liste (fichier CSV)</flux:heading>
                <flux:button size="sm" icon="arrow-down-tray" :href="route('harpags.modele')">Télécharger le modèle</flux:button>
            </div>
            <flux:text size="sm">Colonnes : identifiant (« buque fam’s » ou numéro du compte), montant, description, motif (seulement pour un compte bloqué ou désactivé). Tout ou rien : s’il reste une erreur, rien n’est buqué.</flux:text>

            @if ($apercu)
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <flux:text><strong>{{ $nomImport }}</strong> : {{ $apercu['totaux']['lignes'] }} ligne(s), {{ $m($apercu['totaux']['centimes']) }} à débiter.</flux:text>
                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="abandonnerImport" data-test="abandonner">Abandonner</flux:button>
                </div>
                @if ($apercu['erreur_globale'])
                    <flux:callout variant="danger" icon="x-circle" :heading="$apercu['erreur_globale']" data-test="erreur-globale" />
                @endif
                <flux:text size="sm" data-test="totaux">
                    {{ $apercu['totaux']['ok'] }} OK, {{ $apercu['totaux']['avertissements'] }} avertissement(s), {{ $apercu['totaux']['erreurs'] }} erreur(s)
                </flux:text>
                <div class="flex flex-col gap-1 text-sm">
                    @foreach ($apercu['lignes'] as $l)
                        <div wire:key="ligne-{{ $l->numero }}" @class(['rounded-lg border p-2', 'border-ligne' => $l->statut() === 'ok', 'border-alerte' => $l->statut() === 'avertissement', 'border-danger' => $l->statut() === 'erreur']) data-statut="{{ $l->statut() }}">
                            <div class="flex justify-between gap-3">
                                <span>Ligne {{ $l->numero }} : {{ $l->pg?->nomAffiche() ?? $l->valeur('identifiant') }}</span>
                                <span class="tabular-nums">{{ $l->centimes !== null ? $m($l->centimes) : $l->valeur('montant') }}</span>
                            </div>
                            <div class="text-texte-doux">{{ $l->valeur('description') }}</div>
                            @foreach ($l->erreurs as $e)<div class="text-danger">{{ $e }}</div>@endforeach
                            @foreach ($l->avertissements as $a)<div class="text-alerte">{{ $a }}</div>@endforeach
                        </div>
                    @endforeach
                </div>
                <div>
                    <flux:button variant="primary" wire:click="importer" wire:loading.attr="disabled" :disabled="$apercu['erreur_globale'] || $apercu['totaux']['erreurs'] > 0" wire:confirm="Buquer {{ $apercu['totaux']['lignes'] }} PG pour {{ $m($apercu['totaux']['centimes']) }} au nom de {{ $service->nom }} ?" data-test="valider-import">Valider et buquer</flux:button>
                </div>
            @else
                <input type="file" wire:model="fichier" accept=".csv,.txt" class="text-sm" data-test="fichier" />
                @error('fichier')<flux:text class="text-danger">{{ $message }}</flux:text>@enderror
            @endif
        </flux:card>
    @endif

    {{-- Annuler --}}
    <flux:card class="flex flex-col gap-3" data-test="derniers">
        <flux:heading size="lg">Derniers buquages de ta série</flux:heading>
        @forelse ($derniersBuquages as $b)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-ligne p-3" wire:key="buquage-{{ $b->id }}">
                <div class="min-w-0">
                    <p class="font-medium">{{ $b->pg?->nomAffiche() }}, {{ $m(-$b->montant_centimes) }}</p>
                    <p class="truncate text-sm text-texte-doux">{{ $b->motif }}, {{ \App\Domaines\Amphis\Horloge::afficher($b->enregistre_le, 'd/m H:i') }}</p>
                </div>
                <flux:button size="sm" wire:click="annulerBuquage({{ $b->id }})" wire:confirm="Annuler ce buquage ? Le PG sera recrédité." data-test="annuler-buquage">Annuler</flux:button>
            </div>
        @empty
            <flux:text>Aucun buquage seul à annuler.</flux:text>
        @endforelse

        @if ($derniersLots->isNotEmpty())
            <flux:heading class="mt-2">Lots importés</flux:heading>
            @foreach ($derniersLots as $lot)
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-ligne p-3" wire:key="lot-{{ $lot->id }}">
                    <div class="min-w-0">
                        <p class="font-medium">Lot n° {{ $lot->id }}, {{ $lot->service->nom }}, {{ $lot->nombre_lignes }} PG, {{ $m($lot->total_centimes) }}</p>
                        <p class="truncate text-sm text-texte-doux">{{ $lot->nom_fichier }}, {{ $lot->auteur?->nomAffiche() }}, {{ \App\Domaines\Amphis\Horloge::afficher($lot->created_at, 'd/m H:i') }}{{ $lot->annule_le ? ', annulé' : '' }}</p>
                    </div>
                    @unless ($lot->annule_le)
                        <flux:button size="sm" wire:click="annulerLot({{ $lot->id }})" wire:confirm="Annuler tout le lot n° {{ $lot->id }} ? Les {{ $lot->nombre_lignes }} PG seront recrédités." data-test="annuler-lot">Annuler le lot</flux:button>
                    @endunless
                </div>
            @endforeach
        @endif
    </flux:card>

    @can('admin-iresam')
        <flux:card class="flex flex-col gap-3" data-test="services-autorises">
            <flux:heading size="lg">Services autorisés pour {{ $role->nom }}</flux:heading>
            <flux:text size="sm">Réglage réservé aux admins iresam : seuls les services du compte {{ $role->entite->libelle() }} sont proposés.</flux:text>
            @foreach ($servicesPossibles as $p)
                <label class="flex items-center justify-between gap-3 rounded-lg border border-ligne p-2" wire:key="possible-{{ $p->id }}">
                    <span class="min-w-0 break-words">{{ $p->nom }}</span>
                    @if ($services->contains('id', $p->id))
                        <flux:button size="sm" wire:click="retirerService({{ $p->id }})" data-test="retirer-{{ $p->id }}">Retirer</flux:button>
                    @else
                        <flux:button size="sm" variant="primary" wire:click="autoriserService({{ $p->id }})" data-test="autoriser-{{ $p->id }}">Autoriser</flux:button>
                    @endif
                </label>
            @endforeach
        </flux:card>
    @endcan
</div>
