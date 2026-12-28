{{--
    « Ma Biaude » : la biaude au centre, ses éléments à gauche (en bas sur
    téléphone), la bulle de l'élément choisi à droite (en bas sur téléphone).

    Le dessin et la 3D se passent dans le navigateur : resources/js/biaude.js. Styles :
    resources/css/biaude.css. Morceaux : _actions (à droite), _admirer (mannequin,
    décor), _fenetres (partage, vidéo, démarrage…) et _photo.
--}}
@php
    // Sur téléphone, les éléments sont rangés en onglets ; certains vont dans deux.
    $onglets = array_map(\Illuminate\Support\Js::from(...), [
        'moutarde' => ['dos'], 'zados' => ['dos'], 'gris' => ['devant', 'dos'], 'col' => ['dos'], 'rallonge' => ['devant', 'dos'],
        'fanaux' => ['bras'], 'bande' => ['devant'], 'manches' => ['bras'], 'poches' => ['devant'],
        'galons' => ['deco', 'bras'], 'patchs' => ['deco'], 'sauvegardes' => ['miennes'],
    ]);
@endphp
<div class="flex min-h-full flex-col lg:h-full">
    @assets
        @vite('resources/js/biaude.js')
    @endassets

    @if (! $installe)
        <div class="flex flex-col gap-6 p-6" data-test="biaude-absente">
            <flux:heading size="xl">Ma Biaude</flux:heading>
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
            x-on:keydown.escape.window="echapper()"
            x-on:resize.window.debounce.150ms="replacer()"
            x-on:keydown.window="raccourci($event)"
            x-on:input="noterBientot($event)"
            x-on:change="noterBientot($event)"
            x-on:click="noterBientot($event)"
            x-on:pointerup="noterBientot($event)"
            x-bind:data-rendu="rendu"
            x-bind:data-realite="realite"
            x-bind:data-sans-boutons="sansBoutons"
            x-bind:data-bulle="bulle !== null"
            class="biaude"
            data-sans-glissement
            data-sans-rafraichir
            data-test="biaude"
        >
            {{-- Le modèle se télécharge tout de suite, pendant que la page se prépare. --}}
            <link rel="preload" as="fetch" href="{{ $options['fichiers']['modele'] }}" crossorigin>
            <video x-ref="camera" class="biaude-camera" x-show="realite" x-cloak playsinline muted aria-hidden="true"></video>
            <div class="biaude-scene">
                <canvas x-ref="scene" x-on:click="cacherLesBoutons()" x-on:pointerdown="vueChoisie = null" tabindex="0" role="img" aria-label="Biaude en 3D. Glisse, ou utilise les flèches du clavier, pour la tourner."></canvas>
            </div>
            <p class="biaude-chargement" role="status" x-show="chargement" x-text="chargement"></p>
            <div class="biaude-etiquette" x-show="etiquette.texte" x-cloak x-text="etiquette.texte" x-bind:style="{ left: etiquette.x + 14 + 'px', top: etiquette.y + 14 + 'px' }" aria-hidden="true"></div>

            <header class="biaude-entete" x-ref="entete">
                <x-bouton-retour class="max-lg:hidden" />
                <h1 class="biaude-titre">Ma Biaude</h1>
                @if ($options['partages']['zagrisoscope'])
                    <a href="{{ $options['partages']['zagrisoscope'] }}" wire:navigate class="biaude-zagrisoscope" data-test="zagrisoscope"><flux:icon.user-group variant="mini" aria-hidden="true" /><span class="biaude-zagrisoscope-nom">Zagrisoscope</span></a>
                @endif
                <div class="biaude-boutons" role="group" aria-label="Affichage">
                    <button type="button" class="biaude-bouton" x-on:click="changerDeMode(false)" x-bind:aria-pressed="! rendu">Modifier</button>
                    <button type="button" class="biaude-bouton" x-on:click="changerDeMode(true)" x-bind:aria-pressed="rendu" data-test="mode-rendu">Admirer</button>
                </div>
            </header>
            @include('ecrans.biaude._actions')

            <div class="biaude-bas" x-ref="bas">
                {{-- ============ Bulle de l'élément choisi ============ --}}
                <section class="biaude-bulle" x-ref="bulle" x-show="bulle && ! depliee" x-bind:data-depart="bulleSEnVa" x-bind:data-hauteur="hauteur" x-cloak role="dialog" aria-labelledby="biaude-bulle-titre" data-test="bulle">
                    <button type="button" class="biaude-poignee" x-on:pointerdown="tirerLePanneau($event)" x-on:pointerup="lacherLePanneau($event)" x-on:keydown.up.prevent="changerDeHauteur(1)" x-on:keydown.down.prevent="changerDeHauteur(-1)" aria-label="Changer la hauteur du panneau (flèches haut et bas)" data-test="poignee"></button>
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
                            <label class="biaude-reglage">Taille de la buque <input type="range" min="40" max="130" x-model.number="moutarde.tailleBuque"><output class="biaude-valeur" aria-hidden="true" x-text="moutarde.tailleBuque"></output></label>
                            <flux:input x-model="moutarde.fams" label="Fam’s" maxlength="12" autocomplete="off" data-test="fams" />
                            <flux:select x-model="moutarde.policeFams" label="Police de la fam’s">
                                <template x-for="police in policesFams" x-bind:key="police"><option x-bind:value="police" x-text="police" x-bind:selected="police === moutarde.policeFams"></option></template>
                            </flux:select>
                            <label class="biaude-reglage">Taille de la fam’s <input type="range" min="40" max="130" x-model.number="moutarde.tailleFams"><output class="biaude-valeur" aria-hidden="true" x-text="moutarde.tailleFams"></output></label>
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

                        <div class="flex flex-col gap-4" x-show="bulle === 'gris'">
                            @include('ecrans.biaude._zones', ['test' => 'zone'])
                            <h3 class="font-semibold" x-text="nomDeLaZone" data-test="nom-zone"></h3>
                            <canvas x-ref="apercu_zone" class="biaude-apercu biaude-apercu-zone" role="img" aria-label="Aperçu de la zone"></canvas>
                            <div class="biaude-palette" role="group" aria-label="Couleur unie">
                                @foreach (\App\Domaines\Biaude\Bandes::COULEURS as $cle => [$libelle, $code])
                                    <button type="button" class="biaude-couleur" style="background: {{ $code }}" title="{{ $libelle }}" aria-label="{{ $libelle }}" x-on:click="colorerLaZone('{{ $code }}')" x-bind:aria-pressed="zones[zone].couleur === '{{ $code }}'" data-test="couleur-zone-{{ $cle }}"></button>
                                @endforeach
                            </div>
                            <label class="biaude-reglage">Couleur précise <input type="color" x-bind:value="zones[zone].couleur ?? '#8e8e8c'" x-on:input="colorerLaZone($event.target.value)" data-test="couleur-zone"></label>
                            <flux:input type="file" label="Ou une image" accept="image/png,image/jpeg,image/webp" x-on:change="importerImage('zone_' + zone, $event)" data-test="image-zone" />
                            <div class="biaude-choix" role="group" aria-label="Cadrage de l’image" x-show="portees['zone_' + zone]">
                                @foreach (['remplir' => 'Remplir', 'ajuster' => 'Entière', 'etirer' => 'Étirer'] as $cle => $libelle)
                                    <button type="button" class="biaude-bouton" x-on:click="cadrerLaZone('{{ $cle }}')" x-bind:aria-pressed="zones[zone].cadrage === '{{ $cle }}'">{{ $libelle }}</button>
                                @endforeach
                            </div>
                            <div class="flex flex-wrap gap-2" x-show="zoneRemplie">
                                <flux:button x-show="aUnAutreCote" x-on:click="copierLaZone()" data-test="copier-zone">Copier en miroir sur l’autre côté</flux:button>
                                <flux:button x-on:click="griserLaZone()" data-test="griser-zone">Remettre en gris</flux:button>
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

                        <div class="flex flex-col gap-4" x-show="bulle === 'fanaux'">
                            <flux:switch x-model="fanaux.portes" label="Porter les fanals" data-test="porter-fanaux" />
                            <flux:switch x-model="fanaux.bouts" label="Bouts de manche noirs" data-test="bouts-de-manche" />
                            <div class="flex flex-col gap-4" x-show="fanaux.portes">
                                <div class="biaude-choix" role="group" aria-label="Fanal à régler">
                                    @foreach (['gauche' => 'Gauche', 'droit' => 'Droit'] as $cote => $libelle)
                                        <button type="button" class="biaude-bouton" x-on:click="choisirLeFanal('{{ $cote }}')" x-bind:aria-pressed="fanal === '{{ $cote }}'" data-test="fanal-{{ $cote }}">{{ $libelle }}</button>
                                    @endforeach
                                </div>
                                <canvas x-ref="apercu_fanal" class="biaude-apercu" role="img" aria-label="Aperçu du fanal"></canvas>
                                <flux:input type="file" label="Image du fanal" accept="image/png,image/jpeg,image/webp" x-on:change="importerImage('fanal_' + fanal, $event)" data-test="image-fanal" />
                                <label class="biaude-reglage">Taille de l’image <input type="range" min="20" max="100" x-model.number="fanaux[fanal].taille"><output class="biaude-valeur" aria-hidden="true" x-text="fanaux[fanal].taille"></output></label>
                                <label class="biaude-reglage">Position autour du bras <input type="range" min="-150" max="150" x-model.number="fanaux[fanal].position"><output class="biaude-valeur" aria-hidden="true" x-text="fanaux[fanal].position + '°'"></output></label>
                                <label class="biaude-reglage">Rotation de l’image <input type="range" min="-180" max="180" x-model.number="fanaux[fanal].rotation" data-test="rotation-fanal"><output class="biaude-valeur" aria-hidden="true" x-text="fanaux[fanal].rotation + '°'"></output></label>
                                <div class="flex flex-wrap gap-2">
                                    <flux:button x-on:click="copierLeFanal()" data-test="copier-fanal">Copier sur l’autre</flux:button>
                                    <flux:button x-on:click="retirer('fanal_' + fanal)" x-show="portees['fanal_' + fanal]">Retirer l’image</flux:button>
                                </div>
                            </div>
                        </div>

                        <div class="flex flex-col gap-4" x-show="bulle === 'bande'">
                            <flux:select x-model="bande" label="Ta bande" data-test="bande">
                                <flux:select.option value="">Aucune (revers gris)</flux:select.option>
                                @foreach ($options['bandes'] as $cle => $b)
                                    <flux:select.option value="{{ $cle }}">{{ $b['nom'] }} ({{ $b['mots'] }})</flux:select.option>
                                @endforeach
                            </flux:select>
                            @foreach ($options['bandes'] as $cle => $b)
                                <p class="text-sm text-texte-doux" x-show="bande === '{{ $cle }}'" x-cloak>{{ $b['origine'] }}.</p>
                            @endforeach
                            <p class="text-sm text-texte-doux">Ses couleurs vont sur les deux revers du devant, la première côté cœur.</p>
                        </div>

                        <div class="flex flex-col gap-4" x-show="bulle === 'manches'">
                            <div class="biaude-choix" role="group" aria-label="Manche à régler">
                                <button type="button" class="biaude-bouton" x-on:click="choisirLaManche('deux')" x-bind:aria-pressed="manches.liees" data-test="manche-deux">Les deux</button>
                                @foreach (['gauche' => 'Gauche', 'droite' => 'Droite'] as $cote => $libelle)
                                    <button type="button" class="biaude-bouton" x-on:click="choisirLaManche('{{ $cote }}')" x-bind:aria-pressed="! manches.liees && manche === '{{ $cote }}'" data-test="manche-{{ $cote }}">{{ $libelle }}</button>
                                @endforeach
                            </div>
                            <div>
                                <div class="flex justify-between text-sm text-texte-doux"><span>Épaule</span><span>Poignet</span></div>
                                <div class="biaude-manche" x-ref="barre_manche">
                                    <template x-for="(t, i) in manches[manche].tranches" x-bind:key="i">
                                        <button type="button" class="biaude-tranche" x-on:click="tranche = i" x-bind:aria-pressed="tranche === i" x-bind:aria-label="'Tranche ' + (i + 1)" x-bind:style="{ width: part(i) + '%', ...fondDeLaTranche(t) }" data-test="tranche"><span x-text="part(i) + ' %'"></span></button>
                                    </template>
                                    <template x-for="(coupe, i) in manches[manche].coupes" x-bind:key="i">
                                        <div
                                            class="biaude-coupe" role="slider" tabindex="0" aria-valuemin="0" aria-valuemax="100"
                                            x-bind:aria-label="'Découpe ' + (i + 1)" x-bind:aria-valuenow="Math.round(coupe * 100)" x-bind:style="{ left: coupe * 100 + '%' }"
                                            x-on:pointerdown.prevent="$el.setPointerCapture($event.pointerId)" x-on:pointermove="glisserLaCoupe(i, $event)"
                                            x-on:keydown.left.prevent="deplacerLaCoupe(i, coupe - 0.02)" x-on:keydown.right.prevent="deplacerLaCoupe(i, coupe + 0.02)"
                                            data-test="coupe"
                                        ></div>
                                    </template>
                                </div>
                            </div>
                            <p class="text-sm" x-text="resumeDeLaTranche" data-test="resume-tranche"></p>
                            <div class="flex flex-wrap gap-2">
                                <flux:button x-on:click="decouper()" data-test="decouper">Découper la tranche</flux:button>
                                <flux:button x-on:click="recoudre()" x-show="manches[manche].coupes.length" data-test="recoudre">Retirer la découpe</flux:button>
                            </div>
                            <div class="biaude-couleurs">
                                <canvas x-ref="roue" class="biaude-roue" width="150" height="150" aria-hidden="true" x-on:pointerdown.prevent="colorerDepuisLaRoue($event)" x-on:pointermove="colorerDepuisLaRoue($event)" data-test="roue"></canvas>
                                <div class="flex min-w-0 flex-col gap-2">
                                    <label class="biaude-reglage">Luminosité <input type="range" min="0" max="100" x-model.number="luminosite"><output class="biaude-valeur" aria-hidden="true" x-text="luminosite"></output></label>
                                    <label class="biaude-reglage">Couleur précise <input type="color" x-bind:value="couleur" x-on:input="colorer($event.target.value)" data-test="couleur"></label>
                                </div>
                            </div>
                            <flux:input type="file" label="Ou une image pour cette tranche" accept="image/png,image/jpeg,image/webp" x-on:change="importerPourLaTranche($event)" data-test="image-tranche" />
                            <flux:button x-on:click="deplier()" data-test="deplier">Déplier la manche pour y poser des images</flux:button>
                            <div class="flex flex-wrap gap-2">
                                <flux:button x-on:click="remplirLaTranche({})">Tranche grise</flux:button>
                                <flux:button x-on:click="griserLesManches()">Manche toute grise</flux:button>
                            </div>
                        </div>

                        <div class="flex flex-col gap-4" x-show="bulle === 'poches'">
                            <div class="biaude-choix biaude-choix-poches" role="group" aria-label="Poche à régler">
                                @foreach (['haut_gauche' => 'Haut gauche', 'haut_droite' => 'Haut droite', 'bas_gauche' => 'Bas gauche', 'bas_droite' => 'Bas droite'] as $cle => $libelle)
                                    <button type="button" class="biaude-bouton" x-on:click="choisirLaPoche('{{ $cle }}')" x-bind:aria-pressed="poche === '{{ $cle }}'" data-test="poche-{{ $cle }}">{{ $libelle }}</button>
                                @endforeach
                            </div>
                            <div x-show="poche === 'haut_droite'">
                                <flux:switch x-model="poches.droite" label="Coudre cette poche en plus" data-test="poche-en-plus" />
                            </div>
                            <div class="flex flex-col gap-2" x-show="poche === 'haut_gauche'">
                                <flux:select x-model="poches.blason" label="Blason de ta région" data-test="blason">
                                    <flux:select.option value="bande">Celui de ma bande</flux:select.option>
                                    <flux:select.option value="">Aucun (poche grise)</flux:select.option>
                                    @foreach ($options['bandes'] as $cle => $b)
                                        <flux:select.option value="{{ $cle }}">{{ $b['nom'] }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                                <p class="text-sm text-texte-doux" data-test="message-blason">
                                    <span x-text="messageDuBlason"></span>
                                    <template x-if="creditDuBlason"><span>Dessin : <a class="underline" target="_blank" rel="noopener" x-bind:href="creditDuBlason.page" x-text="creditDuBlason.credit"></a> (Wikimedia Commons).</span></template>
                                </p>
                            </div>
                            <canvas x-ref="apercu_poche" class="biaude-apercu biaude-apercu-haut" role="img" aria-label="Aperçu de la poche"></canvas>
                            <flux:input type="file" label="Image de la poche" accept="image/png,image/jpeg,image/webp" x-on:change="importerImage('poche_' + poche, $event)" data-test="image-poche" />
                            <div class="flex flex-col gap-4" x-show="portees['poche_' + poche]">
                                <div class="biaude-choix" role="group" aria-label="Cadrage de l’image">
                                    @foreach (['remplir' => 'Remplir', 'ajuster' => 'Entière', 'etirer' => 'Étirer'] as $cle => $libelle)
                                        <button type="button" class="biaude-bouton" x-on:click="poches.cadrages[poche] = '{{ $cle }}'" x-bind:aria-pressed="poches.cadrages[poche] === '{{ $cle }}'">{{ $libelle }}</button>
                                    @endforeach
                                </div>
                                <flux:button class="self-start" x-on:click="retirer('poche_' + poche)">Retirer l’image</flux:button>
                            </div>
                            <flux:button class="self-start" x-show="! portees['poche_' + poche] && aUnExemple('poche_' + poche)" x-on:click="remettreLExemple('poche_' + poche)" data-test="exemple-poche">Remettre l’exemple</flux:button>
                        </div>

                        <div class="flex flex-col gap-4" x-show="bulle === 'galons'">
                            <div class="flex flex-wrap gap-2" x-show="galons.length">
                                <template x-for="g in galons" x-bind:key="g.id">
                                    <button type="button" class="biaude-patch biaude-ruban" x-on:click="choisirLeGalon(g.id); regarderLaBulle()" x-bind:aria-pressed="galonChoisi === g.id" x-bind:aria-label="nomDuGalon(g.id)" data-test="galon"><img x-bind:src="g.apercu" alt=""></button>
                                </template>
                            </div>
                            <p class="text-sm text-texte-doux" x-show="! galons.length">De petites bandes (dentelle, ruban, drapeau…) le long des coutures, souvent sous les fanals.</p>
                            <flux:button class="self-start" x-on:click="nouveauGalon()" data-test="ajouter-galon">Ajouter un galon</flux:button>
                            <div class="flex flex-col gap-4" x-show="galonChoisi" data-test="reglages-galon">
                                <flux:select x-model="galon.place" x-on:change="deplacerLeGalon()" label="Emplacement" data-test="place-galon">
                                    @foreach (\App\Domaines\Biaude\Galons::PLACES as $cle => $nom)
                                        <flux:select.option value="{{ $cle }}">{{ $nom }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                                <div class="biaude-choix" role="group" aria-label="Côté" x-show="galonAUnCote">
                                    @foreach (['deux' => 'Les deux', 'gauche' => 'Gauche', 'droite' => 'Droite'] as $cle => $libelle)
                                        <button type="button" class="biaude-bouton" x-on:click="reglerLeGalon({ cote: '{{ $cle }}' }); regarderLaBulle()" x-bind:aria-pressed="galon.cote === '{{ $cle }}'" data-test="cote-galon-{{ $cle }}">{{ $libelle }}</button>
                                    @endforeach
                                </div>
                                <label class="biaude-reglage" x-show="galonAUneHauteur">Hauteur <input type="range" min="0" max="100" x-model.number="galon.hauteur" x-on:input="reglerLeGalon()" data-test="hauteur-galon"><output class="biaude-valeur" aria-hidden="true" x-text="galon.hauteur"></output></label>
                                <flux:select x-model="galon.style" x-on:change="reglerLeGalon()" label="Style" data-test="style-galon">
                                    @foreach (\App\Domaines\Biaude\Galons::STYLES as $cle => $nom)
                                        <flux:select.option value="{{ $cle }}">{{ $nom }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                                <div x-show="galon.style === 'drapeau'">
                                    <flux:select x-model="galon.drapeau" x-on:change="reglerLeGalon()" label="Drapeau" data-test="drapeau-galon">
                                        @foreach (\App\Domaines\Biaude\Galons::DRAPEAUX as $cle => $nom)
                                            <flux:select.option value="{{ $cle }}">{{ $nom }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                </div>
                                <div x-show="galon.style === 'image'">
                                    <flux:input type="file" label="Image du ruban (elle se répète)" accept="image/png,image/jpeg,image/webp" x-on:change="importerPourLeGalon($event)" data-test="image-galon" />
                                </div>
                                <div class="flex flex-col gap-4" x-show="! ['drapeau', 'image'].includes(galon.style)">
                                    <div class="biaude-palette" role="group" aria-label="Couleur du galon">
                                        @foreach (\App\Domaines\Biaude\Bandes::COULEURS as $cle => [$libelle, $code])
                                            <button type="button" class="biaude-couleur" style="background: {{ $code }}" title="{{ $libelle }}" aria-label="{{ $libelle }}" x-on:click="reglerLeGalon({ couleur: '{{ $code }}' })" x-bind:aria-pressed="galon.couleur === '{{ $code }}'" data-test="couleur-galon-{{ $cle }}"></button>
                                        @endforeach
                                    </div>
                                    <label class="biaude-reglage">Couleur précise <input type="color" x-bind:value="galon.couleur" x-on:input="reglerLeGalon({ couleur: $event.target.value })" data-test="couleur-galon"></label>
                                </div>
                                <label class="biaude-reglage">Largeur <input type="range" min="{{ \App\Domaines\Biaude\Galons::LARGEUR[0] }}" max="{{ \App\Domaines\Biaude\Galons::LARGEUR[1] }}" x-model.number="galon.largeur" x-on:input="reglerLeGalon()" data-test="largeur-galon"><output class="biaude-valeur" aria-hidden="true" x-text="galon.largeur"></output></label>
                                <div class="flex flex-wrap gap-2">
                                    <flux:button x-on:click="dupliquerLeGalon()" data-test="dupliquer-galon">Dupliquer</flux:button>
                                    <flux:button x-on:click="retirerLeGalon()" data-test="retirer-galon">Retirer</flux:button>
                                </div>
                            </div>
                        </div>

                        <div class="flex flex-col gap-4" x-show="bulle === 'patchs'">
                            <div class="biaude-choix" role="group" aria-label="Matière">
                                @foreach (['patch' => 'Patch (tissu)', 'pin' => 'Pin (métal)'] as $genre => $libelle)
                                    <button type="button" class="biaude-bouton" x-on:click="changerLeGenre('{{ $genre }}')" x-bind:aria-pressed="genreDePatch === '{{ $genre }}'" data-test="genre-{{ $genre }}">{{ $libelle }}</button>
                                @endforeach
                            </div>
                            <flux:input type="file" label="Ajouter un patch ou un pin (PNG détouré conseillé)" accept="image/png,image/jpeg,image/webp" x-on:change="importerUnPatch($event)" data-test="image-patch" />
                            <flux:switch x-model="sansFond" label="Retirer le fond uni des images" data-test="sans-fond" />
                            <div>
                                <h3 class="font-semibold">Bibliothèque</h3>
                                <div class="biaude-bibliotheque" data-test="bibliotheque">
                                    <template x-for="(modele, i) in bibliotheque" x-bind:key="modele.nom">
                                        <button type="button" class="biaude-patch" x-on:click="prendreUnModele(i)" x-bind:title="modele.nom" x-bind:aria-label="'Poser : ' + modele.nom" data-test="modele"><img x-bind:src="modele.apercu" alt=""></button>
                                    </template>
                                </div>
                            </div>
                            <div class="flex flex-col gap-3" data-test="broderie">
                                <h3 class="font-semibold">Texte brodé</h3>
                                <flux:input x-model="broderie.texte" aria-label="Texte à broder" placeholder="Une buque, une date…" maxlength="40" autocomplete="off" data-test="texte-brode" />
                                <flux:select x-model="broderie.police" label="Police">
                                    <template x-for="(nom, police) in policesBrodees" x-bind:key="police"><option x-bind:value="police" x-text="nom" x-bind:selected="police === broderie.police"></option></template>
                                </flux:select>
                                <label class="biaude-reglage">Couleur du fil <input type="color" x-model="broderie.fil"></label>
                                <flux:switch x-model="broderie.ecusson" label="Sur un écusson de tissu" />
                                <label class="biaude-reglage" x-show="broderie.ecusson">Couleur de l’écusson <input type="color" x-model="broderie.fond"></label>
                                <flux:button class="self-start" x-on:click="broderLeTexte()" data-test="broder">Broder ce texte</flux:button>
                            </div>
                            <div class="flex flex-wrap gap-2" x-show="patchs.length">
                                <template x-for="p in patchs" x-bind:key="p.id">
                                    <button type="button" class="biaude-patch" x-on:click="choisirLePatch(p.id)" x-bind:aria-pressed="patchChoisi === p.id" x-bind:aria-label="nomDuPatch(p.id)" data-test="patch"><img x-bind:src="p.apercu" alt=""></button>
                                </template>
                            </div>
                            <template x-if="patch">
                                <div class="flex flex-col gap-4">
                                    <label class="biaude-reglage">Taille <input type="range" min="15" max="300" x-model.number="patch.taille" x-on:input="reglerLePatch()" data-test="taille-patch"><output class="biaude-valeur" aria-hidden="true" x-text="patch.taille"></output></label>
                                    <label class="biaude-reglage">Rotation <input type="range" min="-180" max="180" x-model.number="patch.rotation" x-on:input="reglerLePatch()"><output class="biaude-valeur" aria-hidden="true" x-text="patch.rotation + '°'"></output></label>
                                    <div class="flex flex-wrap gap-2">
                                        <flux:button x-show="! aPoser" x-on:click="commencerAPoser(patch.id)">Déplacer</flux:button>
                                        <flux:button x-show="aPoser" x-on:click="renoncerAPoser()" data-test="annuler-pose">Annuler</flux:button>
                                        <flux:button x-show="! aPoser" x-on:click="dupliquerLePatch()" data-test="dupliquer-patch">Dupliquer</flux:button>
                                        <flux:button x-show="! aPoser" x-on:click="retirerLeFondDuPatch()" data-test="retirer-fond">Retirer le fond</flux:button>
                                        <flux:button x-show="! aPoser" x-on:click="retirerLePatch()" data-test="retirer-patch">Retirer</flux:button>
                                    </div>
                                </div>
                            </template>
                            <p class="text-sm text-texte-doux" x-show="! patchs.length">Choisis une image, un modèle ou un texte, puis appuie sur la biaude là où tu la veux.</p>
                        </div>

                        <div class="flex flex-col gap-4" x-show="bulle === 'sauvegardes'">
                            <form class="flex flex-col gap-3" x-on:submit.prevent="enregistrer()" data-sans-garde>
                                <flux:input x-model="nom" label="Nom de l’apparence" maxlength="40" autocomplete="off" data-test="nom-apparence" />
                                <p class="text-sm text-texte-doux">Enregistrée sur ton compte : tu la retrouves sur tous tes appareils. Le même nom remplace l’ancienne. Les polices que tu importes restent sur cet appareil.</p>
                                <flux:button type="submit" variant="primary" x-bind:disabled="enregistrement" data-test="enregistrer-apparence">Enregistrer</flux:button>
                            </form>
                            <flux:button icon="plus" x-on:click="commencerUneNouvelle()" data-sans-historique data-test="nouvelle-biaude">Nouvelle biaude</flux:button>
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
                            @include('ecrans.biaude._montrer')
                        </div>

                        <p class="text-sm" role="status" x-text="message" x-show="message" data-test="message"></p>
                    </div>
                </section>

                {{-- ============ Manche dépliée ============ --}}
                <section class="biaude-depliee" x-show="depliee" x-cloak role="dialog" aria-labelledby="biaude-depliee-titre" data-test="manche-depliee">
                    <div class="biaude-bulle-entete">
                        <h2 id="biaude-depliee-titre" class="min-w-0 flex-1 font-semibold">Manche dépliée <span class="font-normal text-texte-doux" x-text="nomDeLaManche"></span></h2>
                        <flux:button variant="ghost" size="sm" icon="x-mark" class="zone-tactile" x-on:click="replier()" aria-label="Replier la manche" data-test="replier" />
                    </div>
                    <div class="biaude-depliee-corps">
                        <canvas
                            x-ref="patron" class="biaude-patron" width="900" height="1000" tabindex="0" role="img"
                            aria-label="Patron de la manche vu de l’extérieur. Les flèches du clavier déplacent l’image choisie."
                            x-on:pointerdown="prendreLImagePosee($event)" x-on:pointermove="glisserLImagePosee($event)"
                            x-on:keydown.left.prevent="pousserLImagePosee(-0.02, 0)" x-on:keydown.right.prevent="pousserLImagePosee(0.02, 0)"
                            x-on:keydown.up.prevent="pousserLImagePosee(0, -0.02)" x-on:keydown.down.prevent="pousserLImagePosee(0, 0.02)"
                            data-test="patron"
                        ></canvas>
                        <div class="flex min-w-0 flex-col gap-4 overflow-y-auto">
                            <flux:input type="file" label="Poser une image sur la manche" accept="image/png,image/jpeg,image/webp" x-on:change="importerSurLaManche($event)" data-test="image-posee" />
                            <template x-if="imagePosee">
                                <div class="flex flex-col gap-4">
                                    <label class="biaude-reglage">Taille <input type="range" min="4" max="100" x-bind:value="imagePosee.taille" x-on:input="reglerLImagePosee({ taille: Number($event.target.value) })" data-test="taille-posee"><output class="biaude-valeur" aria-hidden="true" x-text="imagePosee.taille"></output></label>
                                    <label class="biaude-reglage">Rotation <input type="range" min="-180" max="180" x-bind:value="imagePosee.rotation" x-on:input="reglerLImagePosee({ rotation: Number($event.target.value) })"><output class="biaude-valeur" aria-hidden="true" x-text="imagePosee.rotation + '°'"></output></label>
                                    <flux:button class="self-start" x-on:click="retirerLImagePosee()" data-test="retirer-posee">Retirer cette image</flux:button>
                                </div>
                            </template>
                            <p class="text-sm" role="status" x-text="message" x-show="message"></p>
                        </div>
                    </div>
                </section>

                {{-- ============ Éléments, puis vues ============ --}}
                <p class="biaude-aide" x-show="! bulle && ! chargement && ! realite" x-text="rendu ? 'Molette : zoomer là où tu pointes. Clic droit : déplacer. Double-clic : recentrer.' : 'Clique sur un élément pour le modifier. Glisse pour tourner, molette pour zoomer, « ? » pour les raccourcis.'"></p>
                @include('ecrans.biaude._admirer')
                <div class="biaude-arbre" x-ref="arbre_gris" x-show="arbre?.de === 'gris'" x-cloak x-transition.opacity.duration.150ms x-bind:style="placeDeLArbre" x-on:mouseenter="garderLArbre()" x-on:mouseleave="fermerLArbre()" data-test="arbre">
                    @include('ecrans.biaude._zones', ['test' => 'arbre'])
                </div>
                <div class="biaude-arbre" x-ref="arbre_galons" x-show="arbre?.de === 'galons'" x-cloak x-transition.opacity.duration.150ms x-bind:style="placeDeLArbre" x-on:mouseenter="garderLArbre()" x-on:mouseleave="fermerLArbre()" data-test="arbre-galons">
                    @include('ecrans.biaude._galons')
                </div>
                <nav class="biaude-elements sans-barre" aria-label="Éléments de la biaude" x-show="! rendu && ! depliee">
                    @foreach (['moutarde' => 'Moutarde', 'zados' => 'Zados', 'gris' => 'Remplir le gris', 'col' => 'Col de prom’s', 'rallonge' => 'Rallonge', 'fanaux' => 'Fanals', 'bande' => 'Bande', 'manches' => 'Manches', 'poches' => 'Poches', 'galons' => 'Galons', 'patchs' => 'Patchs et pins', 'sauvegardes' => 'Apparences'] as $cle => $nom)
                        <button type="button" class="biaude-element appui" data-piece="{{ $cle }}" x-bind:data-dans-l-onglet="{{ $onglets[$cle] }}.includes(onglet)" x-on:click="ouvrir('{{ $cle }}')" x-bind:aria-pressed="bulle === '{{ $cle }}'" @if (in_array($cle, ['gris', 'galons'])) x-on:mouseenter="ouvrirLArbre('{{ $cle }}', $event)" x-on:mouseleave="fermerLArbre()" @endif>
                            @if ($cle === 'sauvegardes')
                                <flux:icon.bookmark variant="mini" aria-hidden="true" />
                            @else
                                <span class="biaude-pastille" data-couleur="{{ $cle }}" aria-hidden="true">
                                    @if ($cle === 'col')
                                        CL
                                    @elseif ($cle === 'fanaux' && $options['fichiers']['icone-fanal'])
                                        <img src="{{ $options['fichiers']['icone-fanal'] }}" alt="">
                                    @elseif ($cle === 'manches')
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M9 3h6l6 13-4 2-4-8v11h-2V10l-4 8-4-2z" /></svg>
                                    @endif
                                </span>
                            @endif
                            {{ $nom }}
                        </button>
                    @endforeach
                </nav>
                <div class="biaude-onglets" role="group" aria-label="Parties de la biaude" x-show="! rendu && ! depliee">
                    @foreach (['devant' => 'Devant', 'dos' => 'Dos', 'bras' => 'Bras', 'deco' => 'Déco', 'miennes' => 'Mes biaudes'] as $cle => $nom)
                        <button type="button" class="biaude-bouton" x-on:click="choisirLOnglet('{{ $cle }}')" x-bind:aria-pressed="onglet === '{{ $cle }}'" data-test="onglet-{{ $cle }}">{{ $nom }}</button>
                    @endforeach
                </div>
                <div class="biaude-boutons biaude-vues sans-barre" role="group" aria-label="Vues" x-show="vues.length && ! depliee">
                    <template x-for="vue in vues" x-bind:key="vue.nom">
                        <button type="button" class="biaude-bouton" x-on:click="choisirLaVue(vue)" x-bind:aria-pressed="vueChoisie === vue.nom" x-text="vue.nom"></button>
                    </template>
                </div>
            </div>
            @include('ecrans.biaude._fenetres')
        </div>
    @endif
</div>
