<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="self-start max-lg:hidden" />
        <flux:heading size="xl">{{ $annonce ? 'Corriger l’annonce' : 'Nouvelle annonce' }}</flux:heading>
    </div>

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle" :heading="session('message')" role="status" data-test="message" />
    @endif
    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" role="status" data-test="erreur" />
    @endif
    @if ($enLigne)
        <flux:callout variant="warning" icon="exclamation-triangle" heading="Cette annonce est en ligne" data-test="en-ligne">
            <flux:callout.text>Tes corrections sont visibles dès que tu enregistres.</flux:callout.text>
        </flux:callout>
    @endif

    <form wire:submit="sauver" class="flex flex-col gap-6">
        <section class="bloc">
            <flux:heading>Annonce</flux:heading>
            <flux:input wire:model.blur="titre" label="Titre" maxlength="120" data-test="titre" />
            <flux:field>
                <flux:label>Texte <x-info>Écris normalement. **gras**, *italique*, une ligne qui commence par « - » pour une liste, [mot](https://adresse) pour un lien. Pas de HTML.</x-info></flux:label>
                <flux:textarea wire:model.blur="texte" rows="7" maxlength="3000" data-test="texte" />
            </flux:field>
        </section>

        <section class="bloc" data-test="images">
            <flux:heading>Images <span class="text-sm font-normal text-texte-doux">({{ $maximumImages }} au plus, en carrousel)</span></flux:heading>

            @if ($images->isNotEmpty())
                <ul class="flex flex-col gap-3" data-test="images-enregistrees">
                    @foreach ($images as $i => $image)
                        @php($retiree = in_array($image->id, $aRetirer, true))
                        <li class="flex flex-wrap items-start gap-3" wire:key="image-{{ $image->id }}" data-test="image">
                            <img src="{{ route('annonces.image', $image) }}" alt="" @class(['h-20 w-28 shrink-0 rounded-md border border-ligne bg-surface-2 object-contain', 'opacity-40' => $retiree]) loading="lazy">
                            <div class="min-w-0 flex-1 basis-48">
                                <flux:input wire:model.blur="alts.{{ $image->id }}" size="sm" placeholder="Description pour les lecteurs d’écran (facultatif)" aria-label="Description de l’image {{ $i + 1 }}" maxlength="150" :disabled="$retiree" />
                            </div>
                            <div class="flex items-center gap-1">
                                <flux:button type="button" size="sm" variant="ghost" icon="arrow-up" class="zone-tactile" wire:click="deplacer({{ $image->id }}, -1)" :disabled="$i === 0" aria-label="Monter l’image {{ $i + 1 }}" />
                                <flux:button type="button" size="sm" variant="ghost" icon="arrow-down" class="zone-tactile" wire:click="deplacer({{ $image->id }}, 1)" :disabled="$i === count($images) - 1" aria-label="Descendre l’image {{ $i + 1 }}" />
                                <flux:button type="button" size="sm" variant="ghost" wire:click="basculerRetrait({{ $image->id }})" data-test="retirer-image">{{ $retiree ? 'Garder' : 'Retirer' }}</flux:button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if (count($enAttente))
                <ul class="flex flex-col gap-3" data-test="images-en-attente">
                    @foreach ($enAttente as $rang => $fichier)
                        <li class="flex flex-wrap items-start gap-3" wire:key="attente-{{ $rang }}-{{ $fichier->getFilename() }}" data-test="image-en-attente">
                            @if ($this->vignette($rang))
                                <img src="{{ $this->vignette($rang) }}" alt="" class="h-20 w-28 shrink-0 rounded-md border border-ligne bg-surface-2 object-contain">
                            @endif
                            <div class="min-w-0 flex-1 basis-48">
                                <flux:input wire:model.blur="altEnAttente.{{ $rang }}" size="sm" placeholder="Description pour les lecteurs d’écran (facultatif)" aria-label="Description de la nouvelle image {{ $rang + 1 }}" maxlength="150" />
                                <flux:text size="sm" class="mt-1">Nouvelle, envoyée à l’enregistrement.</flux:text>
                            </div>
                            <flux:button type="button" size="sm" variant="ghost" wire:click="oublierEnAttente({{ $rang }})">Ne pas l’ajouter</flux:button>
                        </li>
                    @endforeach
                </ul>
            @endif

            <div>
                <flux:input type="file" wire:model="nouvelleImage" accept="image/jpeg,image/png,image/webp" label="Ajouter une image" data-test="ajouter-image" />
                <div wire:loading wire:target="nouvelleImage" class="mt-1 text-sm text-texte-doux" role="status">Envoi de l’image…</div>
                <flux:text size="sm" class="mt-1">Photo JPEG, PNG ou WebP. Elle est réduite et nettoyée (position GPS retirée) avant d’être gardée.</flux:text>
            </div>
        </section>

        <section class="bloc">
            <flux:heading>Affichage</flux:heading>
            <div class="flex items-center gap-1">
                <flux:switch wire:model.live="importante" label="Annonce importante" data-test="importante" />
                <x-info>Une annonce importante s’affiche à la connexion, comme la charte : chaque PG la lit et clique « J’ai lu » (une seule fois). Elle reste ensuite sur l’accueil. À garder pour ce qui compte vraiment.</x-info>
            </div>
            @if ($importante)
                <flux:text>S’affiche à la prochaine page de chaque PG visé, sauf à la caisse et au service des commandes (jamais interrompus).</flux:text>
            @endif
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input type="datetime-local" wire:model="debut" label="En ligne à partir de (facultatif)" data-test="debut" />
                <flux:input type="datetime-local" wire:model="fin" label="Jusqu’au (facultatif)" data-test="fin" />
            </div>
            <flux:text size="sm">Heure de l’école. Sans date de début, l’annonce part dès la publication ; sans date de fin, elle reste jusqu’à ce que tu la retires.</flux:text>
            @if ($annonce && $importante && $enLigne)
                <flux:checkbox wire:model="reafficher" label="Réafficher à ceux qui l’ont déjà lue" data-test="reafficher" />
            @endif
        </section>

        <section class="bloc">
            <flux:heading>Qui est visé ?</flux:heading>
            <x-choix-des-cibles :possibles="$possibles" :public="$public" />
            @if ($dejaPrevenus)
                <flux:text size="sm" data-test="deja-prevenus">Notification envoyée le {{ \App\Domaines\Amphis\Horloge::afficher($dejaPrevenus, 'd/m/Y \à H:i') }}.</flux:text>
            @else
                <flux:switch wire:model="notifier" label="Prévenir les PG visés par une notification" data-test="notifier" />
                <flux:text size="sm">Envoyée une seule fois, quand l’annonce arrive en ligne.</flux:text>
            @endif
        </section>

        <div class="flex flex-wrap items-center gap-3">
            <x-sauvegarde>
                <flux:button type="submit" x-on:click="demander()" wire:loading.attr="disabled" wire:target="sauver,publier" data-test="enregistrer">{{ $enLigne ? 'Enregistrer' : 'Enregistrer le brouillon' }}</flux:button>
            </x-sauvegarde>
            @unless ($enLigne)
                {{-- « capture » : avant l'envoi, le navigateur signale une date commencée mais pas finie (sinon elle compterait comme vide, et l'annonce partirait tout de suite). --}}
                @if ($importante)
                    <flux:button type="button" variant="primary" x-on:click.capture="$el.form.reportValidity() || $event.stopImmediatePropagation()" wire:click="publier" wire:loading.attr="disabled" wire:target="sauver,publier"
                        wire:confirm="Cette annonce importante s’affichera à chaque PG à sa prochaine page. Publier ?" data-test="publier">Publier</flux:button>
                @else
                    <flux:button type="button" variant="primary" x-on:click.capture="$el.form.reportValidity() || $event.stopImmediatePropagation()" wire:click="publier" wire:loading.attr="disabled" wire:target="sauver,publier" data-test="publier">Publier</flux:button>
                @endif
            @endunless
            <flux:button type="button" variant="ghost" icon="eye" wire:click="basculerApercu" data-test="apercu">{{ $apercu ? 'Masquer l’aperçu' : 'Aperçu' }}</flux:button>
        </div>
    </form>

    @if ($apercu)
        <section class="bloc" data-test="apercu-annonce">
            <flux:heading>Aperçu</flux:heading>
            @if ($importante)
                <flux:text>À la connexion de chaque PG :</flux:text>
                <div class="annonce-cadre" data-test="apercu-connexion">
                    <x-annonce :titre="$titre ?: 'Titre de l’annonce'" :html="$html" :images="$imagesApercu" :importante="true" :grand="true" />
                    <div class="mt-4 flex justify-end"><flux:button variant="primary" disabled>J’ai lu</flux:button></div>
                </div>
            @endif
            <flux:text>{{ $importante ? 'Puis sur l’accueil :' : 'Sur l’accueil :' }}</flux:text>
            <div class="annonce-cadre" data-test="apercu-accueil">
                <x-annonce :titre="$titre ?: 'Titre de l’annonce'" :html="$html" :images="$imagesApercu" :importante="$importante" />
            </div>
        </section>
    @endif
</div>
