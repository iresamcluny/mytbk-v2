<div class="flex flex-col gap-6" @if ($lignes) data-sans-rafraichir @endif>
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Réception : {{ $bar->nom }} <x-info tuto="rentrer-du-stock" /></flux:heading>
        <flux:text>Scanne chaque article livré. Si le code ne passe pas, choisis-le à la main.</flux:text>
    </div>

    @include('ecrans.stock._onglets')

    @if (session('message'))
        <div class="message-action" role="status">
            <flux:callout icon="check-circle" data-test="message">
                <flux:callout.heading>{{ session('message') }}</flux:callout.heading>
                @if ($dernierBon)
                    <x-slot name="actions">
                        <flux:button size="sm" wire:click="annulerBon({{ $dernierBon }})" wire:confirm="Annuler toute cette réception ?" data-test="annuler-bon">Annuler cette réception</flux:button>
                    </x-slot>
                @endif
            </flux:callout>
        </div>
    @endif

    <flux:card class="flex flex-col gap-4">
        <x-champ-scan action="scanner" />

        <form wire:submit="ajouterALaMain" class="flex flex-wrap items-end gap-2">
            <div class="min-w-0 flex-1 basis-56"><flux:select wire:model="conditionnementManuel" class="max-w-full" label="Ou à la main">
                <option value="">Choisir l’article…</option>
                @foreach ($conditionnements as $c)
                    <option value="{{ $c->id }}">{{ $c->article->nom }}, {{ $c->nom }}{{ $c->unites > 1 ? ' ('.$c->unites.')' : '' }}</option>
                @endforeach
            </flux:select></div>
            <div class="w-24"><flux:input wire:model="nombreManuel" label="Nombre" inputmode="numeric" /></div>
            <flux:button type="submit">Ajouter</flux:button>
            <flux:button :href="route('service.stock')" wire:navigate variant="ghost" icon="plus">Créer un article</flux:button>
        </form>
        <flux:error name="manuel" />
    </flux:card>

    <flux:card class="flex flex-col gap-4">
        <flux:heading size="lg">Bon de réception</flux:heading>
        <flux:error name="bon" />

        <div class="divide-y divide-ligne">
            @forelse ($lignes as $i => $l)
                @php($c = $parId[$l['conditionnement_id']] ?? null)
                <div class="flex flex-wrap items-center gap-3 py-2" wire:key="ligne-{{ $i }}-{{ $l['conditionnement_id'] }}" data-test="ligne-reception">
                    <div class="min-w-0 flex-1 basis-40">
                        <div class="break-words font-medium">{{ $c?->article->nom }}</div>
                        <div class="break-words text-xs text-texte-doux">{{ $c?->nom }}{{ $c && $c->unites > 1 ? ' de '.$c->unites : '' }}, {{ $l['saisie'] === 'scan' ? 'scanné' : 'saisi à la main' }}</div>
                    </div>
                    <div class="flex items-center gap-1">
                        <flux:button size="sm" variant="subtle" wire:click="changerNombre({{ $i }}, -1)" aria-label="Un de moins">−</flux:button>
                        <span class="w-8 text-center font-semibold tabular-nums">{{ $l['nombre'] }}</span>
                        <flux:button size="sm" variant="subtle" wire:click="changerNombre({{ $i }}, 1)" aria-label="Un de plus">+</flux:button>
                    </div>
                    <div class="w-36"><flux:input size="sm" wire:model="lignes.{{ $i }}.prix" placeholder="Prix payé (€)" inputmode="decimal" /></div>
                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="retirerLigne({{ $i }})" aria-label="Retirer" />
                </div>
            @empty
                <div class="py-6 text-center text-sm text-texte-doux">Rien pour l’instant. Le premier scan ajoute une ligne.</div>
            @endforelse
        </div>

        <form wire:submit="enregistrer" class="flex flex-col gap-4 border-t border-ligne pt-4">
            <div class="flex flex-wrap items-end gap-2">
                <div class="min-w-40 flex-1"><flux:input wire:model="fournisseur" label="Fournisseur" placeholder="Facultatif" /></div>
                <div class="w-44"><flux:input type="date" wire:model="recuLe" label="Reçu le" /></div>
            </div>

            <div class="flex flex-col gap-3 rounded-panneau border border-ligne p-3" data-test="bloc-justificatif">
                <div>
                    <div class="font-medium">Ticket, facture ou bon de commande</div>
                    <flux:text size="sm">Obligatoire quand tu as saisi un prix : les harpag’s s’en servent pour la compta. Photo (JPEG, PNG, WebP) ou PDF, {{ $tailleMax }} Mo au plus.</flux:text>
                </div>
                @unless ($ticketPerdu)
                    <div class="flex flex-wrap items-end gap-2">
                        <div class="min-w-0 flex-1 basis-56"><flux:input type="file" wire:model="justificatif" label="La pièce" accept="image/*,application/pdf" capture="environment" data-test="champ-justificatif" /></div>
                        <div class="w-40"><flux:input wire:model="ttc" label="Total TTC (€)" placeholder="54,20" inputmode="decimal" data-test="champ-ttc" /></div>
                    </div>
                @endunless
                <flux:checkbox wire:model.live="ticketPerdu" label="Je n’ai plus la pièce (ticket perdu)" data-test="ticket-perdu" />
                @if ($ticketPerdu)
                    <flux:input wire:model="motifPerdu" label="Pourquoi ?" placeholder="Livraison sans ticket, ticket mouillé…" maxlength="200" />
                @endif
            </div>

            <div class="flex justify-end">
                <flux:button type="submit" variant="primary" :disabled="$lignes === []" data-test="enregistrer-reception">Enregistrer la réception</flux:button>
            </div>
        </form>
    </flux:card>

    @if ($bons->isNotEmpty())
        <flux:card class="flex flex-col gap-2">
            <flux:heading size="lg">Dernières réceptions</flux:heading>
            <div class="divide-y divide-ligne text-sm">
                @foreach ($bons as $b)
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2" wire:key="bon-{{ $b->id }}">
                        <span class="w-24 text-texte-doux tabular-nums">{{ $b->recu_le->format('d/m/Y') }}</span>
                        <span class="min-w-0 flex-1 basis-48 break-words">n° {{ $b->id }}, {{ $b->fournisseur ?? 'sans fournisseur' }}, {{ $b->lignes_count }} ligne{{ $b->lignes_count > 1 ? 's' : '' }}, {{ $b->auteur->nomAffiche() }}</span>
                        @php($p = $pieces[$b->id] ?? null)
                        @if ($b->estAnnule())
                            <flux:badge size="sm" data-test="bon-annule-{{ $b->id }}">Réception annulée</flux:badge>
                        @endif
                        @if ($p)
                            <flux:badge size="sm" :color="match ($p->statut->value) { 'verifie' => 'green', 'a_refaire' => 'red', default => 'zinc' }" data-test="statut-piece-{{ $b->id }}">{{ $p->ticket_perdu ? 'Ticket perdu, ' : '' }}{{ $p->statut->libelle() }}</flux:badge>
                            @if ($p->aUnFichier())
                                <flux:button size="xs" variant="ghost" icon="document-text" :href="route('justificatifs.voir', $p)" target="_blank" aria-label="Voir la pièce" />
                            @endif
                            @if ($p->statut->value !== 'verifie')
                                <flux:button size="xs" variant="ghost" wire:click="ouvrirPiece({{ $b->id }})" data-test="remplacer-piece-{{ $b->id }}">Remplacer</flux:button>
                            @endif
                        @else
                            <flux:button size="xs" variant="ghost" wire:click="ouvrirPiece({{ $b->id }})" data-test="joindre-piece-{{ $b->id }}">Joindre une pièce</flux:button>
                        @endif
                        @unless ($b->estAnnule())
                            <flux:button size="xs" variant="ghost" wire:click="annulerBon({{ $b->id }})" wire:confirm="Annuler toute la réception n° {{ $b->id }} ?" data-test="annuler-bon-{{ $b->id }}">Annuler</flux:button>
                        @endunless
                    </div>
                    @if (($pieces[$b->id] ?? null)?->motif_rejet)
                        <div class="pb-2 text-sm text-danger" data-test="motif-rejet-{{ $b->id }}">Les harpag’s demandent une autre pièce : {{ $pieces[$b->id]->motif_rejet }}</div>
                    @endif
                @endforeach
            </div>
        </flux:card>
    @endif

    <flux:modal name="piece" class="w-full max-w-md">
        <form wire:submit="joindrePiece" class="flex flex-col gap-4">
            <div>
                <flux:heading size="lg">Pièce du bon n° {{ $bonAJustifier }}</flux:heading>
                <flux:text size="sm">Photo ou PDF du ticket ou de la facture, avec son total TTC.</flux:text>
            </div>
            <flux:error name="piece" />
            @unless ($ticketPerduBon)
                <flux:input type="file" wire:model="justificatifBon" label="La pièce" accept="image/*,application/pdf" capture="environment" />
                <flux:input wire:model="ttcBon" label="Total TTC (€)" placeholder="54,20" inputmode="decimal" />
            @endunless
            <flux:checkbox wire:model.live="ticketPerduBon" label="Je n’ai plus la pièce (ticket perdu)" />
            @if ($ticketPerduBon)
                <flux:input wire:model="motifPerduBon" label="Pourquoi ?" maxlength="200" />
            @endif
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button>Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="envoyer-piece">Enregistrer la pièce</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="inconnu" class="w-full max-w-md">
        <form wire:submit="creerDepuisCode" class="flex flex-col gap-4">
            <div>
                <flux:heading size="lg">Code inconnu</flux:heading>
                <flux:text size="sm">{{ $codeInconnu }} : crée l’article, il sera reconnu au prochain scan.</flux:text>
            </div>
            <flux:error name="inconnu" />
            <flux:input wire:model="nomNouveau" label="Nom de l’article" placeholder="Triple 33 cl" required autofocus />
            <flux:input wire:model="uniteNouveau" label="Ce qu’on compte" placeholder="bouteille" />
            <div class="grid grid-cols-[1fr_6rem] gap-2">
                <flux:input wire:model="conditionnementNouveau" label="Ce code correspond à" placeholder="Caisse de 24" />
                <flux:input wire:model="unitesNouveau" label="Articles" inputmode="numeric" />
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button>Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Créer et ajouter</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
