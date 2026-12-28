@php($h = fn ($instant) => \App\Domaines\Amphis\Horloge::heure($instant))
@php($jour = fn ($instant) => \Illuminate\Support\Str::ucfirst(\App\Domaines\Amphis\Horloge::jour($instant)))
<div class="mx-auto flex w-full max-w-3xl flex-col gap-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading size="xl">Mes réservations d’amphi <x-info tuto="reserver-un-amphi" /></flux:heading>
        <a href="{{ route('amphis') }}" wire:navigate class="lien-action">Réserver un créneau</a>
    </div>

    <x-message-action />

    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" role="status" data-test="erreur" />
    @endif

    <section class="bloc" data-test="a-venir">
        <flux:heading>À venir</flux:heading>
        @forelse ($aVenir as $r)
            @php($plage = $r->plage)
            @php($actif = $r->statut->occupe())
            <flux:card data-cadre class="mt-3 flex flex-col gap-3" data-test="reservation" wire:key="reservation-{{ $r->id }}">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span class="font-medium">{{ $jour($r->debut) }}, <span class="tabular-nums">{{ $h($r->debut) }} à {{ $h($r->fin) }}</span></span>
                    <flux:badge size="sm" :color="match ($r->statut->value) { 'confirmee' => 'green', 'annulee' => 'red', 'deplacee' => 'amber', default => 'zinc' }" data-test="statut">{{ $r->statut->libelle() }}</flux:badge>
                </div>
                <div class="text-texte-doux">{{ $plage->amphi->nom }}@if ($plage->amphi->lieu), {{ $plage->amphi->lieu }}@endif</div>
                <div class="break-words" data-test="titre">{{ $r->titre }}</div>
                @if ($actif)
                    @php($avant = $service->justeAvant($r))
                    <div class="break-words text-texte-doux" data-test="juste-avant">{{ $avant ? 'Juste avant toi : « '.$avant->titre.' » ('.$h($avant->debut).' à '.$h($avant->fin).').' : 'Personne avant toi ce jour-là.' }}</div>
                @endif
                @if ($r->description)<div class="whitespace-pre-line break-words text-texte-doux">{{ $r->description }}</div>@endif
                @if ($r->motif && in_array($r->statut->value, ['annulee', 'deplacee'], true))
                    <flux:callout :variant="$r->statut->value === 'annulee' ? 'danger' : 'warning'" icon="information-circle" :heading="($r->statut->value === 'annulee' ? 'Annulée par le gestionnaire : ' : 'Déplacée par le gestionnaire : ').$r->motif" data-test="motif" />
                @endif

                @if ($enEdition === $r->id)
                    <form wire:submit="enregistrer" class="flex flex-col gap-3 border-t border-ligne pt-3" data-test="formulaire-edition">
                        <flux:input wire:model="titre" label="Titre" maxlength="120" required />
                        <flux:textarea wire:model="description" label="Description" rows="3" maxlength="1000" />
                        <div class="flex flex-wrap gap-2">
                            <flux:button type="submit" variant="primary" wire:loading.attr="disabled">Enregistrer</flux:button>
                            <flux:button type="button" variant="ghost" wire:click="fermer">Annuler</flux:button>
                        </div>
                    </form>
                @endif

                @if ($actif)
                    <div class="flex flex-col gap-2 border-t border-ligne pt-3" data-test="pdf">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <span class="font-medium">Ton PDF</span>
                            @if ($r->aUnPdf())
                                <a href="{{ route('amphis.pdf', $r) }}" target="_blank" rel="noopener" class="lien-action" data-test="ouvrir-pdf">Ouvrir {{ $r->fichier_nom }}</a>
                                <span class="text-texte-doux tabular-nums">{{ number_format($r->fichier_taille / 1048576, 1, ',', ' ') }} Mo</span>
                            @else
                                <span class="text-texte-doux">Pas encore de PDF.</span>
                            @endif
                        </div>
                        @if ($depots->depotOuvertAuPg($plage))
                            <div class="flex flex-wrap items-end gap-2">
                                @include('ecrans.amphis._pdf-refuse', ['id' => $r->id])
                                <div class="min-w-[min(14rem,100%)] flex-1"><flux:input type="file" wire:model="pdfs.{{ $r->id }}" accept="application/pdf,.pdf" aria-label="Choisir le PDF" data-test="champ-pdf" /></div>
                                <flux:button wire:click="deposer({{ $r->id }})" wire:loading.attr="disabled" wire:target="pdfs.{{ $r->id }},deposer" data-test="deposer">{{ $r->aUnPdf() ? 'Remplacer' : 'Envoyer' }}</flux:button>
                                @if ($r->aUnPdf())
                                    <flux:button variant="ghost" wire:click="retirerPdf({{ $r->id }})" wire:confirm="Retirer ce PDF ?">Retirer</flux:button>
                                @endif
                            </div>
                            <div class="text-texte-doux">Tu peux l’envoyer ou le remplacer jusqu’à {{ $jour($depots->limiteDuPg($plage)) }} à {{ $h($depots->limiteDuPg($plage)) }}.</div>
                        @else
                            <div class="text-texte-doux" data-test="depot-ferme">Le dépôt est fermé. Pour ajouter ou changer ton PDF, préviens le gestionnaire de l’amphi.</div>
                        @endif
                    </div>

                    <div class="flex flex-wrap gap-2">
                        @if ($enEdition !== $r->id)
                            <flux:button size="sm" wire:click="editer({{ $r->id }})" data-test="modifier">Modifier</flux:button>
                        @endif
                        <flux:button size="sm" variant="ghost" wire:click="annuler({{ $r->id }})" wire:confirm="Annuler cette réservation ? Ton PDF sera effacé." data-test="annuler">Annuler la réservation</flux:button>
                    </div>
                @endif
            </flux:card>
        @empty
            <div class="mt-2 text-texte-doux" data-test="vide">Tu n’as aucune réservation à venir. <a href="{{ route('amphis') }}" wire:navigate class="lien-action">Ouvre le calendrier</a> pour prendre un créneau.</div>
        @endforelse
    </section>

    @if ($passees->isNotEmpty())
        <section class="bloc" data-test="passees">
            <flux:heading>Déjà passées</flux:heading>
            <div class="mt-2 divide-y divide-ligne">
                @foreach ($passees as $r)
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2" wire:key="passee-{{ $r->id }}">
                        <span class="tabular-nums text-texte-doux">{{ $jour($r->debut) }}, {{ $h($r->debut) }}</span>
                        <span class="min-w-0 flex-1 break-words">{{ $r->titre }}</span>
                        <span class="text-texte-doux">{{ $r->statut->libelle() }}</span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</div>
