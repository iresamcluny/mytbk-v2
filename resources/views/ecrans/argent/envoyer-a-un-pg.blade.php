@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Envoyer à un PG <x-info tuto="envoyer-a-un-pg" /></flux:heading>
        <flux:text class="texte-lu">
            L’argent passe de ton compte à celui d’un autre PG, sur le même compte (Asso vers Asso, MP vers MP). Jamais en négatif : tu envoies au plus ton solde.
        </flux:text>
    </div>

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle" :heading="session('message')" data-test="message" />
    @endif
    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" data-test="erreur" />
    @endif

    @if ($comptes === [])
        <flux:callout icon="information-circle" heading="Tu n’as pas encore de compte." text="Demande aux harpag’s de l’ouvrir." data-test="sans-compte" />
    @elseif (! $aConfirmer)
        <flux:card class="flex flex-col gap-4" data-test="preparer">
            @if (count($comptes) > 1)
                <flux:select wire:model.live="entite" label="Depuis quel compte ?" class="sm:max-w-80" data-test="entite">
                    @foreach ($comptes as $c)
                        <flux:select.option :value="$c->value">Compte {{ $c->libelle() }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            @if ($entiteChoisie)
                <flux:text>Ton solde {{ $entiteChoisie->libelle() }} : <strong @class(['tabular-nums', 'text-danger' => $solde < 0]) data-test="solde">{{ $m($solde) }}</strong></flux:text>
            @endif

            @if ($destinataire)
                <div class="flex items-center justify-between gap-3 rounded-lg border border-ligne p-2" data-cadre data-test="destinataire">
                    <span class="min-w-0 break-words font-medium">{{ $destinataire->nomAffiche() }}</span>
                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="changerDestinataire" class="zone-tactile">Changer</flux:button>
                </div>
            @else
                <flux:input wire:model.live.debounce.300ms="recherche" label="À qui ?" placeholder="Buque, fam’s, nom…" icon="magnifying-glass" autocomplete="off" data-test="recherche" />
                @if (\App\Domaines\Annuaire\RecherchePg::assezLongue($recherche))
                    @forelse ($resultats as $r)
                        <button type="button" wire:click="choisir({{ $r->id }})" wire:key="dest-{{ $r->id }}" class="appui zone-tactile rounded-lg border border-ligne p-2 text-left hover:bg-surface-2" data-test="resultat">
                            <x-surligne :texte="$r->nomAffiche()" :recherche="$recherche" />
                        </button>
                    @empty
                        <flux:text size="sm" data-test="aucun">Personne de trouvé avec un compte {{ $entiteChoisie?->libelle() }}.</flux:text>
                    @endforelse
                @endif
            @endif

            <div class="grid gap-3 sm:grid-cols-3">
                <flux:input wire:model="montant" label="Montant (€)" placeholder="5,00" inputmode="decimal" autocomplete="off" data-test="montant" />
                <flux:input wire:model="motif" label="Motif (facultatif)" placeholder="La pizza d’hier" maxlength="{{ $motifMax }}" class="sm:col-span-2" data-test="motif" />
            </div>
            <div>
                {{-- La coche « Envoyé » s'affiche ici, au retour sur le premier temps après un envoi réussi. --}}
                <x-sauvegarde cle="envoi" texte="Envoyé">
                    <flux:button variant="primary" icon="arrow-right" wire:click="preparer" wire:loading.attr="disabled" data-test="continuer">Continuer</flux:button>
                </x-sauvegarde>
            </div>
        </flux:card>
    @else
        {{-- Deuxième temps : on relit, et on confirme avec son mot de passe. --}}
        <flux:card class="flex flex-col gap-4" data-test="confirmer">
            <flux:heading size="lg">Vérifie avant d’envoyer</flux:heading>
            <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2 text-sm">
                <dt class="text-texte-doux">À</dt><dd class="break-words font-medium" data-test="recap-destinataire">{{ $destinataire?->nomAffiche() }}</dd>
                <dt class="text-texte-doux">Montant</dt><dd class="text-lg font-semibold tabular-nums" data-test="recap-montant">{{ $centimes !== null ? $m($centimes) : '' }}</dd>
                <dt class="text-texte-doux">Depuis</dt><dd>ton compte {{ $entiteChoisie?->libelle() }} (il te restera <span class="tabular-nums">{{ $centimes !== null ? $m($solde - $centimes) : '' }}</span>)</dd>
                @if (trim($motif) !== '')
                    <dt class="text-texte-doux">Motif</dt><dd class="break-words">{{ trim($motif) }}</dd>
                @endif
            </dl>
            <flux:text size="sm">Tu ne pourras pas l’annuler toi-même : en cas d’erreur, il faudra voir le trésorier.</flux:text>
            <form wire:submit="envoyer" class="flex flex-col gap-4">
                <flux:input type="password" wire:model="motDePasse" label="Ton mot de passe" viewable autocomplete="current-password" class="sm:max-w-80" data-test="mot-de-passe" />
                <div class="flex flex-wrap items-center gap-3">
                    <flux:button type="submit" variant="primary" icon="paper-airplane" wire:loading.attr="disabled" data-test="envoyer">Envoyer</flux:button>
                    <flux:button type="button" variant="ghost" wire:click="modifier" data-test="modifier">Modifier</flux:button>
                </div>
            </form>
        </flux:card>
    @endif

    @if ($derniers->isNotEmpty())
        <section class="flex flex-col gap-2" data-test="derniers">
            <flux:heading size="lg">Mes derniers envois</flux:heading>
            <ul class="divide-y divide-ligne/60 text-sm">
                @foreach ($derniers as $d)
                    @php($cle = $d['envoi']->entite->value.'-'.$d['envoi']->id)
                    <li class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 py-1.5" wire:key="envoi-{{ $cle }}" data-test="envoi">
                        <span class="min-w-0 flex-1 break-words text-texte-doux">
                            {{ $d['recu'] ? 'Reçu de' : 'Envoi à' }} {{ $d['autre']?->nomAffiche() ?? 'un PG' }}@if ($d['envoi']->motif) : {{ $d['envoi']->motif }}@endif
                            <span class="whitespace-nowrap">({{ $d['envoi']->entite->libelle() }}, {{ \App\Domaines\Amphis\Horloge::afficher($d['envoi']->cree_le, 'd/m H:i') }})</span>
                            @if ($d['envoi']->estAnnule())
                                <flux:badge size="sm">Annulé</flux:badge>
                            @endif
                        </span>
                        <span @class(['shrink-0 text-right tabular-nums', 'text-succes' => $d['recu'], 'text-texte-doux' => ! $d['recu'], 'line-through' => $d['envoi']->estAnnule()])>
                            {{ $m($d['recu'] ? $d['envoi']->montant_centimes : -$d['envoi']->montant_centimes) }}
                        </span>
                        @if ($d['envoi']->signale_le)
                            <span class="w-full text-texte-doux" data-test="deja-signale">Signalé au trésorier.</span>
                        @elseif (! $d['envoi']->estAnnule())
                            @if ($signaler === $cle)
                                <form class="flex w-full flex-wrap items-end gap-2" wire:submit="envoyerLeSignalement">
                                    <div class="min-w-[min(12rem,100%)] flex-1"><flux:input size="sm" wire:model="motifSignalement" placeholder="Quel est le problème ?" maxlength="255" data-test="motif-signalement" /></div>
                                    <flux:button size="sm" type="submit" variant="primary" data-test="envoyer-signalement">Envoyer au trésorier</flux:button>
                                    <flux:button size="sm" variant="ghost" wire:click="$set('signaler', null)">Annuler</flux:button>
                                </form>
                            @else
                                <div class="w-full"><button type="button" class="text-sm font-medium text-marque zone-tactile" wire:click="ouvrirLeSignalement('{{ $cle }}')" data-test="signaler">Signaler un problème</button></div>
                            @endif
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
