/*
 * Sur téléphone : les éléments rangés en onglets (devant, dos, bras…), et la
 * bulle, un panneau qui monte du bas, à trois hauteurs. Rien n'y cache la
 * biaude : elle se cale dans la place qui reste (faireDeLaPlace).
 * Sur PC, tout est visible à la fois et les onglets ne servent pas.
 */
const HAUTEURS = ['petite', 'moyenne', 'grande'];

/** La vue de la biaude qui montre les éléments de l'onglet. */
const VUES = { devant: 'Face', dos: 'Dos', bras: 'Trois-quarts' };

/** Un glissement plus court que ça (en pixels) est un simple appui. */
const GESTE = 30;

export function pageOnglets(laScene) {
    let glisse = null;

    return {
        onglet: 'devant',
        hauteur: 'moyenne', // du panneau

        choisirLOnglet(onglet) {
            this.onglet = onglet;
            this.fermer();
            const vue = this.vues.find(({ nom }) => nom === VUES[onglet]);
            if (vue) this.choisirLaVue(vue);
            else laScene()?.voirEnEntier();
        },

        changerDeHauteur(sens) {
            const i = HAUTEURS.indexOf(this.hauteur) + sens;
            if (i < 0) this.fermer();
            else this.hauteur = HAUTEURS[Math.min(i, HAUTEURS.length - 1)];
            this.$nextTick(() => this.faireDeLaPlace());
        },

        tirerLePanneau(e) {
            glisse = e.clientY;
            e.currentTarget.setPointerCapture(e.pointerId);
        },

        /** Vers le haut, il grandit ; vers le bas, il rapetisse puis se ferme ; un appui change de taille. */
        lacherLePanneau(e) {
            if (glisse === null) return;
            const chemin = e.clientY - glisse;
            glisse = null;
            if (Math.abs(chemin) > GESTE) this.changerDeHauteur(chemin < 0 ? 1 : -1);
            else if (this.hauteur === 'grande') this.changerDeHauteur(-1);
            else this.changerDeHauteur(1);
        },
    };
}
