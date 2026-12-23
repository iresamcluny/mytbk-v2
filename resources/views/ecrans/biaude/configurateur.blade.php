{{--
    « Ma biaude en 3D » : la biaude au centre, ses éléments à gauche (en bas sur
    téléphone), la bulle de l'élément choisi à droite (en bas sur téléphone).

    Tout se passe dans le navigateur : resources/js/biaude.js. Styles :
    resources/css/biaude.css.
--}}
<div class="flex min-h-full flex-col lg:h-full">
    @if (! $installe)
        <div class="flex flex-col gap-6 p-6" data-test="biaude-absente">
            <flux:heading size="xl">Ma biaude en 3D</flux:heading>
            <flux:callout icon="information-circle" heading="La biaude n’est pas encore installée sur ce serveur.">
                Un admin doit y déposer le modèle 3D.
                @can('reglages-avances')
                    <a href="{{ route('admin.biaude') }}" class="lien-action" wire:navigate data-test="deposer-le-modele">Le déposer maintenant<flux:icon.chevron-right class="size-5 shrink-0" /></a>
                @endcan
            </flux:callout>
            <div class="max-lg:hidden"><x-bouton-retour /></div>
        </div>
    @else
        <div
            wire:ignore
            x-data="biaude(@js($options))"
            x-on:keydown.escape.window="fermer()"
            x-on:resize.window.debounce.150ms="replacer()"
            class="biaude"
            data-sans-glissement
            data-sans-rafraichir
            data-test="biaude"
        >
            <div class="biaude-scene">
                <canvas x-ref="scene" tabindex="0" role="img" aria-label="Biaude en 3D. Glisse, ou utilise les flèches du clavier, pour la tourner."></canvas>
            </div>
            <p class="biaude-chargement" role="status" x-show="chargement" x-text="chargement"></p>
            <div class="biaude-etiquette" x-show="etiquette.texte" x-cloak x-text="etiquette.texte" x-bind:style="{ left: etiquette.x + 14 + 'px', top: etiquette.y + 14 + 'px' }" aria-hidden="true"></div>

            <header class="biaude-entete">
                <x-bouton-retour class="max-lg:hidden" />
                <h1 class="biaude-titre">Ma biaude en 3D</h1>
                <div class="biaude-boutons" role="group" aria-label="Affichage">
                    <button type="button" class="biaude-bouton" x-on:click="changerDeMode(false)" x-bind:aria-pressed="! rendu">Modifier</button>
                    <button type="button" class="biaude-bouton" x-on:click="changerDeMode(true)" x-bind:aria-pressed="rendu" data-test="mode-rendu">Admirer</button>
                </div>
            </header>

            <div class="biaude-bas">
                {{-- ============ Bulle de l'élément choisi ============ --}}
                <section class="biaude-bulle" x-ref="bulle" x-show="bulle" x-cloak role="dialog" aria-labelledby="biaude-bulle-titre" data-test="bulle">
                    <div class="biaude-bulle-entete" x-on:pointerdown="prendre($event)" x-on:pointermove="deplacer($event)" x-on:pointerup="lacher()" x-on:pointercancel="lacher()">
                        <h2 id="biaude-bulle-titre" class="min-w-0 flex-1 font-semibold" x-text="titre"></h2>
                        <flux:button variant="ghost" size="sm" icon="x-mark" class="zone-tactile" x-on:click="fermer()" aria-label="Fermer" data-test="fermer-bulle" />
                    </div>

                    <div class="biaude-bulle-corps">
                        <div class="flex flex-col gap-4" x-show="bulle === 'moutarde'">
                            <canvas x-ref="apercu_moutarde" class="biaude-apercu" role="img" aria-label="Aperçu de la moutarde"></canvas>
                            <flux:input x-model="moutarde.buque" label="Buque" maxlength="30" autocomplete="off" data-test="buque" />
                            <flux:select x-model="moutarde.policeBuque" label="Police de la buque">
                                <template x-for="police in policesBuque" x-bind:key="police"><option x-bind:value="police" x-text="police" x-bind:selected="police === moutarde.policeBuque"></option></template>
                            </flux:select>
                            <label class="biaude-reglage">Taille de la buque <input type="range" min="40" max="130" x-model.number="moutarde.tailleBuque"></label>
                            <flux:input x-model="moutarde.fams" label="Fam’s" maxlength="12" autocomplete="off" data-test="fams" />
                            <flux:select x-model="moutarde.policeFams" label="Police de la fam’s">
                                <template x-for="police in policesFams" x-bind:key="police"><option x-bind:value="police" x-text="police" x-bind:selected="police === moutarde.policeFams"></option></template>
                            </flux:select>
                            <label class="biaude-reglage">Taille de la fam’s <input type="range" min="40" max="130" x-model.number="moutarde.tailleFams"></label>
                            <flux:input type="file" label="Ajouter une police pour la buque" accept=".ttf,.otf,.woff,.woff2" x-on:change="importerPolice('policeBuque', $event)" />
                            <flux:input type="file" label="Ajouter une police pour la fam’s" accept=".ttf,.otf,.woff,.woff2" x-on:change="importerPolice('policeFams', $event)" />
                        </div>

                        <div class="flex flex-col gap-4" x-show="bulle === 'zados'">
                            <canvas x-ref="apercu_zados" class="biaude-apercu biaude-apercu-haut" role="img" aria-label="Aperçu du zados"></canvas>
                            <flux:input type="file" label="Image du zados (PNG ou JPG, en hauteur)" accept="image/png,image/jpeg,image/webp" x-on:change="importerImage('zados', $event)" data-test="image-zados" />
                            <flux:select x-model="cadrage" label="Cadrage">
                                <flux:select.option value="remplir">Remplir (l’image est recadrée)</flux:select.option>
                                <flux:select.option value="ajuster">Image entière</flux:select.option>
                                <flux:select.option value="etirer">Étirer</flux:select.option>
                            </flux:select>
                            <div class="flex flex-wrap gap-2">
                                <flux:button x-on:click="pivoterLeZados()" x-show="portees.zados">Pivoter</flux:button>
                                <flux:button x-on:click="retirer('zados')" x-show="portees.zados">Retirer</flux:button>
                                <flux:button x-on:click="remettreLExemple('zados')" x-show="! portees.zados && aUnExemple('zados')">Remettre l’exemple</flux:button>
                            </div>
                        </div>

                        @foreach (['col' => 'Image du col (d’une pointe à l’autre)', 'rallonge' => 'Image de la rallonge (son milieu tombe au milieu du dos)'] as $piece => $libelle)
                            <div class="flex flex-col gap-4" x-show="bulle === '{{ $piece }}'">
                                <canvas x-ref="apercu_{{ $piece }}" class="biaude-apercu" role="img" aria-label="Aperçu"></canvas>
                                <flux:input type="file" :label="$libelle" accept="image/png,image/jpeg,image/webp" x-on:change="importerImage('{{ $piece }}', $event)" data-test="image-{{ $piece }}" />
                                <div class="flex flex-wrap gap-2">
                                    <flux:button x-on:click="retirer('{{ $piece }}')" x-show="portees.{{ $piece }}">Retirer</flux:button>
                                    <flux:button x-on:click="remettreLExemple('{{ $piece }}')" x-show="! portees.{{ $piece }} && aUnExemple('{{ $piece }}')">Remettre l’exemple</flux:button>
                                </div>
                            </div>
                        @endforeach

                        <div class="flex flex-col gap-4" x-show="bulle === 'sauvegardes'">
                            <form class="flex flex-col gap-3" x-on:submit.prevent="enregistrer()" data-sans-garde>
                                <flux:input x-model="nom" label="Nom de l’apparence" maxlength="40" autocomplete="off" data-test="nom-apparence" />
                                <p class="text-sm text-texte-doux">Enregistrée sur ton compte : tu la retrouves sur tous tes appareils. Le même nom remplace l’ancienne. Les polices que tu importes restent sur cet appareil.</p>
                                <flux:button type="submit" variant="primary" x-bind:disabled="enregistrement" data-test="enregistrer-apparence">Enregistrer</flux:button>
                            </form>
                            <div class="flex flex-col gap-2 border-l-2 border-ligne pl-3" x-show="aReprendre > 0" data-test="reprendre">
                                <p class="text-sm"><span x-text="aReprendre"></span> apparence(s) enregistrée(s) sur cet appareil avant : reprends-les sur ton compte.</p>
                                <flux:button x-on:click="reprendre()" x-bind:disabled="enregistrement" data-test="reprendre-bouton">Reprendre sur mon compte</flux:button>
                            </div>
                            <p class="text-sm text-texte-doux" x-show="apparences.length === 0">Pas encore d’apparence : donne un nom à celle affichée pour la garder.</p>
                            <ul class="flex flex-col divide-y divide-ligne">
                                <template x-for="a in apparences" x-bind:key="a.id">
                                    <li class="flex flex-wrap items-center gap-2 py-2" data-test="apparence">
                                        <div class="min-w-0 flex-1 basis-32">
                                            <div class="font-medium break-words" x-text="a.nom"></div>
                                            <div class="text-xs text-texte-doux" x-text="a.date"></div>
                                        </div>
                                        <flux:button x-on:click="charger(a.id)">Afficher</flux:button>
                                        <flux:button variant="ghost" x-on:click="supprimer(a.id, a.nom)"><span x-text="aConfirmer === a.id ? 'Confirmer' : 'Supprimer'"></span></flux:button>
                                        <flux:button variant="ghost" x-show="aConfirmer === a.id" x-on:click="aConfirmer = null" data-test="annuler-suppression">Annuler</flux:button>
                                    </li>
                                </template>
                            </ul>
                        </div>

                        <p class="text-sm" role="status" x-text="message" x-show="message" data-test="message"></p>
                    </div>
                </section>

                {{-- ============ Éléments, puis vues ============ --}}
                <nav class="biaude-elements sans-barre" aria-label="Éléments de la biaude" x-show="! rendu">
                    @foreach (['moutarde' => 'Moutarde', 'zados' => 'Zados', 'col' => 'Col de prom’s', 'rallonge' => 'Rallonge', 'sauvegardes' => 'Apparences'] as $cle => $nom)
                        <button type="button" class="biaude-element appui" data-piece="{{ $cle }}" x-on:click="ouvrir('{{ $cle }}')" x-bind:aria-pressed="bulle === '{{ $cle }}'">
                            @if ($cle === 'sauvegardes')
                                <flux:icon.bookmark variant="mini" aria-hidden="true" />
                            @else
                                <span class="biaude-pastille" data-couleur="{{ $cle }}" aria-hidden="true"></span>
                            @endif
                            {{ $nom }}
                        </button>
                    @endforeach
                </nav>
                <div class="biaude-boutons biaude-vues sans-barre" role="group" aria-label="Vues" x-show="vues.length">
                    <template x-for="vue in vues" x-bind:key="vue.nom">
                        <button type="button" class="biaude-bouton" x-on:click="choisirLaVue(vue)" x-text="vue.nom"></button>
                    </template>
                </div>
            </div>
        </div>
    @endif
</div>
