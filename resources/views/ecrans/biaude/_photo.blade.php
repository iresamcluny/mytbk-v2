{{-- « Depuis une photo » (page-photo.js) : choisir ses photos, placer les coins de chaque élément, remplir la biaude. --}}
<section class="biaude-fenetre biaude-fenetre-photo" x-show="fenetre === 'photo'" role="dialog" aria-label="Depuis une photo" data-fenetre="photo" data-test="fenetre-photo">
    <flux:heading>Ta biaude depuis une photo</flux:heading>

    <div class="flex flex-col gap-4" x-show="! reglage">
        <p class="text-sm">Photographie ta vraie biaude, de face et de dos. Ajoute ensuite chaque élément et place ses quatre coins.</p>
        <p class="text-sm text-texte-doux">Tes photos restent sur ton appareil. Seuls les morceaux de tissu choisis vont sur ta biaude.</p>
        <div x-show="! photosPleines"><flux:input type="file" multiple label="Photos (4 au plus)" accept="image/*" x-on:change="prendreLesPhotos($event)" data-test="photos" /></div>
        <div class="flex flex-wrap gap-2" x-show="photosPrises.length">
            <template x-for="(photo, i) in photosPrises" x-bind:key="i"><img class="biaude-photo-prise" x-bind:src="photo" x-bind:alt="'Photo ' + (i + 1)"></template>
        </div>
        <ul class="flex flex-col divide-y divide-ligne" x-show="morceaux.length">
            <template x-for="m in morceaux" x-bind:key="m.id">
                <li class="flex flex-wrap items-center gap-2 py-2" data-test="morceau">
                    <span class="biaude-morceau" x-bind:style="{ background: m.couleur ?? 'none' }"><img x-show="m.apercu" x-bind:src="m.apercu ?? ''" alt=""></span>
                    <span class="min-w-0 flex-1 basis-32" x-text="nomDuMorceau(m)"></span>
                    <flux:button size="sm" x-on:click="reglerLeMorceau(m)">Recadrer</flux:button>
                    <flux:button size="sm" variant="ghost" x-on:click="retirerLeMorceau(m.id)">Retirer</flux:button>
                </li>
            </template>
        </ul>
        <div class="flex flex-col gap-2" x-show="photosPrises.length">
            <span class="text-sm font-medium">Ajouter un élément</span>
            <div class="flex flex-wrap gap-2">
                <template x-for="e in elementsRestants" x-bind:key="e.cle">
                    <button type="button" class="biaude-bouton biaude-ajout" x-on:click="ajouterUnMorceau(e.cle)" x-text="e.nom" data-test="ajouter-element"></button>
                </template>
            </div>
        </div>
        <p class="text-sm" role="status" x-show="messagePhoto" x-text="messagePhoto"></p>
        <div class="flex flex-wrap justify-end gap-2">
            <flux:button variant="ghost" x-on:click="oublierLesPhotos(); fermerLaFenetre()">Annuler</flux:button>
            <flux:button variant="primary" x-bind:disabled="! morceaux.length" x-on:click="remplirDepuisLesPhotos()" data-test="remplir">Remplir ma biaude</flux:button>
        </div>
    </div>

    <div class="flex min-h-0 flex-1 flex-col gap-3" x-show="reglage">
        <p class="text-sm">Tire chaque point sur un coin du tissu. Les petits points suivent un bord qui bombe.</p>
        <div class="biaude-choix" role="group" aria-label="Photo" x-show="photosPrises.length > 1">
            <template x-for="(photo, i) in photosPrises" x-bind:key="i">
                <button type="button" class="biaude-bouton" x-on:click="changerDePhoto(i)" x-bind:aria-pressed="reglage?.photo === i" x-text="'Photo ' + (i + 1)"></button>
            </template>
        </div>
        <canvas
            x-ref="photo" class="biaude-photo" tabindex="0" role="img" aria-label="Photo : tire les points sur les coins de l’élément. Les flèches du clavier déplacent tout l’élément."
            x-on:pointerdown.prevent="prendreUnCoin($event)" x-on:pointermove="glisserUnCoin($event)" x-on:pointerup="lacherUnCoin()" x-on:pointercancel="lacherUnCoin()"
            x-on:keydown.left.prevent="bougerUnCoin(-4, 0)" x-on:keydown.right.prevent="bougerUnCoin(4, 0)" x-on:keydown.up.prevent="bougerUnCoin(0, -4)" x-on:keydown.down.prevent="bougerUnCoin(0, 4)"
            x-on:resize.window="cadrerLaPhoto()" data-test="photo"
        ></canvas>
        <div class="flex flex-wrap justify-end gap-2">
            <flux:button variant="ghost" x-on:click="reglage = null">Annuler</flux:button>
            <flux:button variant="primary" x-on:click="validerLeMorceau()" data-test="valider-morceau">Valider</flux:button>
        </div>
    </div>
</section>
