@php($h = fn ($instant) => \App\Domaines\Amphis\Horloge::heure($instant))
@php($jour = fn ($instant) => \Illuminate\Support\Str::ucfirst(\App\Domaines\Amphis\Horloge::jour($instant)))
<div class="mx-auto flex w-full max-w-3xl flex-col gap-8">
    <div class="flex flex-col gap-1">
        <a href="{{ route('service.amphis') }}" wire:navigate class="lien-action w-fit">Toutes les plages</a>
        <flux:heading size="xl">{{ $plage->amphi->nom }} <x-info tuto="projeter-en-amphi" /></flux:heading>
        <div class="text-texte-doux" data-test="quand">{{ $jour($plage->debut) }}, <span class="tabular-nums">{{ $h($plage->debut) }} à {{ $h($plage->fin) }}</span>@if ($plage->titre), {{ $plage->titre }}@endif</div>
        @if ($plage->amphi->lieu)<div class="break-words text-texte-doux" data-test="lieu">{{ $plage->amphi->lieu }}</div>@endif
    </div>

    <x-message-action :$erreur />

    @if ($plage->estAnnulee())
        <flux:callout variant="warning" icon="exclamation-triangle" :heading="'Plage annulée : '.$plage->annulee_motif" data-test="plage-annulee">
            @unless ($plage->estTerminee())
                <x-slot name="actions"><flux:button size="sm" wire:click="rouvrirPlage" data-test="rouvrir-plage">Rouvrir la plage</flux:button></x-slot>
            @endunless
        </flux:callout>
    @else
        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('service.amphis.projection', $plage)" icon="presentation-chart-bar" data-test="lien-projection">Projection</flux:button>
            @if ($aDesPdf)
                <flux:button :href="route('service.amphis.zip', $plage)" icon="arrow-down-tray" data-test="telecharger-zip">Tous les PDF (zip)</flux:button>
            @endif
            @unless ($plage->estTerminee())
                <flux:button wire:click="ouvrirModification" icon="pencil-square" data-test="modifier-la-plage">Modifier ou reporter</flux:button>
                <flux:button variant="ghost" wire:click="$toggle('annulerLaPlage')" data-test="annuler-la-plage">Annuler la plage</flux:button>
            @endunless
        </div>
        @if ($modifierLaPlage)
            <form wire:submit="enregistrerLaPlage" class="flex flex-col gap-4 border-t border-ligne pt-4" data-test="formulaire-modifier-plage">
                <flux:heading>Modifier ou reporter la plage <x-info>Les personnes dont le lieu ou l’heure change sont prévenues. Rien n’est annulé. Pour un autre lieu, choisis un autre amphi (crée-le dans « Gérer les amphis » s’il manque).</x-info></flux:heading>
                <flux:select wire:model="nouvelAmphi" label="Amphi (lieu)" data-test="champ-nouvel-amphi">
                    @foreach ($amphis as $a)
                        <flux:select.option :value="$a->id">{{ $a->nom }}@if ($a->lieu), {{ $a->lieu }}@endif</flux:select.option>
                    @endforeach
                </flux:select>
                <div class="flex flex-wrap gap-3">
                    <div class="min-w-40 flex-1"><flux:input type="date" wire:model="nouveauJour" label="Jour" required data-test="champ-nouveau-jour" /></div>
                    <div class="min-w-28 flex-1"><flux:input type="time" wire:model="nouvelleHeureDebut" label="De" step="300" required data-test="champ-nouveau-debut" /></div>
                    <div class="min-w-28 flex-1"><flux:input type="time" wire:model="nouvelleHeureFin" label="À" step="300" required data-test="champ-nouvelle-fin" /></div>
                </div>
                <flux:input wire:model="nouveauTitre" label="Titre (facultatif)" maxlength="120" />
                @if ($actives->isNotEmpty())
                    <flux:switch wire:model="suivre" label="Si le début change, décaler aussi les créneaux réservés" data-test="suivre" />
                    <flux:input wire:model="motifModification" label="Raison (facultative, lue par les personnes réservées)" maxlength="300" data-test="motif-modification" />
                @endif
                <div class="flex flex-wrap gap-2">
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" data-test="enregistrer-plage">Enregistrer</flux:button>
                    <flux:button type="button" variant="ghost" wire:click="$set('modifierLaPlage', false)">Annuler</flux:button>
                </div>
            </form>
        @endif
        @if ($annulerLaPlage)
            <form wire:submit="annulerPlage" class="flex flex-col gap-3 border-t border-ligne pt-4" data-test="formulaire-annuler-plage">
                <flux:heading>Annuler toute la plage</flux:heading>
                <flux:input wire:model="motifPlage" label="Raison (lue par chaque personne réservée)" maxlength="300" required data-test="motif-plage" />
                <div class="flex flex-wrap gap-2">
                    <flux:button type="submit" variant="danger" wire:confirm="Annuler la plage et ses {{ $actives->count() }} réservation(s) ? Chaque personne sera prévenue.">Annuler la plage</flux:button>
                    <flux:button type="button" variant="ghost" wire:click="$set('annulerLaPlage', false)">Garder la plage</flux:button>
                </div>
            </form>
        @endif
    @endif

    <section class="bloc" data-test="public-vise">
        <flux:heading>Qui peut réserver</flux:heading>
        <div class="break-words" data-test="public-actuel">{{ $public_vise }}</div>
        @if ($plage->prevenus_le)
            <flux:text size="sm" data-test="prevenus">Prévenus le {{ \App\Domaines\Amphis\Horloge::afficher($plage->prevenus_le, 'd/m \à H:i') }}.</flux:text>
        @endif
        @if ($changerLePublic)
            <form wire:submit="enregistrerLePublic" class="flex flex-col gap-3">
                <x-choix-des-cibles :possibles="$possibles" :public="$public" />
                <div class="flex flex-wrap gap-2">
                    <flux:button type="submit" variant="primary" data-test="enregistrer-public">Enregistrer</flux:button>
                    <flux:button type="button" variant="ghost" wire:click="$set('changerLePublic', false)">Annuler</flux:button>
                </div>
            </form>
        @elseif (! $plage->estAnnulee() && ! $plage->estTerminee())
            <div class="flex flex-wrap gap-2">
                <flux:button size="sm" wire:click="$set('changerLePublic', true)" data-test="changer-public">Changer</flux:button>
                @unless ($plage->prevenus_le)
                    <flux:button size="sm" wire:click="prevenirLesVises" wire:confirm="Envoyer une notification à ces PG ? Une seule fois par plage." data-test="prevenir">Prévenir ces PG</flux:button>
                @endunless
            </div>
        @endif
    </section>

    <section class="bloc" data-test="reservations">
        <flux:heading>Ordre de passage <x-info>Confirme, déplace ou annule chaque réservation : la personne est prévenue. Une annulation se défait avec « Rétablir » tant que le créneau est libre.</x-info></flux:heading>

        @forelse ($reservations as $r)
            @php($occupe = $r->statut->occupe())
            <flux:card data-cadre class="mt-3 flex flex-col gap-3" data-test="reservation" wire:key="reservation-{{ $r->id }}">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span class="font-medium tabular-nums">{{ $h($r->debut) }} à {{ $h($r->fin) }}</span>
                    <flux:badge size="sm" :color="match ($r->statut->value) { 'confirmee' => 'green', 'annulee' => 'red', 'deplacee' => 'amber', default => 'zinc' }" data-test="statut">{{ $r->statut->libelle() }}</flux:badge>
                </div>
                <div>
                    <div class="break-words" data-test="titre">{{ $r->titre }}</div>
                    <div class="text-texte-doux">{{ $r->pg->nomEnHtml() }}</div>
                    @if ($r->description)<div class="mt-1 whitespace-pre-line break-words text-texte-doux">{{ $r->description }}</div>@endif
                    @if ($r->motif)<div class="mt-1 text-texte-doux">Raison : {{ $r->motif }}</div>@endif
                </div>

                @if ($occupe)
                    <div class="flex flex-col gap-2" data-test="pdf">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            @if ($r->aUnPdf())
                                <a href="{{ route('amphis.pdf', $r) }}" target="_blank" rel="noopener" class="lien-action" data-test="ouvrir-pdf">Ouvrir le PDF</a>
                                <span class="text-texte-doux tabular-nums">{{ number_format($r->fichier_taille / 1048576, 1, ',', ' ') }} Mo</span>
                            @else
                                <span class="text-texte-doux">Pas de PDF.</span>
                            @endif
                        </div>
                        @if ($depots->peutDeposer(auth()->user(), $r))
                            <div class="flex flex-wrap items-end gap-2">
                                @include('ecrans.amphis._pdf-refuse', ['id' => $r->id])
                                <div class="min-w-[min(14rem,100%)] flex-1"><flux:input type="file" wire:model="pdfs.{{ $r->id }}" accept="application/pdf,.pdf" aria-label="Choisir un PDF" data-test="champ-pdf" /></div>
                                <flux:button size="sm" wire:click="deposer({{ $r->id }})" wire:loading.attr="disabled" wire:target="pdfs.{{ $r->id }},deposer" data-test="deposer">{{ $r->aUnPdf() ? 'Remplacer' : 'Ajouter' }}</flux:button>
                                @if ($r->aUnPdf())
                                    <flux:button size="sm" variant="ghost" wire:click="retirerPdf({{ $r->id }})" wire:confirm="Retirer ce PDF ?">Retirer</flux:button>
                                @endif
                            </div>
                        @endif
                    </div>
                @endif

                @if ($annulation === $r->id)
                    <form wire:submit="annuler" class="flex flex-col gap-3 border-t border-ligne pt-3" data-test="formulaire-annulation">
                        <flux:input wire:model="motif" label="Raison (lue par la personne)" maxlength="300" required data-test="motif" />
                        <div class="flex flex-wrap gap-2">
                            <flux:button type="submit" variant="danger" wire:loading.attr="disabled" data-test="valider-annulation">Annuler la réservation</flux:button>
                            <flux:button type="button" variant="ghost" wire:click="fermer">Garder</flux:button>
                        </div>
                    </form>
                @elseif ($deplacement === $r->id)
                    <form wire:submit="deplacer" class="flex flex-col gap-3 border-t border-ligne pt-3" data-test="formulaire-deplacement">
                        <flux:heading>Déplacer</flux:heading>
                        @if ($plagesCibles->count() > 1)
                            <flux:select wire:model.live="cible" label="Plage">
                                @foreach ($plagesCibles as $c)
                                    <flux:select.option :value="$c->id">{{ $jour($c->debut) }}, {{ $h($c->debut) }} à {{ $h($c->fin) }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        @endif
                        @if ($departs === [])
                            <div class="text-texte-doux">Aucun créneau libre dans cette plage.</div>
                        @else
                            <div class="flex flex-wrap gap-3">
                                <div class="min-w-36 flex-1">
                                    <flux:select wire:model.live="depart" label="Début" data-test="champ-depart">
                                        @foreach ($departs as $d)
                                            <flux:select.option :value="(string) $d['debut']->getTimestamp()">{{ $h($d['debut']) }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                </div>
                                <div class="min-w-36 flex-1">
                                    <flux:select wire:model="minutes" label="Durée" data-test="champ-duree">
                                        @foreach ($durees as $m)
                                            <flux:select.option :value="$m">{{ $m }} min</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                </div>
                            </div>
                            <flux:input wire:model="motifDeplacement" label="Raison (facultative)" maxlength="300" />
                        @endif
                        <div class="flex flex-wrap gap-2">
                            @if ($departs !== [])<flux:button type="submit" variant="primary" wire:loading.attr="disabled" data-test="valider-deplacement">Déplacer</flux:button>@endif
                            <flux:button type="button" variant="ghost" wire:click="fermer">Annuler</flux:button>
                        </div>
                    </form>
                @else
                    <div class="flex flex-wrap gap-2">
                        @if ($occupe && in_array($r->statut->value, ['en_attente', 'deplacee'], true))
                            <flux:button size="sm" variant="primary" wire:click="confirmer({{ $r->id }})" wire:loading.attr="disabled" data-test="confirmer">Confirmer</flux:button>
                        @endif
                        @if ($occupe)
                            <flux:button size="sm" wire:click="demanderDeplacement({{ $r->id }})" data-test="deplacer">Déplacer</flux:button>
                            <flux:button size="sm" variant="ghost" wire:click="demanderAnnulation({{ $r->id }})" data-test="annuler">Annuler</flux:button>
                        @else
                            <flux:button size="sm" wire:click="retablir({{ $r->id }})" wire:loading.attr="disabled" data-test="retablir">Rétablir</flux:button>
                        @endif
                    </div>
                @endif
            </flux:card>
        @empty
            <div class="mt-2 text-texte-doux" data-test="vide">Personne n’a encore réservé. Les PG voient la plage dans le calendrier des amphis.</div>
        @endforelse
    </section>
</div>
