{{-- Ce qu'on fait de la biaude entière : à droite sur PC, dans le menu « … » sur téléphone (annuler et rétablir restent visibles). --}}
<nav class="biaude-actions" aria-label="Actions" x-show="! realite && ! depliee" x-bind:data-ouvert="fenetre === 'menu'" data-sans-historique>
    <div class="biaude-historique" x-show="! rendu">
        <button type="button" class="biaude-action" x-on:click="annuler()" x-bind:disabled="! peutAnnuler" aria-label="Annuler" title="Annuler (Ctrl + Z)" data-test="annuler"><flux:icon.arrow-uturn-left variant="mini" aria-hidden="true" /></button>
        <button type="button" class="biaude-action" x-on:click="retablir()" x-bind:disabled="! peutRetablir" aria-label="Rétablir" title="Rétablir (Ctrl + Y)" data-test="retablir"><flux:icon.arrow-uturn-right variant="mini" aria-hidden="true" /></button>
    </div>
    <button type="button" class="biaude-action biaude-ouvrir-menu" x-on:click="fenetre = fenetre === 'menu' ? null : 'menu'" x-bind:aria-expanded="fenetre === 'menu'" aria-label="Plus d’actions" data-test="menu"><flux:icon.ellipsis-horizontal variant="mini" aria-hidden="true" /></button>
    <div class="biaude-liste-actions">
        <button type="button" class="biaude-action" x-show="! rendu" x-on:click="ouvrirLesPhotos()" data-test="depuis-une-photo"><flux:icon.camera variant="mini" aria-hidden="true" />Depuis une photo</button>
        <button type="button" class="biaude-action" x-on:click="ouvrirLePartage()" data-test="partager"><flux:icon.share variant="mini" aria-hidden="true" />Partager</button>
        <button type="button" class="biaude-action" x-on:click="ouvrirLaVideo()" data-test="video"><flux:icon.video-camera variant="mini" aria-hidden="true" />Vidéo 360°</button>
        <button type="button" class="biaude-action" x-show="! rendu" x-on:click="telechargerLaFiche()" x-bind:disabled="ficheEnCours" data-test="fiche"><flux:icon.document-text variant="mini" aria-hidden="true" /><span x-text="ficheEnCours ? 'Préparation…' : 'Fiche PDF'">Fiche PDF</span></button>
        <button type="button" class="biaude-action" x-show="! rendu" x-on:click="ouvrirLaRealite()" data-test="realite"><flux:icon.device-phone-mobile variant="mini" aria-hidden="true" />Chez moi (caméra)</button>
        <button type="button" class="biaude-action" x-show="! rendu" x-on:click="reinitialiser(); noterBientot()" data-test="reinitialiser"><flux:icon.trash variant="mini" aria-hidden="true" /><span x-text="aReinitialiser ? 'Tout enlever' : 'Réinitialiser'">Réinitialiser</span></button>
        <button type="button" class="biaude-action" x-show="aReinitialiser" x-cloak x-on:click="aReinitialiser = false" data-test="annuler-reinitialiser">Annuler</button>
    </div>
</nav>
