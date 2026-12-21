/*
 * Ligne « Copier » (composant <x-a-copier>, guide ui-et-accessibilite.md) :
 * un appui copie la valeur affichée. Si le navigateur refuse, on le dit et la
 * valeur reste lisible à l'écran.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('copier', () => ({
        etat: 'Copier',
        minuteur: null,

        destroy() {
            clearTimeout(this.minuteur);
        },

        async copier() {
            try {
                await navigator.clipboard.writeText(this.$refs.valeur.textContent.trim());
                this.etat = 'Copié';
            } catch {
                this.etat = 'Copie impossible';
            }
            clearTimeout(this.minuteur);
            this.minuteur = setTimeout(() => { this.etat = 'Copier'; }, 1800);
        },
    }));
});
