/*
 * Le dessin des galons : un bout de ruban, répété sur toute la longueur
 * (galons.js). Le haut du dessin est le bord cousu, le bas celui qui pend.
 */
import { dessinerDrapeau } from './drapeaux';

export const TAILLE_DU_RUBAN = [512, 128];

/** Un motif se répète tous les 32 pixels : 16 fois dans le bout de ruban, sans raccord visible. */
const PAS = 32;

/** La couleur, plus sombre (force < 1) ou plus claire (force > 1). */
function nuance(couleur, force) {
    const canaux = [1, 3, 5].map((i) => Math.min(255, Math.round(parseInt(couleur.slice(i, i + 2), 16) * force)));
    return `rgb(${canaux.join(', ')})`;
}

function piquer(dessin, hauteurs, couleur = 'rgba(0, 0, 0, 0.35)') {
    dessin.strokeStyle = couleur;
    dessin.lineWidth = 3;
    dessin.setLineDash([10, 6]);
    for (const y of hauteurs) {
        dessin.beginPath();
        dessin.moveTo(0, y);
        dessin.lineTo(dessin.canvas.width, y);
        dessin.stroke();
    }
    dessin.setLineDash([]);
}

function rond(dessin, x, y, rayon, rayonY = rayon) {
    dessin.beginPath();
    dessin.ellipse(x, y, rayon, rayonY, 0, 0, Math.PI * 2);
}

/** Fait des trous dans ce qui est déjà dessiné. */
function percer(dessin, faire) {
    dessin.globalCompositeOperation = 'destination-out';
    faire();
    dessin.globalCompositeOperation = 'source-over';
}

function chaquePas(largeur, faire, pas = PAS) {
    for (let x = 0; x < largeur; x += pas) faire(x);
}

