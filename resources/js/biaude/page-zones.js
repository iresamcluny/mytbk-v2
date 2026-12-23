/*
 * La bulle « Remplir le gris » : chaque zone grise prend une couleur ou une
 * image, et se copie en miroir de l'autre côté. Sur PC, l'arbre des zones
 * s'ouvre aussi au survol du bouton.
 */
import { retourner } from './tissus';

/** Le temps de passer du bouton à l'arbre sans qu'il se ferme, en millisecondes. */
const DELAI_DE_L_ARBRE = 220;

export const zonesGrises = (zones) => Object.fromEntries(zones.map((zone) => [zone, { couleur: null, cadrage: 'remplir' }]));

/** L'autre côté : « dos_gauche » => « dos_droit ». Le dépucelage n'en a pas. */
const enFace = (zone) => (zone.endsWith('_gauche') ? zone.replace('_gauche', '_droit') : zone.endsWith('_droit') ? zone.replace('_droit', '_gauche') : null);

/** @param {() => ?object} laScene  @param {Object<string, ?(HTMLImageElement|HTMLCanvasElement)>} images pièce => image */
export function pageZones(laScene, images, nomsDesZones) {
    let fermeture = null;

    return {
        zones: zonesGrises(Object.keys(nomsDesZones)),
        zone: 'depucelage', // celle qu'on règle
        arbre: null, // l'arbre ouvert au survol d'un bouton, { de: 'gris' ou 'galons', x, y }, ou null

        get nomDeLaZone() {
            return nomsDesZones[this.zone];
        },

        get zoneRemplie() {
            return Boolean(this.zones[this.zone].couleur) || this.portees[`zone_${this.zone}`];
        },

        get aUnAutreCote() {
            return enFace(this.zone) !== null;
        },

        /** Le point devant le nom d'une zone, dans l'arbre : sa couleur, ou le repère si elle a une image. */
        pointDeLaZone(zone) {
            return { background: this.zones[zone].couleur ?? (this.portees[`zone_${zone}`] ? 'var(--mytbk-repere)' : '') };
        },

        choisirLaZone(zone) {
            this.zone = zone;
            this.arbre = null;
            this.designerLaZone(null);
            this.dessinerLaZone(zone);
            if (this.bulle === 'gris') this.regarderLaBulle();
            else this.ouvrir('gris');
        },

        /** La zone s'allume sur la biaude quand on passe sur son nom. */
        designerLaZone(zone) {
            laScene()?.designer(zone ? `zone_${zone}` : null);
        },

        /** Au survol de « Remplir le gris » ou de « Galons ». */
        ouvrirLArbre(de, e) {
            if (!window.matchMedia('(hover: hover) and (min-width: 1024px)').matches) return;
            clearTimeout(fermeture);
            const bouton = e.currentTarget.getBoundingClientRect();
            const cadre = this.$root.getBoundingClientRect();
            this.arbre = { de, x: bouton.right - cadre.left + 12, y: (bouton.top + bouton.bottom) / 2 - cadre.top };
            // En face du bouton, mais toujours en entier dans la page.
            this.$nextTick(() => {
                const moitie = this.$refs[`arbre_${de}`].offsetHeight / 2 + 12;
                if (this.arbre?.de === de) this.arbre.y = Math.max(moitie, Math.min(cadre.height - moitie, this.arbre.y));
            });
        },

        /** Toujours un endroit, même fermé : sans quoi Alpine rétablit le style d'origine et l'arbre reparaît. */
        get placeDeLArbre() {
            return { left: `${this.arbre?.x ?? 0}px`, top: `${this.arbre?.y ?? 0}px` };
        },

        garderLArbre() {
            clearTimeout(fermeture);
        },

        fermerLArbre() {
            clearTimeout(fermeture);
            fermeture = setTimeout(() => (this.arbre = null), DELAI_DE_L_ARBRE);
        },

        colorerLaZone(couleur) {
            this.zones[this.zone].couleur = couleur;
            this.poserImage(`zone_${this.zone}`, null, null);
            this.message = '';
        },

        cadrerLaZone(cadrage) {
            this.zones[this.zone].cadrage = cadrage;
            this.dessinerLaZone(this.zone);
        },

        griserLaZone() {
            this.colorerLaZone(null);
            this.message = 'Tissu gris remis.';
        },

        copierLaZone() {
            const autre = enFace(this.zone);
            const image = images[`zone_${this.zone}`];
            this.zones[autre] = { ...this.zones[this.zone] };
            this.poserImage(`zone_${autre}`, image ? retourner(image) : null, null);
            this.message = `Copié en miroir : ${nomsDesZones[autre].toLowerCase()}.`;
        },
    };
}
