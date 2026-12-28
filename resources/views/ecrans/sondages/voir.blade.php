@php($s = $sondage)
@php($peutVoter = $estVise && $s->estPublie() && ($s->estOuvert() || ($s->obligatoire && ! $aVote)))
<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-2">
        <x-bouton-retour class="self-start max-lg:hidden" />
        <flux:heading size="xl" class="break-words">{{ $s->titre }}</flux:heading>
        <div class="flex flex-wrap items-center gap-2 text-sm text-texte-doux">
            <flux:badge size="sm" :color="$s->anonyme ? 'green' : 'zinc'" :icon="$s->anonyme ? 'eye-slash' : 'eye'">{{ $s->anonyme ? 'Vote anonyme' : 'Vote public' }}</flux:badge>
            @if ($s->obligatoire)
                <flux:badge size="sm" color="amber">Obligatoire</flux:badge>
            @endif
            @if ($s->statut === \App\Domaines\Sondages\StatutSondage::Annule)
                <flux:badge size="sm" color="red">Annulé</flux:badge>
            @elseif ($s->estClos())
                <span>Clos le {{ $s->afficherDate($s->cloture_le) }}</span>
            @elseif ($s->estOuvert())
                <span>Clôture le {{ $s->afficherDate($s->cloture_le) }}</span>
            @endif
        </div>
        @if ($s->description)
            <flux:text class="texte-lu whitespace-pre-line break-words">{{ $s->description }}</flux:text>
        @endif
    </div>

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle" :heading="session('message')" data-test="message" />
    @endif
    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" data-test="erreur" role="status" />
    @endif

    @if (! $s->estPublie() && $gestionnaire)
        <flux:callout icon="information-circle" :heading="'Ce sondage n’est pas publié (' . mb_strtolower($s->statut->libelle()) . ').'">
            <flux:callout.text>Seuls toi et ceux qui publient le voient. <flux:link :href="route('sondages.gerer', $s)" wire:navigate>Ouvrir la gestion</flux:link></flux:callout.text>
        </flux:callout>
    @endif

    @if ($s->statut === \App\Domaines\Sondages\StatutSondage::Annule)
        <flux:callout variant="warning" icon="exclamation-triangle" heading="Sondage annulé" data-test="annule">
            <flux:callout.text>{{ $s->motif_decision }}</flux:callout.text>
        </flux:callout>
    @endif

    @if ($peutVoter)
        <section class="bloc" data-test="vote">
            <flux:heading>{{ $aVote ? 'Ton vote' : 'Vote' }}</flux:heading>

            @if ($s->estClos())
                <flux:callout icon="clock" heading="Le sondage est clos" data-test="vote-tardif">
                    <flux:callout.text>Ton vote sera enregistré et te débloquera tout de suite, mais il ne comptera pas dans les résultats.</flux:callout.text>
                </flux:callout>
            @endif

            @if ($s->anonyme)
                <flux:text data-test="avertissement-anonyme">Vote anonyme : personne ne pourra savoir ce que tu as voté, mais on saura que tu as voté. Il ne se change pas après.</flux:text>
            @else
                <flux:text data-test="avertissement-public">Vote public : ton choix sera visible par ceux qui voient les résultats.</flux:text>
            @endif

            @if ($aVote && ($s->anonyme || ! $s->vote_modifiable))
                <flux:text class="text-succes" data-test="deja-vote">Tu as voté. Merci !</flux:text>
            @else
                <form wire:submit="voter" class="flex flex-col gap-3">
                    @if ($s->facultatif)
                        <flux:text data-test="facultatif">Réponse facultative : tu peux voter sans rien remplir.</flux:text>
                    @endif
                    @if ($s->format->libre() || $s->autre_possible)
                        @if ($s->anonyme)
                            <flux:text data-test="avertissement-texte">Ce que tu écris est lu tel quel : évite ce qui permettrait de te reconnaître.</flux:text>
                        @endif
                    @endif
                    @if ($s->format === \App\Domaines\Sondages\FormatReponse::Paragraphe)
                        <flux:textarea wire:model="texte" label="Ta réponse" rows="4" maxlength="1000" data-test="reponse" />
                    @elseif ($s->format === \App\Domaines\Sondages\FormatReponse::Nombre)
                        <flux:input wire:model="texte" label="Ta réponse (un nombre)" inputmode="decimal" maxlength="20" data-test="reponse" />
                    @elseif ($s->format === \App\Domaines\Sondages\FormatReponse::Date)
                        <flux:input type="date" wire:model="texte" label="Ta réponse (une date)" data-test="reponse" />
                    @elseif ($s->format === \App\Domaines\Sondages\FormatReponse::Texte)
                        <flux:input wire:model="texte" label="Ta réponse" maxlength="200" data-test="reponse" />
                    @elseif ($s->choix_multiple)
                        <flux:checkbox.group wire:model="multiple" label="Coche une ou plusieurs réponses">
                            @foreach ($choix as $c)
                                <flux:checkbox :value="$c->id" :label="$c->libelle" wire:key="choix-{{ $c->id }}" data-test="choix" />
                            @endforeach
                        </flux:checkbox.group>
                        @if ($s->autre_possible)
                            <flux:input wire:model="autre" label="Autre (à préciser)" maxlength="200" data-test="autre" />
                        @endif
                    @else
                        <flux:radio.group wire:model.live="unique" label="Choisis une réponse">
                            @foreach ($choix as $c)
                                <flux:radio :value="$c->id" :label="$c->libelle" wire:key="choix-{{ $c->id }}" data-test="choix" />
                            @endforeach
                            @if ($s->autre_possible)
                                <flux:radio value="autre" label="Autre" data-test="choix-autre" />
                            @endif
                        </flux:radio.group>
                        @if ($s->autre_possible && $unique === 'autre')
                            <flux:input wire:model="autre" label="Précise" maxlength="200" data-test="autre" />
                        @endif
                    @endif
                    <div>
                        <flux:button type="submit" variant="primary" wire:loading.attr="disabled" data-test="voter">{{ $aVote ? 'Changer mon vote' : 'Voter' }}</flux:button>
                    </div>
                </form>
            @endif
        </section>
    @elseif ($estVise && $s->estPublie() && $aVote)
        <flux:text class="text-succes" data-test="deja-vote">Tu as voté. Merci !</flux:text>
    @endif

    @if ($peutResultats && $resultats)
        <section class="bloc" data-test="resultats">
            <flux:heading>Résultats {{ $s->estOuvert() ? '(en direct)' : '' }}</flux:heading>
            <div class="flex flex-col gap-3">
                @foreach ($resultats['choix'] as $r)
                    <div wire:key="resultat-{{ $r['id'] }}" data-test="resultat">
                        <div class="flex items-baseline justify-between gap-3 text-sm">
                            <span class="min-w-0 flex-1 break-words">{{ $r['libelle'] }}</span>
                            <span class="shrink-0 tabular-nums">{{ $r['votes'] }} ({{ $r['pourcentage'] }} %)</span>
                        </div>
                        <div class="mt-1 h-2 overflow-hidden rounded-full bg-surface-2" role="img" aria-label="{{ $r['pourcentage'] }} %">
                            <div class="barre-degrade h-full rounded-full" style="--part: {{ (int) $r['pourcentage'] }}"></div>
                        </div>
                        @if (! $s->anonyme && ! empty($nominatifs[$r['id']]))
                            <details class="mt-1 text-sm text-texte-doux">
                                <summary class="cursor-pointer">Qui a voté « {{ $r['libelle'] }} »</summary>
                                <p class="mt-1 break-words">{{ implode(', ', $nominatifs[$r['id']]) }}</p>
                            </details>
                        @endif
                    </div>
                @endforeach
                @if ($s->autre_possible && $resultats['autres'] > 0)
                    <div class="flex items-baseline justify-between gap-3 text-sm" data-test="resultat-autre">
                        <span>Autre</span>
                        <span class="shrink-0 tabular-nums">{{ $resultats['autres'] }}</span>
                    </div>
                @endif
            </div>
            @if ($resultats['moyenne'] !== null)
                <flux:text class="tabular-nums" data-test="moyenne">Moyenne : {{ str_replace('.', ',', (string) round($resultats['moyenne'], 2)) }}</flux:text>
            @endif
            @if ($resultats['textes'] !== [])
                <ul class="flex flex-col divide-y divide-ligne text-sm" data-test="reponses-ecrites">
                    @foreach ($resultats['textes'] as $ligne)
                        <li class="whitespace-pre-line break-words py-2">{{ $ligne['texte'] }}@if ($ligne['nom']) <span class="text-texte-doux">({{ $ligne['nom'] }})</span>@endif</li>
                    @endforeach
                </ul>
            @elseif ($resultats['textes_caches'])
                <flux:text data-test="textes-caches">Vote anonyme : les réponses écrites s’affichent à la clôture.</flux:text>
            @endif
            <flux:text class="tabular-nums" data-test="participation">{{ $resultats['votants'] }} votant{{ $resultats['votants'] > 1 ? 's' : '' }} sur {{ $resultats['vises'] }} PG visés.</flux:text>
        </section>
    @elseif ($estVise && $s->estPublie() && $s->estOuvert())
        <flux:text data-test="resultats-caches">{{ $s->resultats_en_direct ? 'Les résultats s’affichent après ton vote.' : 'Les résultats seront publiés à la clôture, le '.$s->afficherDate($s->cloture_le).'.' }}</flux:text>
    @endif

    @if ($gestionnaire && $s->estPublie())
        <div>
            <a href="{{ route('sondages.gerer', $s) }}" class="lien-action" wire:navigate data-test="lien-gerer">Gérer ce sondage <flux:icon.chevron-right class="size-4" /></a>
        </div>
    @endif
</div>
