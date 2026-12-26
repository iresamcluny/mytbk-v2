/*
 * Montrer sa biaude au Zagrisoscope (depuis la bulle « Apparences »), et
 * reprendre les galons et les couleurs de celle d'un autre.
 */
import { peindreLeCiel } from './decor-image';
import * as serveur from './serveur';
import { creerCanvas } from './tissus';

/** L'image de la liste : de face et de dos, côte à côte. */
const VIGNETTE = [640, 400];

/** @param {() => ?object} laScene  @param {?object} partages adresses, et si on montre déjà sa biaude */
export function pageZagrisoscope(laScene, partages) {
    return {
        montree: partages?.montree ?? false,
        accord: false,
        inspirer: partages?.inspirer ?? false,

        async montrerLaBiaude() {
            this.enregistrement = true;
            this.message = 'Envoi au Zagrisoscope…';
            try {
                const choix = { accord: this.accord || this.montree, inspirer: this.inspirer };
                await this.envoyer((reglages, pieces) => serveur.montrer(partages.zagrisoscope, reglages, pieces, choix), { vignette: await this.faireLaVignette() });
                this.message = this.montree ? 'Ta biaude du Zagrisoscope est à jour.' : 'Ta biaude est au Zagrisoscope.';
                this.montree = true;
            } catch (e) {
                this.message = this.expliquer(e);
            }
            this.enregistrement = false;
        },

        async retirerDuZagrisoscope() {
            try {
                await serveur.retirer(partages.zagrisoscope);
                this.montree = false;
                this.accord = false;
                this.message = 'Ta biaude n’est plus au Zagrisoscope.';
            } catch {
                this.message = 'Le retrait a échoué. Réessaie.';
            }
        },

        faireLaVignette() {
            const canvas = creerCanvas(VIGNETTE);
            const dessin = canvas.getContext('2d');
            const [largeur, hauteur] = [VIGNETTE[0] / 2, VIGNETTE[1]];
            peindreLeCiel(dessin, ...VIGNETTE, false);
            ['face', 'dos'].forEach((pose, i) => {
                laScene().photographier({ largeur, hauteur, pose, seule: true }, (biaude) => dessin.drawImage(biaude, i * largeur, 0));
            });

            return new Promise((fini) => canvas.toBlob(fini, 'image/webp', 0.88));
        },

        /** Les galons, les couleurs des zones et des manches ; ni ses images, ni sa moutarde, ni sa bande. */
        async sInspirer(adresse) {
            try {
                const { galons, zones, manches } = await serveur.lireLePartage(adresse);
                this.noter(); // « Annuler » rend la biaude d'avant
                this.enleverTousLesGalons();
                for (const galon of galons) this.ajouterUnGalon(galon);
                for (const [zone, couleur] of Object.entries(zones)) if (couleur) this.zones[zone].couleur = couleur;
                this.dessinerLesZones();
                const tranche = (couleur) => (couleur ? { couleur } : {});
                const reprendre = ({ coupes, tranches }) => ({ coupes, tranches: tranches.map(tranche), posees: [] });
                this.manches = { liees: manches.liees, gauche: reprendre(manches.gauche), droite: reprendre(manches.liees ? manches.gauche : manches.droite) };
                this.prevenir('Ses galons et ses couleurs sont sur ta biaude. « Annuler » les retire.');
            } catch {
                this.prevenir('Cette biaude ne se reprend plus : son auteur ne le permet pas, ou l’a retirée.');
            }
        },
    };
}
