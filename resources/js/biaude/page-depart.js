/*
 * Le démarrage guidé : à la toute première visite (sur cet appareil), trois
 * questions pour préparer sa biaude. Tout se change ensuite.
 */

/** @param {number} pg identifiant du compte : chacun a sa première visite, même sur un appareil partagé */
export function pageDepart(pg, { buque, fams }) {
    const cle = `biaude-depart-${pg}`;

    return {
        depart: { buque, fams, bande: '' },

        /** Vrai une seule fois ; faux aussi si le navigateur ne garde rien (sinon la question reviendrait toujours). */
        premiereVisite() {
            try {
                if (localStorage.getItem(cle)) return false;
                localStorage.setItem(cle, 'vu');

                return true;
            } catch {
                return false;
            }
        },

        commencer() {
            Object.assign(this.moutarde, { buque: this.depart.buque.trim(), fams: this.depart.fams.trim() });
            this.bande = this.depart.bande;
            this.fanaux.portes = true;
            this.relireLesListes();
            this.fermerLaFenetre();
        },
    };
}
