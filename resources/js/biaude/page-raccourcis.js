/*
 * Les raccourcis du clavier (PC) : 1 à 6 pour les vues, E et R pour les modes,
 * Ctrl + Z et Ctrl + Y pour annuler et rétablir, ? pour les voir.
 */
const DANS_UN_CHAMP = 'input, textarea, select, [contenteditable], [role="listbox"], [role="combobox"]';

export function pageRaccourcis() {
    return {
        raccourci(e) {
            if (e.altKey || e.target.closest?.(DANS_UN_CHAMP)) return;
            const touche = e.key.toLowerCase();
            const faire = e.ctrlKey || e.metaKey ? this.avecCtrl(touche, e.shiftKey) : this.sansCtrl(touche);
            if (!faire) return;
            e.preventDefault();
            faire();
        },

        avecCtrl(touche, maj) {
            if (this.lecture) return null;
            if (touche === 'z' && !maj) return () => this.annuler();
            if (touche === 'y' || touche === 'z') return () => this.retablir();

            return null;
        },

        sansCtrl(touche) {
            if (this.fenetre && touche !== '?') return null;
            const vue = this.vues[Number(touche) - 1];
            if (vue) return () => this.choisirLaVue(vue);
            if (touche === '?') return () => (this.fenetre === 'raccourcis' ? this.fermerLaFenetre() : this.ouvrirLaFenetre('raccourcis'));
            if (touche === 'e' && !this.lecture) return () => this.changerDeMode(false);
            if (touche === 'r') return () => this.changerDeMode(true);

            return null;
        },
    };
}
