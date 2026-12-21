@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Recharger un compte <x-info tuto="recharger-un-compte" /></flux:heading>
        <flux:text class="texte-lu">
            Tu as encaissé l’argent : crédite le PG. Le rechargement est noté à ton nom, avec sa référence, et se retrouve dans les exports compta.
        </flux:text>
    </div>

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle" :heading="session('message')" data-test="message" />
    @endif
    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" data-test="erreur" />
    @endif

    <flux:card class="flex flex-col gap-4" data-test="recharger">
        @if (count($entites) > 1)
            <flux:select wire:model.live="entite" label="Quel compte ?" class="sm:max-w-80" data-test="entite">
                @foreach ($entites as $e)
                    <flux:select.option :value="$e->value">Compte {{ $e->libelle() }}</flux:select.option>
                @endforeach
            </flux:select>
        @else
            <flux:text>Compte <strong>{{ $entiteChoisie->libelle() }}</strong>@if ($entiteChoisie === \App\Domaines\Argent\Entite::Mp) (liquide seulement)@endif.</flux:text>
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
        @else
            <flux:input wire:model.live.debounce.300ms="recherche" label="Qui ?" placeholder="Buque, fam’s, nom…" icon="magnifying-glass" data-test="recherche" />
            @foreach ($resultats as $r)
                <button type="button" wire:click="choisirCible({{ $r->id }})" wire:key="cible-{{ $r->id }}" class="appui rounded-lg border border-ligne p-2 text-left hover:bg-surface-2">
                    {{ $r->nomAffiche() }}{{ $r->etat !== \App\Domaines\Annuaire\EtatCompte::Actif ? ' ('.$r->etat->libelle().')' : '' }}
                </button>
            @endforeach
        @endif

        <flux:radio.group wire:model.live="moyen" label="Payé comment ?" data-test="moyen">
            @foreach ($moyens as $mo)
                <flux:radio :value="$mo->value" :label="$mo->libelle()" />
            @endforeach
        </flux:radio.group>

        <div class="grid gap-3 sm:grid-cols-3">
            <flux:input wire:model="montant" label="Montant (€)" placeholder="20,00" inputmode="decimal" data-test="montant" />
            @if ($moyenChoisi?->libelleReference())
                <flux:input wire:model="reference" :label="$moyenChoisi->libelleReference()" maxlength="{{ \App\Domaines\Argent\Rechargements::REFERENCE_MAX }}" class="sm:col-span-2" data-test="reference" />
            @endif
        </div>
        <flux:text size="sm">Entre {{ $m($minimum) }} et {{ $m($maximum) }} par rechargement.</flux:text>
        <div>
            <flux:button variant="primary" icon="banknotes" wire:click="recharger" wire:loading.attr="disabled" data-test="valider">Recharger</flux:button>
        </div>
    </flux:card>

    <section class="flex flex-col gap-3" data-test="derniers">
        <flux:heading size="lg">Derniers rechargements du compte {{ $entiteChoisie->libelle() }} <x-info>Un chèque refusé, une erreur de montant : « Annuler » débite le PG du même montant. Rien n’est effacé, l’annulation apparaît dans son historique et dans les exports.</x-info></flux:heading>
        @forelse ($derniers as $d)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-ligne p-3" wire:key="rechargement-{{ $d['mouvement']->id }}" data-cadre>
                <div class="min-w-0">
                    <p class="font-medium">{{ $d['pg']?->nomAffiche() ?? 'PG supprimé' }}, <span class="tabular-nums">{{ $m($d['mouvement']->montant_centimes) }}</span></p>
                    <p class="truncate text-sm text-texte-doux">{{ $d['mouvement']->motif }}, {{ \App\Domaines\Amphis\Horloge::afficher($d['mouvement']->enregistre_le, 'd/m H:i') }}@if ($d['auteur']), par {{ $d['auteur']->nomAffiche() }}@endif</p>
                </div>
                <flux:button size="sm" wire:click="annuler({{ $d['mouvement']->id }})" wire:confirm="Annuler ce rechargement ? Le PG sera débité de {{ $m($d['mouvement']->montant_centimes) }}." data-test="annuler">Annuler</flux:button>
            </div>
        @empty
            <flux:text>Aucun rechargement à annuler.</flux:text>
        @endforelse
    </section>
</div>
