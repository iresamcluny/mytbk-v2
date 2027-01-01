{{--
    Gestion des consos d'un bar (§ 5 bis) : les tuiles de la caisse, leurs
    groupes et les groupes de prix. Logique : App\Domaines\Caisse\GestionConsos.
--}}
<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <x-bouton-retour class="max-lg:hidden" />
            <flux:heading size="xl">Consos de {{ $bar->nom }} <x-info tuto="modifier-une-conso" /></flux:heading>
            <flux:text>Ce qui s’affiche en caisse : ordre, couleur, image, raccourci, favoris et groupes. Glisse une conso par sa poignée pour la ranger. Une conso vendue ne se supprime pas, on la masque.</flux:text>
        </div>
        <div class="flex gap-2">
            @if ($peutBuquer)
                <flux:button :href="route('service.caisse')" wire:navigate icon="shopping-bag">Voir la caisse</flux:button>
            @endif
            <flux:button variant="primary" icon="plus" wire:click="editer" data-test="nouvelle-conso">Nouvelle conso</flux:button>
        </div>
    </div>

    @if (session('message'))
        <div class="message-action" role="status">
            <flux:callout icon="check-circle" data-test="message">
                <flux:callout.heading>{{ session('message') }}</flux:callout.heading>
                @if ($derniereMasquee)
                    <x-slot name="actions">
                        <flux:button size="sm" wire:click="reafficher({{ $derniereMasquee }})" data-test="annuler-masquage">Annuler</flux:button>
                    </x-slot>
                @endif
            </flux:callout>
        </div>
    @endif

    @if ($sansVente->isNotEmpty())
        <flux:callout icon="light-bulb" variant="warning">
            <flux:callout.heading>{{ $sansVente->count() }} conso{{ $sansVente->count() > 1 ? 's' : '' }} sans vente depuis {{ $joursSansVente }} jours</flux:callout.heading>
            <flux:callout.text>
                Les masquer allège la caisse. Tu pourras les réafficher à tout moment.
                <span class="mt-2 flex flex-wrap gap-2">
                    @foreach ($sansVente as $p)
                        <flux:button size="xs" wire:click="masquer({{ $p->id }})" icon="eye-slash">{{ $p->nom }}</flux:button>
                    @endforeach
                </span>
            </flux:callout.text>
        </flux:callout>
    @endif

    {{-- ============ Les tuiles en vente, par groupe, dans l'ordre de la caisse ============ --}}
    <div class="flex flex-col gap-4" x-data="repliables">
        <div class="flex flex-wrap items-center gap-2">
            <flux:heading size="lg" class="mr-auto">En caisse ({{ $enVente->count() }})</flux:heading>
            @if ($enVente->isNotEmpty())
                <div class="w-full sm:w-64">
                    <flux:input size="sm" icon="magnifying-glass" placeholder="Chercher une conso" aria-label="Chercher une conso" x-model="q" x-on:keydown.escape="q = ''" data-test="recherche-consos" />
                </div>
                <flux:button size="sm" variant="ghost" x-show="q === ''" x-on:click="toutEstReplie() ? toutDeplier() : toutReplier()" x-text="toutEstReplie() ? 'Tout déplier' : 'Tout replier'" data-test="tout-replier">Tout replier</flux:button>
            @endif
        </div>

        @forelse ($sections as $section)
            <div wire:key="section-{{ $section['cle'] }}" x-show="aUneCorrespondance(@js($section['textes']))">
                <x-repli :cle="$section['cle']" :titre="$section['titre']" :compte="$section['produits']->count()">
                    <div class="divide-y divide-ligne" wire:sort="ranger">
                        @foreach ($section['produits'] as $p)
                            <div class="flex flex-wrap items-center gap-4 py-2.5" wire:key="conso-{{ $p->id }}" wire:sort:item="{{ $p->id }}" data-test="ligne-conso" x-show="correspond(@js($section['textes'][$loop->index]))">
                                {{-- La poignée : elle seule déplace la ligne, le reste de la page défile au doigt.
                                     Pendant une recherche, des lignes sont cachées : on ne range pas. --}}
                                <button type="button" wire:sort:handle x-show="q === ''" data-sans-glissement
                                    x-on:keydown.up.prevent="$wire.deplacer({{ $p->id }}, -1)" x-on:keydown.down.prevent="$wire.deplacer({{ $p->id }}, 1)"
                                    class="poignee -mx-2 flex size-11 shrink-0 cursor-grab touch-none select-none items-center justify-center rounded-md text-texte-doux"
                                    aria-label="Déplacer {{ $p->nom }} (glisser, ou flèches haut et bas)" data-test="poignee-conso">
                                    <flux:icon.bars-3 variant="mini" />
                                </button>
                                <x-apercu-tuile :nom="$p->nom" :prix="$p->prixAffiche()" :couleur="$p->couleur" :touche="$p->touche" :favori="$p->favori" :image="$p->adresseImage()" />
                                <div class="min-w-40 flex-1 text-sm">
                                    <div class="text-texte-doux">
                                        {{ $p->groupePrix ? 'Palier '.$p->groupePrix->nom : '' }}
                                        @if ($p->estAlcoolisee()) {{ $p->groupePrix ? '·' : '' }} {{ str_replace('.', ',', $p->degre_dixiemes / 10) }} %, {{ $p->volume_cl }} cl @endif
                                    </div>
                                    @if ($marges[$p->id])
                                        <div class="text-xs text-texte-doux tabular-nums">Coût {{ \App\Domaines\Argent\Montant::formater($marges[$p->id]['cout']) }}, marge {{ \App\Domaines\Argent\Montant::formater($marges[$p->id]['marge']) }}</div>
                                    @endif
                                </div>
                                <div class="flex gap-1">
                                    <flux:button size="sm" wire:click="editer({{ $p->id }})" data-test="modifier-conso">Modifier</flux:button>
                                    <flux:button size="sm" variant="ghost" icon="eye-slash" wire:click="masquer({{ $p->id }})" aria-label="Masquer">Masquer</flux:button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </x-repli>
            </div>
        @empty
            <div class="py-8 text-center text-sm text-texte-doux">Aucune conso en caisse. Commence par « Nouvelle conso ».</div>
        @endforelse

        @if ($sections->isNotEmpty())
            <div class="py-6 text-center text-sm text-texte-doux" x-show="q !== '' && !aUneCorrespondance(@js($tousTextes))" x-cloak data-test="aucun-resultat">
                Aucune conso ne correspond à « <span x-text="q"></span> ».
            </div>
        @endif

        @if ($masquees->isNotEmpty())
            <x-repli cle="masquees" titre="Masquées" :compte="$masquees->count()" ferme>
                <div class="flex flex-wrap gap-2 pb-2">
                    @foreach ($masquees as $p)
                        <flux:button size="sm" icon="eye" wire:click="reafficher({{ $p->id }})" wire:key="masquee-{{ $p->id }}">{{ $p->nom }}</flux:button>
                    @endforeach
                </div>
            </x-repli>
        @endif

        {{-- ============ Groupes de tuiles ============ --}}
        <x-repli cle="groupes" titre="Groupes de tuiles" :compte="$groupes->sum(fn ($g) => 1 + $g->sousGroupes->count())" ferme>
            <div class="flex flex-col gap-4 pb-2">
                <flux:error name="groupe" />

                <ul class="flex flex-col gap-1">
                    @foreach ($groupes as $g)
                        @foreach ([$g, ...$g->sousGroupes] as $item)
                            <li class="flex items-center gap-2 {{ $item->parent_id ? 'pl-6' : '' }}" wire:key="groupe-{{ $item->id }}">
                                @if ($groupeRenomme === $item->id)
                                    <form wire:submit="enregistrerNomGroupe" class="flex flex-1 gap-2">
                                        <div class="flex-1"><flux:input size="sm" wire:model="nomGroupe" aria-label="Nom du groupe" autofocus x-on:keydown.escape="$wire.set('groupeRenomme', null)" /></div>
                                        <flux:button size="sm" type="submit" variant="primary">Renommer</flux:button>
                                        <flux:button size="sm" wire:click="$set('groupeRenomme', null)">Annuler</flux:button>
                                    </form>
                                @else
                                    <span class="flex-1 text-sm {{ $item->parent_id ? '' : 'font-medium' }}">{{ $item->nom }}</span>
                                    <flux:button size="xs" variant="subtle" icon="chevron-up" wire:click="deplacerGroupe({{ $item->id }}, -1)" aria-label="Monter" />
                                    <flux:button size="xs" variant="subtle" icon="chevron-down" wire:click="deplacerGroupe({{ $item->id }}, 1)" aria-label="Descendre" />
                                    <flux:button size="xs" variant="subtle" icon="pencil" wire:click="renommerGroupe({{ $item->id }})" aria-label="Renommer" />
                                    <flux:button size="xs" variant="subtle" icon="trash" wire:click="supprimerGroupe({{ $item->id }})" wire:confirm="Supprimer le groupe {{ $item->nom }} ?" aria-label="Supprimer" />
                                @endif
                            </li>
                        @endforeach
                    @endforeach
                </ul>

                <form wire:submit="creerGroupe" class="flex flex-wrap items-end gap-2">
                    <div class="min-w-32 flex-1"><flux:input size="sm" wire:model="nouveauGroupe" label="Nouveau groupe" placeholder="Softs" /></div>
                    <div class="w-44"><flux:select size="sm" wire:model="parentNouveauGroupe" label="Dans">
                        <option value="">(premier niveau)</option>
                        @foreach ($groupes as $g)
                            <option value="{{ $g->id }}">{{ $g->nom }}</option>
                        @endforeach
                    </flux:select></div>
                    <flux:button size="sm" type="submit">Ajouter</flux:button>
                </form>
            </div>
        </x-repli>

        {{-- ============ Groupes de prix (paliers) ============ --}}
        <x-repli cle="paliers" titre="Groupes de prix" :compte="$paliers->count()" ferme>
            <x-slot:info>
                <x-info>Un palier fixe le prix de toutes ses consos : on change le palier, elles suivent.</x-info>
            </x-slot:info>
            <div class="flex flex-col gap-4 pb-2">
                <flux:error name="palier" />

                <ul class="flex flex-col gap-2">
                    @foreach ($paliers as $palier)
                        <li class="flex items-center gap-2" wire:key="palier-{{ $palier->id }}">
                            <span class="flex-1 text-sm"><span class="font-medium">{{ $palier->nom }}</span>, {{ $palier->produits_count }} conso{{ $palier->produits_count > 1 ? 's' : '' }}</span>
                            <form wire:submit="changerPrixPalier({{ $palier->id }})" class="flex gap-2">
                                <div class="w-24"><flux:input size="sm" wire:model="prixPaliers.{{ $palier->id }}" :placeholder="number_format($palier->prix_centimes / 100, 2, ',', '')" /></div>
                                <flux:button size="sm" type="submit">Changer</flux:button>
                            </form>
                            <flux:button size="xs" variant="subtle" icon="trash" wire:click="supprimerPalier({{ $palier->id }})" wire:confirm="Supprimer le palier {{ $palier->nom }} ? Ses consos gardent leur prix actuel." aria-label="Supprimer" />
                        </li>
                    @endforeach
                </ul>

                <form wire:submit="creerPalier" class="flex flex-wrap items-end gap-2">
                    <div class="min-w-32 flex-1"><flux:input size="sm" wire:model="nouveauPalier" label="Nouveau palier" placeholder="Snacks à 0,30" /></div>
                    <div class="w-24"><flux:input size="sm" wire:model="prixNouveauPalier" label="Prix" placeholder="0,30" /></div>
                    <flux:button size="sm" type="submit">Ajouter</flux:button>
                </form>
            </div>
        </x-repli>
    </div>

    {{-- ============ Fiche d'une conso ============ --}}
    <flux:modal name="conso" class="w-full max-w-2xl">
        <form wire:submit="enregistrer" class="flex flex-col gap-5" x-data>
            <div class="flex items-start justify-between gap-4">
                <div>
                    <flux:heading size="lg">{{ $produitEdite ? 'Modifier la conso' : 'Nouvelle conso' }}</flux:heading>
                    <flux:text size="sm">Aperçu de la tuile :</flux:text>
                </div>
                <x-apercu-tuile
                    :nom="$nom ?: 'Nom'"
                    :prix="$prix !== '' ? $prix.' €' : '—'"
                    :couleur="$couleur"
                    :touche="$touche"
                    :favori="$favori"
                    :image="$imageApercu"
                />
            </div>

            <flux:error name="fiche" />

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model.live.debounce.300ms="nom" label="Nom" placeholder="Blonde pression" required />
                <flux:input wire:model.live.debounce.300ms="prix" label="Prix (€)" placeholder="2,50" inputmode="decimal" :disabled="$groupePrixId !== ''" :description="$groupePrixId !== '' ? 'Fixé par le groupe de prix.' : null" />

                <flux:select wire:model="groupeId" label="Groupe de tuiles">
                    <option value="">Sans groupe</option>
                    @foreach ($groupes as $g)
                        <option value="{{ $g->id }}">{{ $g->nom }}</option>
                        @foreach ($g->sousGroupes as $sg)
                            <option value="{{ $sg->id }}">{{ $g->nom }} › {{ $sg->nom }}</option>
                        @endforeach
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="groupePrixId" label="Groupe de prix">
                    <option value="">Aucun (prix propre)</option>
                    @foreach ($paliers as $palier)
                        <option value="{{ $palier->id }}">{{ $palier->nom }} ({{ number_format($palier->prix_centimes / 100, 2, ',', '') }} €)</option>
                    @endforeach
                </flux:select>

                <flux:input wire:model="degre" label="Degré d’alcool (%)" placeholder="0 = sans alcool" inputmode="decimal" />
                <flux:input wire:model="volume" label="Volume (cl)" placeholder="25" inputmode="numeric" description="Obligatoire pour l’alcool (alcoolémie)." />

                <div class="sm:col-span-2"><flux:input wire:model="motsCles" label="Mots-clés pour la recherche" placeholder="kro, pils" /></div>
            </div>

            <div class="flex flex-col gap-2">
                <flux:label>Couleur de la tuile</flux:label>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" wire:click="$set('couleur', '')" @class(['flex size-8 items-center justify-center rounded-full border border-ligne text-texte-doux', 'ring-2 ring-texte ring-offset-2 ring-offset-surface' => $couleur === '']) aria-label="Sans couleur">
                        <flux:icon.no-symbol variant="micro" />
                    </button>
                    @foreach ($couleurs as $code => $libelle)
                        <button type="button" wire:click="$set('couleur', '{{ $code }}')" @class(['size-8 rounded-full', 'ring-2 ring-texte ring-offset-2 ring-offset-surface' => strtolower($couleur) === $code]) style="background-color: {{ $code }}" aria-label="{{ $libelle }}" title="{{ $libelle }}"></button>
                    @endforeach
                    <label class="flex items-center gap-2 text-sm text-texte-doux">
                        <input type="color" wire:model.live="couleur" class="size-8 cursor-pointer rounded border border-ligne bg-transparent" />
                        Autre
                    </label>
                </div>
            </div>

            <div class="flex flex-col gap-2">
                <div class="flex items-center gap-1">
                    <flux:label>Image de la tuile</flux:label>
                    <x-info>Le logo de la bière ou une photo du produit, pour repérer la tuile d’un coup d’œil. Facultatif. L’image est réduite et nettoyée avant d’être gardée ; un logo carré, sur fond uni, rend le mieux.</x-info>
                </div>
                @if ($nouvelleImage)
                    <div class="flex flex-wrap items-center gap-2 text-sm" data-test="image-choisie">
                        <span class="text-texte-doux">Nouvelle image choisie, gardée à l’enregistrement.</span>
                        <flux:button type="button" size="sm" variant="ghost" wire:click="oublierNouvelleImage">Ne pas la mettre</flux:button>
                    </div>
                @elseif ($aUneImage)
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <span class="text-texte-doux">{{ $retirerImage ? 'L’image sera retirée à l’enregistrement.' : 'Cette tuile a une image.' }}</span>
                        <flux:button type="button" size="sm" variant="ghost" wire:click="basculerRetraitImage" data-test="retirer-image">{{ $retirerImage ? 'Annuler' : 'Retirer l’image' }}</flux:button>
                    </div>
                @endif
                <flux:input type="file" wire:model="nouvelleImage" accept="image/jpeg,image/png,image/webp" aria-label="{{ $aUneImage ? 'Changer l’image de la tuile' : 'Choisir une image pour la tuile' }}" data-test="choisir-image" />
                <div wire:loading wire:target="nouvelleImage" class="text-sm text-texte-doux" role="status">Envoi de l’image…</div>
                <flux:error name="image" />
                <flux:error name="nouvelleImage" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model.live="touche" label="Raccourci clavier">
                    <option value="">Aucun</option>
                    @foreach ($touches as $t)
                        <option value="{{ $t }}">{{ $t }}{{ isset($touchesPrises[$t]) && $touchesPrises[$t] !== $nom ? ' (pris par '.$touchesPrises[$t].')' : '' }}</option>
                    @endforeach
                </flux:select>
                <div class="flex items-end pb-2">
                    <flux:switch wire:model.live="favori" label="Favori (onglet « Favoris » de la caisse)" />
                </div>
            </div>

            @if (! $produitEdite)
                <div class="flex flex-col gap-1">
                    <flux:switch wire:model="suivreEnStock" label="Ajouter au stock" data-test="suivre-en-stock" />
                    <flux:text size="sm">Crée un article du même nom, une vente en retire un. Rien n’est créé pour une pression reliée à un fût, ni si tu choisis le stock consommé ci-dessous. À décocher pour une pression ou un service.</flux:text>
                </div>
            @endif

            @if ($articles->isNotEmpty())
                <div class="flex flex-col gap-2">
                    <flux:label>Stock consommé à chaque vente</flux:label>
                    <flux:text size="sm">Une bouteille consomme 1 bouteille. Une pression ne consomme rien : le fût se décompte à la percussion.</flux:text>
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($articles as $a)
                            <label class="flex items-center gap-2 text-sm" wire:key="compo-{{ $a->id }}">
                                <input type="number" min="0" max="999" wire:model="composition.{{ $a->id }}" placeholder="0" class="w-16 rounded-md border border-ligne bg-transparent px-2 py-1 text-right tabular-nums" />
                                {{ $a->nom }}
                            </label>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($futs->isNotEmpty())
                <flux:select wire:model="futId" label="Pression ou pinte : de quel fût ?" data-test="choix-fut">
                    <flux:select.option value="">Aucun (ce n’est pas une pression)</flux:select.option>
                    @foreach ($futs as $f)
                        <flux:select.option value="{{ $f->id }}">{{ $f->nom }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:text size="sm" class="-mt-2">Chaque vente retire le volume de la conso (champ « volume ») du fût en perce. La caisse affiche ce qu’il reste.</flux:text>
            @endif

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button>Annuler</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="enregistrer-conso">Enregistrer</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
