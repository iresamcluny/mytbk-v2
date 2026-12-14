/*
 * Carrousel d'images d'une annonce (composant <x-carrousel>, guide
 * ui-et-accessibilite.md). La piste est un conteneur qui défile horizontalement
 * avec « scroll-snap » : le doigt, la molette et les flèches du clavier marchent
 * sans JavaScript. Ici on ne fait que suivre l'image affichée (points, flèches
 * grisées) et aller à une image au clic. Pas de défilement automatique.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('carrousel', (total) => ({
        index: 0,
        total,

        suivre() {
            const piste = this.$refs.piste;
            if (!piste || piste.clientWidth === 0) return;
            this.index = Math.min(this.total - 1, Math.max(0, Math.round(piste.scrollLeft / piste.clientWidth)));
        },

        aller(sens) {
            this.allerA(this.index + sens);
        },

        allerA(rang) {
            const piste = this.$refs.piste;
            const cible = Math.min(this.total - 1, Math.max(0, rang));
            piste.scrollTo({ left: cible * piste.clientWidth, behavior: this.comportement() });
        },

        // « Réduire les animations » (téléphone ou réglage Apparence) : on saute sans glisser.
        comportement() {
            const reduit = document.documentElement.dataset.mouvement === 'reduit'
                || (document.documentElement.dataset.mouvement !== 'normal' && window.matchMedia('(prefers-reduced-motion: reduce)').matches);

            return reduit ? 'auto' : 'smooth';
        },
    }));
});
