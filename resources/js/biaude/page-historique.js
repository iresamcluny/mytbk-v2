/*
 * Annuler et rétablir. Après chaque geste, on garde une photo de la biaude
 * (réglages et images, en mémoire seulement) ; annuler remet la précédente.
 */
const COMBIEN = 40;

/** Le temps que la main s'arrête (un curseur envoie des dizaines de changements), en millisecondes. */
const CALME = 700;

/** La page fournit `relever()` et `remettre(biaude)` (biaude.js). @param {() => boolean} estPrete la biaude est chargée */
export function pageHistorique(estPrete) {
    const passe = [];
    const numeros = new WeakMap(); // image => son numéro : deux photos se comparent sans regarder les pixels
    let suivant = 0;
    let attente = null;

    const numero = (image) => {
        if (!numeros.has(image)) numeros.set(image, ++suivant);
        return numeros.get(image);
    };
    const empreinte = ({ reglages, pieces }) => JSON.stringify([reglages, Object.entries(pieces).map(([piece, p]) => [piece, p && numero(p.image)])]);

    return {
        etape: -1,
        etapes: 0,
        remise: false, // une photo est en train d'être remise

        get peutAnnuler() {
            return this.etape > 0 && !this.remise;
        },

        get peutRetablir() {
            return this.etape < this.etapes - 1 && !this.remise;
        },

        /** Un geste vient d'avoir lieu quelque part dans la page. */
        noterBientot(e) {
            if (e?.target.closest?.('[data-sans-historique]')) return;
            clearTimeout(attente);
            attente = setTimeout(() => this.noter(), CALME);
        },

        noter() {
            if (!estPrete() || this.remise || this.aPoser) return;
            const biaude = this.relever();
            const nouvelle = { biaude, empreinte: empreinte(biaude) };
            if (nouvelle.empreinte === passe[this.etape]?.empreinte) return;
            passe.splice(this.etape + 1);
            passe.push(nouvelle);
            if (passe.length > COMBIEN) passe.shift();
            this.etape = passe.length - 1;
            this.etapes = passe.length;
        },

        annuler() {
            clearTimeout(attente);
            this.noter(); // un geste tout juste fait compte aussi
            return this.allerALEtape(this.etape - 1);
        },

        retablir() {
            return this.allerALEtape(this.etape + 1);
        },

        async allerALEtape(etape) {
            if (this.remise || !passe[etape]) return;
            this.remise = true;
            try {
                await this.remettre(passe[etape].biaude);
                this.etape = etape;
                // Les images ont été recopiées : on reprend l'empreinte, sinon on croirait à un changement.
                const biaude = this.relever();
                passe[etape] = { biaude, empreinte: empreinte(biaude) };
            } finally {
                this.remise = false;
            }
        },

        oublierLHistorique() {
            clearTimeout(attente);
            passe.length = 0;
        },
    };
}
