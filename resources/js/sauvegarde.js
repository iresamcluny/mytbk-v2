/*
 * Coche verte après « Enregistrer » (composant <x-sauvegarde>, guide
 * ui-et-accessibilite.md). Le bouton porte x-on:click="demander()" ; quand le
 * serveur a bien enregistré, il envoie l'évènement « enregistre »
 * ($this->dispatch('enregistre')) et la coche remplace le bouton 1,8 s. Un refus
 * (erreur de saisie, droit manquant) n'envoie rien : pas de coche.
 *
 * Le conteneur reste en place même si le serveur retire le bouton (un réglage
 * enregistré n'a plus de bouton) : c'est lui qui garde l'état.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('sauvegarde', () => ({
        fait: false,
        attente: false,
        minuteur: null,
        retirer: null,

        init() {
            const racine = this.$root.closest('[wire\\:id]');
            const id = racine?.getAttribute('wire:id');
            if (!id || !window.Livewire) return;

            // Une requête terminée (réussie ou non) clôt l'attente : un évènement
            // « enregistre » qui arriverait plus tard ne concerne plus ce clic.
            this.retirer = window.Livewire.hook('commit', ({ component, succeed, fail }) => {
                if (component.id !== id || !this.attente) return;
                succeed(() => setTimeout(() => { this.attente = false; }, 50));
                fail(() => { this.attente = false; });
            });
        },

        destroy() {
            this.retirer?.();
            clearTimeout(this.minuteur);
        },

        demander() {
            this.attente = true;
        },

        confirmer(evenement) {
            const cle = this.$root.dataset.cle;
            // Avec une clé : seul l'évènement de cette clé compte (même sans clic ici).
            // Sans clé : seulement après un clic sur le bouton de ce conteneur.
            if (cle ? evenement?.detail?.cle !== cle : !this.attente) return;
            this.attente = false;
            this.fait = true;
            clearTimeout(this.minuteur);
            this.minuteur = setTimeout(() => { this.fait = false; }, 1800);
        },
    }));
});
