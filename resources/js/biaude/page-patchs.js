/*
 * La bulle « Patchs et pins » : importer (fond uni retiré), prendre dans la
 * bibliothèque, broder un texte, poser, régler, dupliquer, retirer.
 * La pose elle-même est dans scene.js (gestes) et patchs.js (décalque).
 */
import { dessinerLeModele, MODELES } from './bibliotheque';
import { broder, POLICES_BRODEES } from './broderie';
import { retirerLeFond } from './detourage';
import { alleger } from './tissus';

/** Taille de départ, en millimètres. */
const TAILLES_DE_DEPART = { patch: 80, pin: 35 };

const A_POSER = 'Appuie sur la biaude pour le poser.';

/** Un texte brodé est d'autant plus large qu'il est long (en millimètres). */
const tailleDuTexte = (texte) => Math.min(300, Math.max(50, texte.length * 19));

/**
 * @param {() => object} laScene
 * @param {Map<string, HTMLCanvasElement>} imagesDesPatchs identifiant => image
 * @param {?string} logoDuFanal l'image « icône des fanals » déposée sur le serveur : un pin de plus dans la bibliothèque
 */
export function pagePatchs(laScene, imagesDesPatchs, limites, lireImage, logoDuFanal) {
    let numero = 0;
    const modeles = [...MODELES, ...(logoDuFanal ? [{ nom: 'B²', genre: 'pin', image: logoDuFanal }] : [])];

    return {
        patchs: [], // { id, genre, taille, rotation, apercu }
        patchChoisi: null, // identifiant
        genreDePatch: 'patch',
        aPoser: null, // identifiant du patch en train d'être posé
        sansFond: true, // retirer le fond uni des images importées
        bibliotheque: modeles.map(({ nom }) => ({ nom, apercu: '' })),
        broderie: { texte: '', police: 'UnifrakturMaguntia', fil: '#e9bc55', ecusson: false, fond: '#151c2b' },
        policesBrodees: POLICES_BRODEES,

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
                const image = await lireImage(fichier);
                const detouree = this.sansFond ? retirerLeFond(image) : null;
                this.poserUnNouveau(detouree ?? image, genre);
                if (detouree && this.aPoser) this.message = `Fond retiré. ${A_POSER}`;
            } catch {
                this.message = 'Cette image ne se lit pas. Essaie un PNG ou un JPG.';
            }
            e.target.value = '';
        },

        poserUnNouveau(image, genre, taille = TAILLES_DE_DEPART[genre]) {
            const id = this.ajouterUnPatch(image, { genre, taille, rotation: 0 });
            if (id) this.commencerAPoser(id);
        },

        /** Les aperçus de la bibliothèque : dessinés à l'ouverture de la bulle, car certains suivent la fam's et la bande. */
        async dessinerLaBibliotheque() {
            for (const [i, modele] of modeles.entries()) {
                if (this.bibliotheque[i].apercu && !modele.suit) continue;
                const dessin = await this.lireLeModele(modele).catch(() => null);
                if (dessin) this.bibliotheque[i].apercu = alleger(dessin, 96).toDataURL();
            }
        },

        async lireLeModele(modele) {
            return modele.image ? lireImage(modele.image) : dessinerLeModele(modele, { fams: this.moutarde.fams, couleurs: this.couleursDeLaBande });
        },

        async prendreUnModele(i) {
            this.poserUnNouveau(await this.lireLeModele(modeles[i]), modeles[i].genre);
        },

        async broderLeTexte() {
            const texte = this.broderie.texte.trim();
            if (!texte) {
                this.message = 'Écris d’abord le texte à broder.';
                return;
            }
            this.poserUnNouveau(await broder({ ...this.broderie, texte }), 'patch', tailleDuTexte(texte));
        },

        /** Sur demande : même si le bord de l'image n'est pas tout à fait uni. */
        retirerLeFondDuPatch() {
            const { id } = this.patch;
            const detouree = retirerLeFond(imagesDesPatchs.get(id), true);
            if (!detouree) {
                this.message = 'Cette image a déjà un fond transparent.';
                return;
            }
            imagesDesPatchs.set(id, detouree);
            this.patch.apercu = alleger(detouree, 96).toDataURL();
            laScene().patchs.changerLImage(id, detouree);
            this.message = 'Fond retiré.';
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
