@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Carte bleue de l’asso <x-info tuto="declarer-une-depense-cb">Qui a la carte, et chaque dépense avec son ticket. Compte Asso seulement.</x-info></flux:heading>
    </div>

    @include('ecrans.carte-bleue._onglets')

    <x-message-action />
    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" data-test="erreur" />
    @endif

    {{-- Retours à valider (trésorier) --}}
    @if ($gere && $retoursAValider->isNotEmpty())
        <flux:card class="flex flex-col gap-3" data-test="retours-a-valider">
            <flux:heading size="lg">Retours à valider</flux:heading>
            @foreach ($retoursAValider as $r)
                @php($saisie = app(\App\Domaines\CarteBleue\CarteBleue::class)->depensesDuPret($r))
                <div class="flex flex-wrap items-center gap-3 border-t border-ligne pt-3" wire:key="retour-{{ $r->id }}" data-test="retour">
                    <div class="min-w-48 flex-1">
                        <div class="font-medium">{{ $r->carte?->libelle() }}, {{ $r->detenteur->nomAffiche() }}</div>
                        <div class="text-sm text-texte-doux">
                            Rendue le {{ \App\Domaines\Amphis\Horloge::afficher($r->rendue_le, 'd/m/Y H:i') }},
                            {{ $saisie->count() }} {{ $saisie->count() > 1 ? 'dépenses' : 'dépense' }}, {{ $m((int) $saisie->sum('montant_centimes')) }}
                            @if ($saisie->isEmpty())<span class="text-alerte">(rien de déclaré)</span>@endif
                        </div>
                    </div>
                    <flux:button size="sm" variant="primary" wire:click="validerLeRetour({{ $r->id }})" data-test="valider-retour">Valider la saisie</flux:button>
                    <flux:button size="sm" variant="ghost" wire:click="annulerLeRetour({{ $r->id }})" data-test="annuler-retour-attente">Elle n’est pas rendue</flux:button>
                </div>
            @endforeach
        </flux:card>
    @endif

    {{-- Le titulaire qui a rendu la carte attend la validation --}}
    @if ($mesRetours->isNotEmpty() && ! $gere)
        <flux:callout icon="clock" heading="Carte rendue : le trésorier doit valider ta saisie" data-test="retour-en-attente">
            <flux:callout.text>Tu peux encore déclarer un achat oublié ou remplacer un ticket tant que ce n’est pas validé.</flux:callout.text>
            <x-slot name="actions">
                @foreach ($mesRetours as $r)
                    <flux:button size="sm" variant="ghost" wire:click="annulerLeRetour({{ $r->id }})" data-test="reprendre-carte">J’ai encore la carte</flux:button>
                @endforeach
            </x-slot>
        </flux:callout>
    @endif

    {{-- Les cartes et qui les a --}}
    <flux:card class="flex flex-col gap-3" data-test="cartes">
        @foreach ($cartes as $c)
            @php($pret = $pretsEnCours[$c->id] ?? null)
            <div class="flex flex-wrap items-center gap-3 {{ $c->actif ? '' : 'opacity-60' }}" wire:key="carte-{{ $c->id }}" data-test="carte">
                <div class="min-w-48 flex-1">
                    <div class="font-medium">{{ $c->libelle() }}{{ $c->actif ? '' : ', désactivée' }}</div>
                    <div class="text-sm text-texte-doux" data-test="detenteur">
                        @if ($pret)
                            Chez {{ $pret->detenteur->nomAffiche() }} depuis le {{ \App\Domaines\Amphis\Horloge::afficher($pret->prete_le, 'd/m/Y H:i') }}{{ $pret->note ? ', '.$pret->note : '' }}
                        @else
                            Rendue (au local)
                        @endif
                    </div>
                </div>
                @if ($pret && ($gere || $pret->pg_id === auth()->id()))
                    <flux:button size="sm" wire:click="rendre({{ $pret->id }})" data-test="rendre">Elle est rendue</flux:button>
                @endif
                @if ($gere)
                    @if (! $pret)
                        <flux:button size="sm" variant="ghost" wire:click="basculerLaCarte({{ $c->id }})" data-test="basculer-carte">{{ $c->actif ? 'Désactiver' : 'Réactiver' }}</flux:button>
                    @endif
                @endif
            </div>
        @endforeach

        @if ($gere)
            <div class="flex flex-col gap-2 border-t border-ligne pt-3">
                @if ($cartesActives->count() > 1)
                    <flux:select wire:model="carteDuPret" label="Carte à prêter" data-test="carte-du-pret">
                        <flux:select.option value="">Choisir la carte…</flux:select.option>
                        @foreach ($cartesActives as $c)
                            @unless (isset($pretsEnCours[$c->id]))
                                <flux:select.option :value="$c->id">{{ $c->libelle() }}</flux:select.option>
                            @endunless
                        @endforeach
                    </flux:select>
                @endif
                <flux:input wire:model.live.debounce.300ms="recherche" label="La prêter à" placeholder="Buque, fam’s, nom…" icon="magnifying-glass" />
                @if ($resultats->isNotEmpty())
                    <flux:input wire:model="noteDuPret" label="Pour quoi ? (facultatif)" placeholder="Courses du gala" maxlength="120" />
                @endif
                @foreach ($resultats as $r)
                    <button type="button" wire:click="preter({{ $r->id }})" wire:key="pret-{{ $r->id }}" class="rounded-lg border border-ligne p-2 text-left hover:bg-surface-2" data-test="preter-a">Prêter à {{ $r->nomAffiche() }}</button>
                @endforeach
                <x-personne-de-trouve :$resultats :$recherche>parmi les comptes actifs (ni ZK, ni désactivé)</x-personne-de-trouve>
            </div>

            <form wire:submit="ajouterUneCarte" class="flex flex-wrap items-end gap-2 border-t border-ligne pt-3">
                <div class="min-w-40 flex-1"><flux:input wire:model="nomCarte" label="Ajouter une carte" placeholder="Carte du bar" maxlength="60" data-test="nom-carte" /></div>
                <div class="w-32"><flux:input wire:model="chiffresCarte" label="4 derniers chiffres" placeholder="4521" inputmode="numeric" maxlength="4" /></div>
                <flux:button type="submit" data-test="ajouter-carte">Ajouter</flux:button>
            </form>

            @if ($prets->isNotEmpty())
                <div class="divide-y divide-ligne border-t border-ligne pt-2 text-sm text-texte-doux">
                    @foreach ($prets as $p)
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 py-1" wire:key="pret-histo-{{ $p->id }}">
                            <span class="min-w-48 flex-1 break-words">{{ $p->carte?->nom }}, {{ $p->detenteur->nomAffiche() }}, {{ \App\Domaines\Amphis\Horloge::afficher($p->prete_le, 'd/m/Y') }} → {{ $p->rendue_le ? \App\Domaines\Amphis\Horloge::afficher($p->rendue_le, 'd/m/Y') : 'en cours' }}{{ $p->retourEnAttente() ? ', à valider' : '' }}</span>
                            @if ($p->retour_valide_le)
                                <flux:button size="xs" variant="ghost" wire:click="annulerLaValidation({{ $p->id }})" data-test="annuler-validation">Rouvrir</flux:button>
                            @endif
                            @if ($p->rendue_le && ! isset($pretsEnCours[$p->carte_id]))
                                <flux:button size="xs" variant="ghost" wire:click="annulerLeRetour({{ $p->id }})" data-test="annuler-retour">Annuler le retour</flux:button>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        @endif
    </flux:card>

    {{-- Déclarer une dépense --}}
    <flux:card class="flex flex-col gap-4">
        <flux:heading size="lg">Déclarer une dépense</flux:heading>
        <form wire:submit="declarer" class="flex flex-col gap-4">
            <div class="grid gap-3 sm:grid-cols-3">
                <flux:input wire:model="montant" label="Montant payé (€)" placeholder="54,20" inputmode="decimal" data-test="montant" />
                <flux:input type="date" wire:model="date" label="Date" data-test="date" />
                @if ($cartesActives->count() > 1)
                    <flux:select wire:model="carteId" label="Carte utilisée" data-test="carte-depense">
                        <flux:select.option value="">{{ $mesCartes->count() === 1 ? $mesCartes->first()->libelle() : 'Choisir la carte…' }}</flux:select.option>
                        @foreach ($cartesActives as $c)
                            <flux:select.option :value="$c->id">{{ $c->libelle() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif
                <flux:select wire:model="budgetId" label="Budget">
                    <flux:select.option value="">Aucun</flux:select.option>
                    @foreach ($budgets as $b)
                        <flux:select.option :value="$b->id">{{ $b->intitule }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="commercant" label="Chez qui ?" placeholder="Metro, Leclerc…" class="sm:col-span-1" data-test="commercant" />
                <flux:input wire:model="motif" label="Pour quoi ?" placeholder="Courses du gala" class="sm:col-span-2" data-test="motif" />
            </div>
            <div class="flex flex-col gap-3 rounded-panneau border border-ligne p-3">
                <flux:text size="sm">Le ticket ou la facture est obligatoire : photo (le téléphone ouvre l’appareil photo) ou PDF.</flux:text>
                @unless ($ticketPerdu)
                    <flux:input type="file" wire:model="fichier" label="La pièce" accept="image/*,application/pdf" capture="environment" data-test="champ-piece" />
                @endunless
                <flux:checkbox wire:model.live="ticketPerdu" label="Je n’ai plus la pièce (ticket perdu)" data-test="ticket-perdu" />
                @if ($ticketPerdu)
                    <flux:input wire:model="motifPerdu" label="Pourquoi ?" maxlength="200" />
                @endif
            </div>
            <div><flux:button type="submit" variant="primary" data-test="declarer">Déclarer la dépense</flux:button></div>
        </form>
    </flux:card>

    {{-- Les dépenses --}}
    <div class="flex flex-col gap-3">
        <flux:card class="flex flex-col gap-3">
            <div class="grid gap-3 sm:grid-cols-2">
                <flux:input type="date" wire:model.live="debut" label="Du" />
                <flux:input type="date" wire:model.live="fin" label="Au" />
            </div>
            @if ($gere)
                <div class="flex flex-wrap gap-2">
                    <flux:button icon="arrow-down-tray" wire:click="exporterCsv" data-test="exporter-csv">Dépenses (CSV)</flux:button>
                    <flux:button icon="archive-box-arrow-down" wire:click="telechargerArchive" data-test="telecharger-archive">Pièces de la période (ZIP)</flux:button>
                </div>
            @endif
        </flux:card>

        <div class="flex flex-col gap-3" data-test="depenses">
            @forelse ($depenses as $d)
                @php($j = $d->justificatif)
                <flux:card data-cadre class="flex flex-col gap-2 {{ $d->annulee_le ? 'opacity-60' : '' }}" wire:key="depense-{{ $d->id }}" data-test="depense">
                    <div class="flex flex-wrap items-start gap-3">
                        <div class="min-w-48 flex-1">
                            <div class="font-medium">{{ $d->commercant }}, <span class="tabular-nums">{{ $m($d->montant_centimes) }}</span></div>
                            <div class="text-sm text-texte-doux">{{ $d->depense_le->format('d/m/Y') }}, {{ $cartesActives->count() > 1 || $cartes->count() > 1 ? $d->carte?->nom.', ' : '' }}{{ $d->motif }}, {{ $d->declarant->nomAffiche() }}{{ $d->budget ? ', '.$d->budget->intitule : '' }}</div>
                        </div>
                        @if ($d->annulee_le)
                            <flux:badge color="zinc">Retirée</flux:badge>
                        @elseif ($j)
                            <flux:badge :color="match ($j->statut->value) { 'verifie' => 'green', 'a_refaire' => 'red', default => 'zinc' }">{{ $j->ticket_perdu ? 'Ticket perdu, ' : '' }}{{ $j->statut->libelle() }}</flux:badge>
                        @endif
                        @unless ($d->annulee_le)
                            <flux:badge :color="$d->ligne ? ($d->ligne->montant_centimes === $d->montant_centimes ? 'green' : 'amber') : 'zinc'" data-test="rapprochement">{{ $d->ligne ? ($d->ligne->montant_centimes === $d->montant_centimes ? 'Au relevé' : 'Écart au relevé') : 'Pas encore au relevé' }}</flux:badge>
                        @endunless
                    </div>

                    @if ($j?->ticket_perdu)
                        <div class="text-sm text-alerte">Ticket perdu : « {{ $j->motif_perdu }} »</div>
                    @elseif ($j?->aUnFichier())
                        <a href="{{ route('justificatifs.voir', $j) }}" target="_blank" class="text-sm underline" data-test="voir-piece">Voir la pièce</a>
                    @endif
                    @if ($j?->motif_rejet)
                        <div class="text-sm text-danger" data-test="motif-rejet">À refaire : {{ $j->motif_rejet }}</div>
                    @endif

                    <div class="flex flex-wrap items-end gap-2 border-t border-ligne pt-2">
                        @if ($d->annulee_le)
                            @if ($d->declarant_pg_id === auth()->id() || $gere)
                                <flux:button size="xs" variant="ghost" wire:click="retablir({{ $d->id }})" data-test="retablir">Rétablir</flux:button>
                            @endif
                        @else
                            @if ($d->declarant_pg_id === auth()->id() || $gere)
                                @if ($j?->statut->value !== 'verifie')
                                    <flux:button size="xs" variant="ghost" wire:click="ouvrirPiece({{ $d->id }})" data-test="remplacer-piece">Remplacer la pièce</flux:button>
                                @endif
                                <flux:button size="xs" variant="ghost" wire:click="retirer({{ $d->id }})" wire:confirm="Retirer cette dépense ?" data-test="retirer">Retirer</flux:button>
                            @endif
                            @if ($gere && $j)
                                @if ($j->statut->value === 'a_verifier')
                                    <flux:button size="xs" variant="primary" wire:click="verifier({{ $d->id }})" data-test="verifier">Pièce vérifiée</flux:button>
                                    <div class="min-w-40 flex-1"><flux:input size="sm" wire:model="motifs.{{ $d->id }}" placeholder="Motif si à refaire" aria-label="Motif si à refaire" maxlength="200" /></div>
                                    <flux:button size="xs" wire:click="demanderUneAutre({{ $d->id }})" data-test="a-refaire">À refaire</flux:button>
                                @else
                                    <flux:button size="xs" variant="ghost" wire:click="annulerLaDecision({{ $d->id }})" data-test="annuler-decision">Annuler la décision ({{ $j->statut->libelle() }})</flux:button>
                                @endif
                            @endif
                        @endif
                    </div>
                </flux:card>
            @empty
                <flux:card><flux:text>Aucune dépense sur cette période.</flux:text></flux:card>
            @endforelse
        </div>
    </div>

    <flux:modal name="piece" class="w-full max-w-md">
        <form wire:submit="remplacerLaPiece" class="flex flex-col gap-4">
            <div>
                <flux:heading size="lg">Pièce de la dépense n° {{ $depenseAJustifier }}</flux:heading>
                <flux:text size="sm">Photo ou PDF du ticket ou de la facture.</flux:text>
            </div>
            @unless ($ticketPerduPiece)
                <flux:input type="file" wire:model="fichierPiece" label="La pièce" accept="image/*,application/pdf" capture="environment" />
            @endunless
            <flux:checkbox wire:model.live="ticketPerduPiece" label="Je n’ai plus la pièce (ticket perdu)" />
            @if ($ticketPerduPiece)
                <flux:input wire:model="motifPerduPiece" label="Pourquoi ?" maxlength="200" />
            @endif
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button>Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="envoyer-piece">Enregistrer la pièce</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