/** Style (Galons::STYLES) => son dessin. « image » et « drapeau » sont à part, dans dessinerRuban. */
const STYLES = {
    dentelle(dessin, couleur, l, h) {
        dessin.fillStyle = couleur;
        dessin.fillRect(0, 0, l, h * 0.64);
        chaquePas(l, (x) => {
            dessin.beginPath();
            dessin.arc(x + 16, h * 0.78, 18, 0, Math.PI);
            dessin.lineTo(x, h * 0.62);
            dessin.lineTo(x + PAS, h * 0.62);
            dessin.fill();
        });
        percer(dessin, () => {
            // Jusqu'au bout compris : le petit trou du raccord a ses deux moitiés.
            chaquePas(l + 1, (x) => {
                for (const trou of [[x + 16, h * 0.42, 9, 12], [x, h * 0.3, 4], [x + 16, h * 0.8, 6]]) {
                    rond(dessin, ...trou);
                    dessin.fill();
                }
            });
        });
        dessin.strokeStyle = 'rgba(255, 255, 255, 0.35)';
        dessin.lineWidth = 2;
        chaquePas(l, (x) => {
            rond(dessin, x + 16, h * 0.42, 12, 15);
            dessin.stroke();
        });
        piquer(dessin, [h * 0.1], 'rgba(0, 0, 0, 0.3)');
    },

    dentelle_fine(dessin, couleur, l, h) {
        dessin.fillStyle = couleur;
        dessin.fillRect(0, 0, l, h * 0.55);
        percer(dessin, () => {
            for (let rang = 0; rang < 3; rang++) {
                chaquePas(l + 1, (x) => {
                    rond(dessin, x + (rang % 2 ? 0 : 8), h * 0.12 + rang * 16, 4.5);
                    dessin.fill();
                }, 16);
            }
        });
        chaquePas(l, (x) => {
            for (const [y, rayon] of [[0.6, 6], [0.72, 3]]) {
                rond(dessin, x + 8, h * y, rayon);
                dessin.fill();
            }
        }, 16);
        piquer(dessin, [h * 0.07], 'rgba(0, 0, 0, 0.3)');
    },

    uni(dessin, couleur, l, h) {
        dessin.fillStyle = couleur;
        dessin.fillRect(0, 0, l, h);
    },

    surpique(dessin, couleur, l, h) {
        STYLES.uni(dessin, couleur, l, h);
        piquer(dessin, [14, h - 14]);
    },

    gros_grain(dessin, couleur, l, h) {
        STYLES.uni(dessin, couleur, l, h);
        for (let y = 0; y < h; y += 4) {
            dessin.fillStyle = y % 8 ? 'rgba(255, 255, 255, 0.07)' : 'rgba(0, 0, 0, 0.12)';
            dessin.fillRect(0, y, l, 2);
        }
        dessin.fillStyle = '#f4f2ed';
        dessin.fillRect(0, h * 0.42, l, h * 0.16);
        dessin.fillStyle = nuance(couleur, 0.6);
        dessin.fillRect(0, 0, l, 6);
        dessin.fillRect(0, h - 6, l, 6);
    },

    croquet(dessin, couleur, l, h) {
        // Un trait épais qui serpente ; il déborde des deux bouts pour que le raccord tombe juste.
        dessin.beginPath();
        dessin.moveTo(-PAS, h / 2);
        for (let x = -PAS; x < l + PAS; x += PAS) {
            dessin.quadraticCurveTo(x + 8, h * 0.02, x + 16, h / 2);
            dessin.quadraticCurveTo(x + 24, h * 0.98, x + PAS, h / 2);
        }
        for (const [teinte, epaisseur] of [[nuance(couleur, 0.7), h * 0.4], [couleur, h * 0.36]]) {
            dessin.strokeStyle = teinte;
            dessin.lineWidth = epaisseur;
            dessin.stroke();
        }
    },

    tresse(dessin, couleur, l, h) {
        dessin.fillStyle = nuance(couleur, 0.55);
        dessin.fillRect(0, h * 0.1, l, h * 0.8);
        for (let x = -2 * PAS; x < l + PAS; x += PAS) {
            for (const brin of [[[0, 0.12], [16, 0.12], [48, 0.5], [32, 0.5]], [[32, 0.5], [48, 0.5], [16, 0.88], [0, 0.88]]]) {
                dessin.fillStyle = couleur;
                dessin.beginPath();
                for (const [dx, y] of brin) dessin.lineTo(x + dx, h * y);
                dessin.fill();
            }
            dessin.fillStyle = 'rgba(255, 255, 255, 0.25)';
            dessin.fillRect(x + 4, h * 0.14, 6, 4);
        }
        dessin.fillStyle = nuance(couleur, 0.45);
        dessin.fillRect(0, h * 0.08, l, 5);
        dessin.fillRect(0, h * 0.88, l, 5);
    },

    pompons(dessin, couleur, l, h) {
        dessin.fillStyle = couleur;
        dessin.fillRect(0, 0, l, h * 0.32);
        piquer(dessin, [h * 0.16], 'rgba(0, 0, 0, 0.3)');
        chaquePas(l, (bord) => {
            const x = bord + 16;
            dessin.fillStyle = couleur;
            dessin.fillRect(x - 2, h * 0.3, 4, h * 0.34);
            const boule = dessin.createRadialGradient(x - 4, h * 0.72, 2, x, h * 0.76, 15);
            boule.addColorStop(0, nuance(couleur, 1.35));
            boule.addColorStop(1, nuance(couleur, 0.8));
            dessin.fillStyle = boule;
            rond(dessin, x, h * 0.76, 14);
            dessin.fill();
        });
    },

    satin(dessin, couleur, l, h) {
        const reflet = dessin.createLinearGradient(0, 0, 0, h);
        reflet.addColorStop(0, nuance(couleur, 0.75));
        reflet.addColorStop(0.45, nuance(couleur, 1.25));
        reflet.addColorStop(1, nuance(couleur, 0.7));
        dessin.fillStyle = reflet;
        dessin.fillRect(0, 0, l, h);
        dessin.fillStyle = '#d9ad45';
        dessin.fillRect(0, 0, l, 10);
        dessin.fillRect(0, h - 10, l, 10);
        dessin.fillStyle = 'rgba(255, 240, 200, 0.5)';
        dessin.fillRect(0, 3, l, 2);
        dessin.fillRect(0, h - 7, l, 2);
    },
};

/** Dessine le ruban d'un galon. Le style « image » sans image donne un ruban uni. */
export function dessinerRuban(canvas, { style, couleur, drapeau }, image) {
    const dessin = canvas.getContext('2d');
    const { width: l, height: h } = canvas;
    dessin.clearRect(0, 0, l, h);

    if (style === 'image' && image) {
        // Répétée un nombre entier de fois, à peu près dans ses proportions.
        const fois = Math.max(1, Math.round((l * image.height) / (h * image.width)));
        for (let i = 0; i < fois; i++) dessin.drawImage(image, (i * l) / fois, 0, l / fois, h);
    } else if (style === 'drapeau') {
        dessinerDrapeau(dessin, drapeau, l, h);
        piquer(dessin, [8, h - 8], 'rgba(255, 255, 255, 0.45)');
    } else {
        (STYLES[style] ?? STYLES.uni)(dessin, couleur, l, h);
    }
}
