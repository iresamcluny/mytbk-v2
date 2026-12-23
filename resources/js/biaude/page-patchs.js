/*
 * La bulle « Patchs et pins » : importer, poser, régler, dupliquer, retirer.
 * La pose elle-même est dans scene.js (gestes) et patchs.js (décalque).
 */
import { alleger } from './tissus';

/** Taille de départ, en millimètres. */
const TAILLES_DE_DEPART = { patch: 80, pin: 35 };

const A_POSER = 'Appuie sur la biaude pour le poser.';

/** @param {() => object} laScene  @param {Map<string, HTMLCanvasElement>} imagesDesPatchs identifiant => image */
export function pagePatchs(laScene, imagesDesPatchs, limites, lireImage) {
    let numero = 0;

    return {
        patchs: [], // { id, genre, taille, rotation, apercu }
        patchChoisi: null, // identifiant
        genreDePatch: 'patch',
        aPoser: null, // identifiant du patch en train d'être posé

        get patch() {
            return this.patchs.find(({ id }) => id === this.patchChoisi) ?? null;
        },

        nomDuPatch(id) {
            const i = this.patchs.findIndex((p) => p.id === id);
            return `${this.patchs[i]?.genre === 'pin' ? 'Pin' : 'Patch'} ${i + 1}`;
        },

        /** Un patch de plus dans la liste, pas encore posé. Rend son identifiant, ou null s'il y en a déjà trop. */
        ajouterUnPatch(image, reglages) {
            if (this.patchs.length >= limites.patchs) {
                this.message = `${limites.patchs} patchs et pins au plus : retires-en un.`;
                return null;
            }
            const id = `decalque_${++numero}`;
            const reduite = alleger(image);
            imagesDesPatchs.set(id, reduite);
            this.patchs.push({ id, ...reglages, apercu: alleger(reduite, 96).toDataURL() });
            laScene().patchs.ajouter(id, reduite, reglages);

            return id;
        },

        async importerUnPatch(e) {
            const fichier = e.target.files[0];
            if (!fichier) return;
            try {
                const genre = this.genreDePatch;
                const id = this.ajouterUnPatch(await lireImage(fichier), { genre, taille: TAILLES_DE_DEPART[genre], rotation: 0 });
                if (id) this.commencerAPoser(id);
            } catch {
                this.message = 'Cette image ne se lit pas. Essaie un PNG ou un JPG.';
            }
            e.target.value = '';
        },

        choisirLePatch(id) {
            this.patchChoisi = id;
            if (this.patch) this.genreDePatch = this.patch.genre;
        },

        commencerAPoser(id) {
            if (this.aPoser) this.renoncerAPoser();
            this.choisirLePatch(id);
            this.aPoser = id;
            this.message = A_POSER;
            laScene().patchs.commencerAPoser(id);
        },

        patchPose(id) {
            this.aPoser = null;
            this.choisirLePatch(id);
            this.message = 'Posé. Fais-le glisser pour le déplacer.';
        },

        /** Échap ou « Annuler » : il revient où il était, ou disparaît s'il n'était nulle part. */
        renoncerAPoser() {
            const id = this.aPoser;
            this.aPoser = null;
            if (!laScene().patchs.annulerLaPose()) this.enleverLePatch(id);
            this.message = 'Pose annulée.';
        },

        changerLeGenre(genre) {
            this.genreDePatch = genre;
            if (this.patch) this.patch.genre = genre;
            this.reglerLePatch();
        },

        reglerLePatch() {
            if (this.patch) laScene().patchs.regler(this.patch.id, { ...this.patch });
        },

        dupliquerLePatch() {
            const { id: modele, genre, taille, rotation } = this.patch;
            const id = this.ajouterUnPatch(imagesDesPatchs.get(modele), { genre, taille, rotation });
            if (id) this.commencerAPoser(id);
        },

        retirerLePatch() {
            this.enleverLePatch(this.patchChoisi);
            this.message = 'Retiré.';
        },

        enleverLePatch(id) {
            if (this.aPoser === id) this.aPoser = null;
            laScene().patchs.retirer(id);
            imagesDesPatchs.delete(id);
            this.patchs = this.patchs.filter((p) => p.id !== id);
            if (this.patchChoisi === id) this.choisirLePatch(this.patchs[0]?.id ?? null);
        },

        enleverTousLesPatchs() {
            for (const { id } of [...this.patchs]) this.enleverLePatch(id);
        },
    };
}
