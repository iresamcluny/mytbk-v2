/*
 * La vidéo 360° : la biaude fait un tour complet, filmée par le navigateur
 * (MediaRecorder). En MP4 si le navigateur sait, sinon en WebM.
 */
import { enModeSombre, peindreLeBandeau, peindreLeCiel } from './decor-image';
import { creerCanvas } from './tissus';

const TAILLE = [720, 900];
const IMAGES_PAR_SECONDE = 30;
const DUREE = 6000; // en millisecondes
const DEBIT = 5e6;
const FORMATS = ['video/mp4;codecs=avc1', 'video/mp4', 'video/webm;codecs=vp9', 'video/webm;codecs=vp8', 'video/webm'];

export const saitFilmer = () => 'MediaRecorder' in window && 'captureStream' in HTMLCanvasElement.prototype;

/**
 * @param {object} scene scene.js
 * @param {object} identite buque, fam's, bande, prom's (bandeau)
 * @param {(part: number) => void} avancement de 0 à 1
 * @param {AbortSignal} arret
 * @returns {Promise<{video: Blob, extension: string}|null>} null si on a arrêté
 */
export async function filmer(scene, identite, avancement, arret) {
    const [largeur, hauteur] = TAILLE;
    const canvas = creerCanvas(TAILLE);
    const dessin = canvas.getContext('2d');
    const format = FORMATS.find((f) => MediaRecorder.isTypeSupported(f));
    const flux = canvas.captureStream(IMAGES_PAR_SECONDE);
    const camera = new MediaRecorder(flux, { mimeType: format, videoBitsPerSecond: DEBIT });
    const morceaux = [];
    camera.ondataavailable = ({ data }) => data.size && morceaux.push(data);
    const finie = new Promise((fini) => (camera.onstop = fini));

    const nuit = enModeSombre();
    const debut = performance.now();
    const dessinerLImage = (temps) => {
        const part = Math.min(1, (temps - debut) / DUREE);
        peindreLeCiel(dessin, largeur, hauteur, true, nuit);
        dessin.drawImage(scene.filmer({ largeur, hauteur, part, temps }), 0, 0, largeur, hauteur);
        peindreLeBandeau(dessin, largeur, hauteur, identite);
        avancement(part);

        return part < 1;
    };
    try {
        dessinerLImage(debut);
        camera.start(250);
        await new Promise((fini, rate) => {
            const suivante = (temps) => {
                try {
                    if (!arret.aborted && dessinerLImage(temps)) requestAnimationFrame(suivante);
                    else fini();
                } catch (e) {
                    rate(e);
                }
            };
            requestAnimationFrame(suivante);
        });
    } finally {
        if (camera.state !== 'inactive') camera.stop();
        for (const piste of flux.getTracks()) piste.stop();
        scene.reprendre();
    }
    await finie;
    if (arret.aborted) return null;

    return { video: new Blob(morceaux, { type: format }), extension: format.includes('mp4') ? 'mp4' : 'webm' };
}
