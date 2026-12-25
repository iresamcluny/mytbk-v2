{{-- Mode Admirer : mannequin, marche, décor. Et la barre de la réalité augmentée. --}}
<div class="biaude-boutons" role="group" aria-label="Mise en scène" x-show="rendu && ! realite" x-cloak data-test="mise-en-scene">
    <button type="button" class="biaude-bouton" x-on:click="basculerLeMannequin()" x-bind:aria-pressed="mannequin" data-test="mannequin">Mannequin</button>
    <button type="button" class="biaude-bouton" x-show="mannequin" x-on:click="basculerLaMarche()" x-bind:aria-pressed="marche" data-test="marche">Marche</button>
    <button type="button" class="biaude-bouton" x-on:click="changerLeDecor(heure === null ? 0 : null)" x-bind:aria-pressed="heure !== null" data-test="abbaye">Abbaye</button>
    <button type="button" class="biaude-bouton" x-show="heure !== null" x-on:click="changerLeDecor((heure + 1) % 3)" x-text="nomDeLHeure" aria-label="Changer l’heure du décor" data-test="heure"></button>
</div>
<p class="biaude-attente" role="status" x-show="enPreparation" x-cloak>Préparation…</p>
<div class="biaude-boutons" role="group" aria-label="Biaude chez moi" x-show="realite" x-cloak>
    <button type="button" class="biaude-bouton" x-on:click="photographierLaRealite()" data-test="photo-realite">Prendre la photo</button>
    <button type="button" class="biaude-bouton" x-on:click="quitterLaRealite().then(() => changerDeMode(false))" data-test="quitter-realite">Quitter</button>
</div>
