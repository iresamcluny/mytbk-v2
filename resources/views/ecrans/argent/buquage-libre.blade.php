@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Buquage libre <x-info tuto="faire-un-buquage-libre" /></flux:heading>
        <flux:text class="texte-lu">
            Un montant et une description libres, pour ce qui ne passe ni par la caisse ni par un service. Le buquage est noté à ton nom avec son motif, le PG le voit dans son historique, et il se retrouve dans les exports compta.
        </flux:text>
    </div>

    <x-message-action :$erreur />

    <flux:card class="flex flex-col gap-4" data-test="buquer">
        @if (count($entites) > 1)
            <flux:select wire:model.live="entite" label="Quel compte ?" class="sm:max-w-80" data-test="entite">
                @foreach ($entites as $e)
                    <flux:select.option :value="$e->value">Compte {{ $e->libelle() }}</flux:select.option>
                @endforeach
            </flux:select>
        @else
            <flux:text>Compte <strong>{{ $entiteChoisie->libelle() }}</strong>.</flux:text>
        @endif

        @if ($cible)
            <div class="flex items-center justify-between gap-3 rounded-lg border border-ligne p-2" data-test="cible">
                <span class="min-w-0 break-words">
                    <span class="font-medium">{{ $cible->nomAffiche() }}</span>
                    @if ($soldeCible !== null)
                        <span @class(['ml-1 tabular-nums', 'text-danger' => $soldeCible < 0, 'text-texte-doux' => $soldeCible >= 0])>solde {{ $m($soldeCible) }}</span>
                    @else
                        <span class="ml-1 text-danger">pas de compte {{ $entiteChoisie->libelle() }}</span>
                    @endif
                </span>
                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="changerCible">Changer</flux:button>
            </div>
            @if ($cible->etat === \App\Domaines\Annuaire\EtatCompte::Archive)
                <flux:text size="sm" data-test="archive">Compte archivé : seulement pour le ramener vers zéro. Il reste archivé.</flux:text>
            @endif
        @else
            <flux:input wire:model.live.debounce.300ms="recherche" label="Qui ?" placeholder="Buque, fam’s, nom…" icon="magnifying-glass" data-test="recherche" />
            @foreach ($resultats as $r)
                <button type="button" wire:click="choisirCible({{ $r->id }})" wire:key="cible-{{ $r->id }}" class="appui rounded-lg border border-ligne p-2 text-left hover:bg-surface-2">
                    {{ $r->nomAffiche() }}{{ $r->estActifSansZk($entiteChoisie) ? '' : ' ('.$r->libelleEtat($entiteChoisie).')' }}
                </button>
            @endforeach
            <x-personne-de-trouve :$resultats :$recherche />
        @endif

        <flux:radio.group wire:model="sens" label="Que faire ?" variant="segmented" data-test="sens">
            <flux:radio value="debit" label="Débiter (−)" />
            <flux:radio value="credit" label="Créditer (+)" />
        </flux:radio.group>

        <div class="grid gap-3 sm:grid-cols-3">
            <flux:input wire:model="montant" label="Montant (€)" placeholder="12,50" inputmode="decimal" data-test="montant" />
            <flux:input wire:model="description" label="Description (vue par le PG)" placeholder="Pull taille M" maxlength="{{ \App\Domaines\Argent\BuquagesLibres::DESCRIPTION_MAX }}" class="sm:col-span-2" data-test="description" />
        </div>
        <flux:input wire:model="motif" label="Motif" placeholder="Commande groupée du gala" maxlength="{{ \App\Domaines\Argent\BuquagesLibres::MOTIF_MAX }}" data-test="motif" />
        <flux:text size="sm">{{ $m($maximum) }} au plus. Jamais sur ton propre compte.</flux:text>
        <div>
            <flux:button variant="primary" icon="pencil-square" wire:click="buquer" wire:loading.attr="disabled" data-test="valider">Valider</flux:button>
        </div>
    </flux:card>

    <section class="flex flex-col gap-3" data-test="derniers">
        <flux:heading size="lg">Derniers buquages libres du compte {{ $entiteChoisie->libelle() }} <x-info>Une erreur de montant ou de personne : « Annuler » remet le compte comme avant, avec un motif. Rien n’est effacé, l’annulation apparaît dans l’historique du PG et dans les exports.</x-info></flux:heading>
        @forelse ($derniers as $d)
            <div class="flex flex-col gap-3 rounded-lg border border-ligne p-3" wire:key="libre-{{ $d['mouvement']->id }}" data-cadre>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-medium">{{ $d['pg']?->nomAffiche() ?? 'PG supprimé' }}, <span @class(['tabular-nums', 'text-danger' => $d['mouvement']->montant_centimes < 0])>{{ $m($d['mouvement']->montant_centimes) }}</span></p>
                        <p class="break-words text-sm text-texte-doux">{{ $d['mouvement']->motif }}, {{ \App\Domaines\Amphis\Horloge::afficher($d['mouvement']->enregistre_le, 'd/m H:i') }}@if ($d['auteur']), par {{ $d['auteur']->nomAffiche() }}@endif</p>
                    </div>
                    @if ($aAnnuler !== $d['mouvement']->id)
                        <flux:button size="sm" wire:click="demanderAnnulation({{ $d['mouvement']->id }})" data-test="annuler">Annuler</flux:button>
                    @endif
                </div>
                @if ($aAnnuler === $d['mouvement']->id)
                    <div class="flex flex-wrap items-end gap-2" data-test="annulation">
                        <flux:input wire:model="motifAnnulation" label="Pourquoi annuler ?" maxlength="{{ \App\Domaines\Argent\BuquagesLibres::MOTIF_MAX }}" class="min-w-0 flex-1" data-test="motif-annulation" />
                        <flux:button size="sm" variant="danger" wire:click="annuler" wire:loading.attr="disabled" data-test="confirmer-annulation">Annuler le buquage</flux:button>
                        <flux:button size="sm" variant="ghost" wire:click="renoncerAnnulation">Garder</flux:button>
                    </div>
                @endif
            </div>
        @empty
            <flux:text>Aucun buquage libre à annuler.</flux:text>
        @endforelse
    </section>
</div>
