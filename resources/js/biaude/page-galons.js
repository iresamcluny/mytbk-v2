/*
 * La bulle « Galons » : ajouter une petite bande, choisir où elle se coud et à
 * quoi elle ressemble. Le dessin est dans rubans.js, la pose dans galons.js.
 * Sur PC, l'arbre des places s'ouvre aussi au survol du bouton.
 */
import { dessinerRuban, TAILLE_DU_RUBAN } from './rubans';
import { alleger, creerCanvas } from './tissus';

/** Un nouveau galon : de la dentelle sous les fanals. */
const DE_DEPART = { place: 'fanal', cote: 'deux', hauteur: 50, style: 'dentelle', drapeau: 'fr', couleur: '#c62a2f', largeur: 25 };

/** Ce qui change d'une place à l'autre : les épaulettes sont unies, noires et plus fines. */
const SELON_LA_PLACE = { epaule: { style: 'uni', couleur: '#1b1b1d', largeur: 20 } };

/** @param {() => ?object} laScene  @param {Map<string, HTMLCanvasElement>} imagesDesGalons identifiant => image importée */
export function pageGalons(laScene, imagesDesGalons, { places, duCorps, libres }, limites, lireImage) {
    const rubans = new Map(); // identifiant => canvas
    let numero = 0;

    return {
        galons: [], // { id, place, cote, hauteur, style, drapeau, couleur, largeur, apercu }
        galonChoisi: null, // identifiant

        /** Celui qu'on règle. Sans galon, un modèle vide : les champs cachés gardent une valeur. */
        get galon() {
            return this.galons.find(({ id }) => id === this.galonChoisi) ?? { ...DE_DEPART };
        },

        get galonAUnCote() {
            return !duCorps.includes(this.galon.place);
        },

        get galonAUneHauteur() {
            return libres.includes(this.galon.place);
        },

        nomDuGalon(id) {
            const i = this.galons.findIndex((g) => g.id === id);
            return `Galon ${i + 1}, ${places[this.galons[i]?.place]?.toLowerCase()}`;
        },

        /** Un galon de plus. Rend son identifiant, ou null s'il y en a déjà trop. */
        ajouterUnGalon(reglages = {}, image = null) {
            if (this.galons.length >= limites.galons) {
                this.message = `${limites.galons} galons au plus : retires-en un.`;
                return null;
            }
            const id = `galon_${++numero}`;
            rubans.set(id, creerCanvas(TAILLE_DU_RUBAN));
            if (image) imagesDesGalons.set(id, image);
            this.galons.push({ ...DE_DEPART, ...reglages, id, apercu: '' });
            this.choisirLeGalon(id);
            this.reglerLeGalon();

            return id;
        },

        choisirLeGalon(id) {
            this.galonChoisi = id;
            this.relireLesListes();
        },

        /** Le bouton « Ajouter », ou une place de l'arbre : on montre ce galon. */
        nouveauGalon(reglages = {}) {
            if (this.ajouterUnGalon(reglages) && this.bulle === 'galons') this.regarderLaBulle();
        },

        /** Dans l'arbre : le galon de cette place, ou un nouveau. */
        choisirLaPlace(place) {
            this.arbre = null;
            const deja = this.galons.find((g) => g.place === place);
            if (deja) this.choisirLeGalon(deja.id);
            else this.ajouterUnGalon({ place, ...SELON_LA_PLACE[place] });
            if (this.bulle === 'galons') this.regarderLaBulle();
            else this.ouvrir('galons');
        },

        aUnGalon(place) {
            return this.galons.some((g) => g.place === place);
        },

        reglerLeGalon(changements = {}) {
            const { galon } = this;
            if (!galon.id) return;
            Object.assign(galon, changements);
            const ruban = rubans.get(galon.id);
            dessinerRuban(ruban, galon, imagesDesGalons.get(galon.id));
            galon.apercu = ruban.toDataURL();
            laScene()?.galons.poser(galon.id, ruban, { ...galon });
        },

        /** Une autre place : la biaude tourne pour la montrer. */
        deplacerLeGalon() {
            this.reglerLeGalon();
            this.regarderLaBulle();
        },

        async importerPourLeGalon(e) {
            const fichier = e.target.files[0];
            if (!fichier || !this.galon.id) return;
            try {
                imagesDesGalons.set(this.galon.id, alleger(await lireImage(fichier), 512));
                this.reglerLeGalon({ style: 'image' });
                this.message = `Image « ${fichier.name} » posée.`;
            } catch {
                this.message = 'Cette image ne se lit pas. Essaie un PNG ou un JPG.';
            }
            e.target.value = '';
        },

        dupliquerLeGalon() {
            const { id, apercu, ...reglages } = this.galon;
            this.ajouterUnGalon(reglages, imagesDesGalons.get(id));
        },

        retirerLeGalon() {
            this.enleverLeGalon(this.galonChoisi);
            this.message = 'Galon retiré.';
        },

        enleverLeGalon(id) {
            laScene()?.galons.retirer(id);
            rubans.delete(id);
            imagesDesGalons.delete(id);
            this.galons = this.galons.filter((g) => g.id !== id);
            if (this.galonChoisi === id) this.choisirLeGalon(this.galons[0]?.id ?? null);
        },

        enleverTousLesGalons() {
            for (const { id } of [...this.galons]) this.enleverLeGalon(id);
        },
    };
}
