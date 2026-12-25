/*
 * Le mode Admirer : le mannequin qui porte la biaude et marche, le décor
 * « Abbaye de Cluny » à trois heures de la journée, et la réalité augmentée
 * (la biaude devant la caméra du téléphone).
 */
import { enregistrerLeFichier, nomDeFichier } from './decor-image';
import { creerCanvas } from './tissus';

export const HEURES = ['Jour', 'Coucher de soleil', 'Nuit'];

const SANS_CAMERA = {
    NotFoundError: 'Aucune caméra sur cet appareil.',
    NotAllowedError: 'La caméra est refusée. Autorise-la pour ce site dans les réglages du navigateur, puis réessaie.',
};

/** @param {() => ?object} laScene */
export function pageAdmirer(laScene) {
    let camera = null; // le flux vidéo
    let angleDeDepart = null;

    /** Le téléphone tourne autour de la biaude : elle tourne d'autant dans l'autre sens. */
    const suivreLeTelephone = ({ alpha }) => {
        if (alpha === null) return;
        const angle = (alpha * Math.PI) / 180;
        angleDeDepart ??= angle;
        laScene()?.tournerAvecLeTelephone(Math.atan2(Math.sin(angleDeDepart - angle), Math.cos(angleDeDepart - angle)));
    };

    return {
        rendu: false, // mode Admirer
        mannequin: true, // on le voit dès qu'on admire ; il peut être retiré
        marche: false,
        heure: null, // le décor : son heure (0, 1, 2), ou null
        enPreparation: false,
        sansBoutons: false,
        realite: false,

        async changerDeMode(rendu) {
            this.rendu = rendu;
            this.sansBoutons = false;
            this.aReinitialiser = false;
            if (rendu) this.fermer();
            laScene()?.permettreLaSelection(!rendu);
            await this.$nextTick(); // les boutons du mode sont là : on les mesure
            this.faireDeLaPlace();
            await this.porterLaBiaude(rendu && this.mannequin && !this.realite);
        },

        async porterLaBiaude(oui) {
            this.enPreparation = oui;
            try {
                await laScene()?.mannequin.porter(oui);
                if (oui) laScene()?.mannequin.marcher(this.marche);
            } catch (e) {
                console.warn('Mannequin illisible', e); // la biaude seule reste belle
                this.mannequin = false;
            }
            this.enPreparation = false;
        },

        basculerLeMannequin() {
            this.mannequin = !this.mannequin;
            return this.porterLaBiaude(this.mannequin);
        },

        basculerLaMarche() {
            this.marche = !this.marche;
            laScene()?.mannequin.marcher(this.marche);
        },

        async changerLeDecor(heure) {
            this.enPreparation = true;
            try {
                await laScene()?.mettreLeDecor(heure);
                this.heure = heure;
            } catch (e) {
                console.warn('Décor illisible', e);
            }
            this.enPreparation = false;
        },

        get nomDeLHeure() {
            return HEURES[this.heure] ?? '';
        },

        /** Sur téléphone, un appui sur la biaude cache les boutons, un autre les ramène. */
        cacherLesBoutons() {
            if (this.rendu && !this.realite) this.sansBoutons = !this.sansBoutons;
        },

        /* ---------------- Réalité augmentée ---------------- */

        async ouvrirLaRealite() {
            this.fenetre = null;
            try {
                camera = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } }, audio: false });
            } catch (e) {
                this.prevenir(SANS_CAMERA[e?.name] ?? 'La caméra n’est pas disponible sur cet appareil.');
                return;
            }
            // iPhone : l'orientation du téléphone se demande, et seulement après un appui.
            await window.DeviceOrientationEvent?.requestPermission?.().catch(() => {});
            this.realite = true;
            await this.changerDeMode(true);
            this.$refs.camera.srcObject = camera;
            await this.$refs.camera.play().catch(() => {});
            angleDeDepart = null;
            laScene()?.realiteAugmentee(true);
            window.addEventListener('deviceorientation', suivreLeTelephone);
        },

        async quitterLaRealite() {
            if (!camera) return;
            window.removeEventListener('deviceorientation', suivreLeTelephone);
            for (const piste of camera.getTracks()) piste.stop();
            camera = null;
            this.realite = false;
            laScene()?.realiteAugmentee(false);
            if (this.$refs.camera) this.$refs.camera.srcObject = null;
            await this.porterLaBiaude(this.rendu && this.mannequin);
        },

        /** Ce que montre la caméra, avec la biaude devant. */
        async photographierLaRealite() {
            const { camera: video, scene: vue } = this.$refs;
            const canvas = creerCanvas([vue.width, vue.height]);
            const dessin = canvas.getContext('2d');
            const echelle = Math.max(canvas.width / video.videoWidth, canvas.height / video.videoHeight);
            const [l, h] = [video.videoWidth * echelle, video.videoHeight * echelle];
            dessin.drawImage(video, (canvas.width - l) / 2, (canvas.height - h) / 2, l, h);
            laScene().photographier({ largeur: canvas.width, hauteur: canvas.height, pose: 'actuelle', seule: true }, (biaude) => dessin.drawImage(biaude, 0, 0));
            const photo = await new Promise((fini) => canvas.toBlob(fini, 'image/jpeg', 0.92));
            enregistrerLeFichier(`${nomDeFichier('ma-biaude-chez-moi', this.moutarde.buque)}.jpg`, photo);
        },
    };
}
