{{--
    « Signature gadz » : les textes à gauche, l'aperçu et les exports à droite
    (en dessous sur téléphone). Tout se passe dans le navigateur :
    resources/js/signature.js.
--}}
<div class="mx-auto flex w-full max-w-6xl flex-col gap-6" x-data="signature(@js($options))" data-test="signature">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Signature gadz</flux:heading>
        <flux:text class="mt-1">Prom’ss à gauche, bande en haut, boquette en bas, buque et fam’ss au milieu, boul’ss à droite, équerres dans les coins. Rien n’est envoyé au site : tout reste dans ton navigateur.</flux:text>
    </div>

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        {{-- ============ Réglages ============ --}}
        <form class="flex flex-col gap-6" x-on:submit.prevent>
            <section class="bloc" data-test="textes">
                <flux:heading>Textes</flux:heading>
                <flux:input label="Buque (milieu)" x-model="r.buque" data-test="buque" />
                <flux:input label="Fam’ss (sous la buque)" x-model="r.fams" data-test="fams" />
                <flux:input label="Prom’ss (à gauche, à la verticale)" x-model="r.proms" data-test="proms" />
                <flux:input label="Bande (en haut)" x-model="r.bande" data-test="bande" />
                <flux:input label="Boquette (en bas)" x-model="r.boquette" data-test="boquette" />
            </section>

            <section class="bloc" data-test="boulss">
                <flux:heading>Boul’ss (à droite)</flux:heading>
                <div class="flex flex-col gap-2" data-bouls>
                    <template x-for="(ligne, i) in r.bouls" x-bind:key="i">
                        <div class="flex items-center gap-1" x-on:dragover.prevent x-on:drop.prevent="poser(i)">
                            <span class="cursor-grab px-1 text-texte-doux" draggable="true" x-on:dragstart="prendre(i)" aria-hidden="true">⠿</span>
                            <input type="text" class="min-w-0 flex-1 rounded-md border border-ligne bg-surface px-3 py-2 text-texte" x-model="r.bouls[i]" x-bind:aria-label="'Boul’ss ' + (i + 1)" placeholder="Un boul’ss" maxlength="80" />
                            <flux:button variant="ghost" size="sm" icon="chevron-up" class="zone-tactile" x-on:click="monter(i, -1)" x-bind:disabled="i === 0" aria-label="Monter" />
                            <flux:button variant="ghost" size="sm" icon="chevron-down" class="zone-tactile" x-on:click="monter(i, 1)" x-bind:disabled="i === r.bouls.length - 1" aria-label="Descendre" />
                            <flux:button variant="ghost" size="sm" icon="x-mark" class="zone-tactile" x-on:click="retirerBouls(i)" aria-label="Retirer ce boul’ss" />
                        </div>
                    </template>
                </div>
                <div class="flex flex-wrap items-end gap-3">
                    <flux:button icon="plus" x-on:click="ajouterBouls()" data-test="ajouter-bouls" x-bind:disabled="r.bouls.length >= 60">Ajouter un boul’ss</flux:button>
                    <flux:select x-model="r.colonnes" label="Colonnes" class="w-48">
                        <flux:select.option value="auto">Auto (1 à 3)</flux:select.option>
                        <flux:select.option value="1">1 colonne</flux:select.option>
                        <flux:select.option value="2">2 colonnes</flux:select.option>
                        <flux:select.option value="3">3 colonnes</flux:select.option>
                    </flux:select>
                </div>
            </section>

            <section class="bloc" data-test="polices">
                <flux:heading>Polices</flux:heading>
                <flux:select x-model="r.policeBuque" label="Police de la buque" data-test="police-buque">
                    <template x-for="p in polices" x-bind:key="p.id"><option x-bind:value="p.id" x-text="p.label" x-bind:selected="p.id === r.policeBuque"></option></template>
                </flux:select>
                <flux:select x-model="r.policeFams" label="Police de la fam’ss">
                    <template x-for="p in polices" x-bind:key="p.id"><option x-bind:value="p.id" x-text="p.label" x-bind:selected="p.id === r.policeFams"></option></template>
                </flux:select>
                <flux:select x-model="r.policeTextes" label="Police des autres textes">
                    <template x-for="p in polices" x-bind:key="p.id"><option x-bind:value="p.id" x-text="p.label" x-bind:selected="p.id === r.policeTextes"></option></template>
                </flux:select>
                <label class="flex flex-col gap-1">
                    <span class="font-medium">Ajouter une police <span class="font-normal text-texte-doux">(.ttf, .otf, .woff, .woff2)</span></span>
                    <input type="file" accept=".ttf,.otf,.woff,.woff2" x-on:change="ajouterPolice($event)" data-test="ajouter-police" />
                    <span class="text-sm text-texte-doux">Ta police reste dans ton navigateur : elle n’est pas envoyée au site.</span>
                </label>
            </section>

            <section class="bloc" data-test="apparence">
                <flux:heading>Apparence et dimensions</flux:heading>
                <label class="flex flex-col gap-1">Taille de la buque : <span x-text="r.tailleBuque + ' mm'"></span><input type="range" min="8" max="34" step="0.5" x-model.number="r.tailleBuque"></label>
                <label class="flex flex-col gap-1">Taille de la fam’ss : <span x-text="r.tailleFams + ' mm'"></span><input type="range" min="3" max="16" step="0.5" x-model.number="r.tailleFams"></label>
                <label class="flex flex-col gap-1">Espace buque / fam’ss : <span x-text="r.ecartFams + ' mm'"></span><input type="range" min="-6" max="10" step="0.5" x-model.number="r.ecartFams"></label>
                <label class="flex flex-col gap-1">Taille des autres textes : <span x-text="r.tailleTextes + ' mm'"></span><input type="range" min="3" max="9" step="0.25" x-model.number="r.tailleTextes"></label>
                <div class="flex flex-wrap gap-4">
                    <flux:input type="number" label="Largeur (mm)" min="60" max="250" step="1" x-model.number="r.largeur" class="w-32" data-test="largeur" />
                    <flux:input type="number" label="Hauteur (mm)" min="35" max="150" step="1" x-model.number="r.hauteur" class="w-32" data-test="hauteur" />
                </div>
                <flux:checkbox x-model="r.equerres" label="Afficher les équerres" />
                <div class="flex flex-wrap gap-4">
                    <label class="flex flex-col gap-1">Couleur des textes<input type="color" x-model="r.couleurTextes" class="zone-tactile h-11 w-20" /></label>
                    <label class="flex flex-col gap-1">Couleur des équerres<input type="color" x-model="r.couleurEquerres" class="zone-tactile h-11 w-20" /></label>
                    <label class="flex flex-col gap-1">Fond<input type="color" x-model="r.couleurFond" x-bind:disabled="r.fondTransparent" class="zone-tactile h-11 w-20" /></label>
                </div>
                <flux:checkbox x-model="r.fondTransparent" label="Fond transparent (SVG et PNG ; le PDF a un fond blanc)" data-test="fond-transparent" />
            </section>

            <section class="bloc" data-test="options">
                <flux:heading>Options avancées</flux:heading>
                <p class="text-sm text-texte-doux">Un texte sur le côté gauche ou droit : les boul’ss disparaissent alors (écriture verticale de chaque côté).</p>
                <div class="flex flex-wrap gap-4">
                    <flux:input label="Texte à gauche (en plus de la prom’ss)" x-model="r.gauche" data-test="gauche" class="min-w-[min(14rem,100%)] flex-1" />
                    <flux:select x-model.number="r.orientationGauche" label="Orientation" class="w-48">
                        <flux:select.option value="-90">Vertical (−90°)</flux:select.option>
                        <flux:select.option value="90">Vertical (+90°)</flux:select.option>
                        <flux:select.option value="0">Horizontal</flux:select.option>
                    </flux:select>
                </div>
                <div class="flex flex-wrap gap-4">
                    <flux:input label="Texte à droite" x-model="r.droite" data-test="droite" class="min-w-[min(14rem,100%)] flex-1" />
                    <flux:select x-model.number="r.orientationDroite" label="Orientation" class="w-48">
                        <flux:select.option value="90">Vertical (+90°)</flux:select.option>
                        <flux:select.option value="-90">Vertical (−90°)</flux:select.option>
                        <flux:select.option value="0">Horizontal</flux:select.option>
                    </flux:select>
                </div>
                <label class="flex flex-col gap-1">Taille des textes de côté : <span x-text="r.tailleCotes + ' mm'"></span><input type="range" min="3" max="24" step="0.5" x-model.number="r.tailleCotes"></label>
                <flux:checkbox x-model="r.sansBouls" label="Supprimer les boul’ss" data-test="sans-bouls" />

                <label class="flex flex-col gap-1">
                    <span class="font-medium">Logo pour la fam’ss <span class="font-normal text-texte-doux">(remplace le texte : SVG, PNG, JPEG)</span></span>
                    <input type="file" accept="image/*,.svg" x-on:change="choisirLogo($event)" data-test="logo" />
                </label>
                <div x-show="logo" x-cloak><flux:button size="sm" x-on:click="retirerLogo()">Retirer le logo</flux:button></div>
            </section>

            <section class="bloc" data-test="importer">
                <flux:heading>Importer un SVG</flux:heading>
                <label class="flex flex-col gap-1">
                    <span class="font-medium">Fichier SVG <span class="font-normal text-texte-doux">(reprend une signature faite ici, ou ajoute un motif derrière)</span></span>
                    <input type="file" accept=".svg,image/svg+xml" x-on:change="importer($event)" data-test="importer-svg" />
                </label>
                <div class="flex flex-col gap-3" x-show="motif" x-cloak>
                    <label class="flex flex-col gap-1">Taille du motif : <span x-text="r.tailleMotif + ' %'"></span><input type="range" min="10" max="100" step="5" x-model.number="r.tailleMotif"></label>
                    <label class="flex flex-col gap-1">Opacité : <span x-text="r.opaciteMotif + ' %'"></span><input type="range" min="10" max="100" step="5" x-model.number="r.opaciteMotif"></label>
                    <div><flux:button size="sm" x-on:click="retirerMotif()">Retirer le motif</flux:button></div>
                </div>
                <div><flux:button x-on:click="reinitialiser()" data-test="reinitialiser">Réinitialiser les réglages</flux:button></div>
            </section>
        </form>

        {{-- ============ Aperçu et exports ============ --}}
        <div class="flex flex-col gap-4 lg:sticky lg:top-4 lg:self-start">
            <div class="flex items-baseline justify-between gap-2">
                <flux:heading>Aperçu</flux:heading>
                <flux:text class="text-sm" x-text="tailles ? tailles.largeur + ' × ' + tailles.hauteur + ' mm' : ''"></flux:text>
            </div>
            <div class="overflow-hidden rounded-lg border border-ligne" x-html="svg" data-test="apercu"></div>
            <div class="flex flex-wrap gap-2">
                <flux:button variant="primary" icon="arrow-down-tray" x-on:click="exporterSvg()" x-bind:disabled="occupe" data-test="telecharger-svg">SVG</flux:button>
                <flux:button variant="primary" icon="arrow-down-tray" x-on:click="exporterPng()" x-bind:disabled="occupe" data-test="telecharger-png">PNG</flux:button>
                <flux:button variant="primary" icon="arrow-down-tray" x-on:click="exporterPdf()" x-bind:disabled="occupe" data-test="telecharger-pdf">PDF</flux:button>
            </div>
            <p class="text-sm" x-bind:class="erreur ? 'text-danger' : 'text-texte-doux'" role="status" aria-live="polite" x-text="message"></p>
            <p class="text-sm text-texte-doux">Le SVG garde un texte net (les polices de la signature y sont incluses). Le PNG et le PDF sont des images à 300 dpi.</p>
        </div>
    </div>
</div>
