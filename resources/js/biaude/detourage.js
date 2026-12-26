/*
 * Retirer le fond uni d'une image (patch importé) : on efface à partir des
 * bords tout ce qui a la couleur du fond, sans toucher à l'intérieur du dessin.
 */
import { alleger } from './tissus';

/** Écart de couleur avec le fond (de 0 à 441) : en dessous, c'est le fond ; entre les deux, un bord adouci. */
const FOND = 42;
const BORD = 70;

/** Part du tour de l'image qui doit avoir la même couleur pour y voir un fond uni. */
const PRESQUE_TOUT = 0.8;

/**
 * Rend l'image sans son fond, ou null s'il n'y a rien à retirer (déjà
 * transparente, ou photo). `force` : le PG l'a demandé, même si le bord n'est pas uni.
 */
export function retirerLeFond(image, force = false) {
    const canvas = alleger(image);
    const { width: l, height: h } = canvas;
    const dessin = canvas.getContext('2d', { willReadFrequently: true });
    const pixels = dessin.getImageData(0, 0, l, h);
    const p = pixels.data;

    const tour = [];
    for (let x = 0; x < l; x++) tour.push(x, (h - 1) * l + x);
    for (let y = 0; y < h; y++) tour.push(y * l, y * l + l - 1);
    const opaques = tour.filter((i) => p[i * 4 + 3] > 200);
    if (opaques.length < tour.length / 2) return null;

    // La couleur du fond : la plus courante du bord (médiane de chaque composante).
    const fond = [0, 1, 2].map((c) => opaques.map((i) => p[i * 4 + c]).sort((a, b) => a - b)[opaques.length >> 1]);
    const ecart = (i) => Math.hypot(p[i * 4] - fond[0], p[i * 4 + 1] - fond[1], p[i * 4 + 2] - fond[2]);
    if (!force && opaques.filter((i) => ecart(i) < FOND).length < opaques.length * PRESQUE_TOUT) return null;

    const vus = new Uint8Array(l * h);
    const aVoir = tour.filter((i) => ecart(i) < FOND);
    for (const i of aVoir) vus[i] = 1;
    while (aVoir.length) {
        const i = aVoir.pop();
        p[i * 4 + 3] = 0;
        const x = i % l;
        const voisins = [x > 0 ? i - 1 : -1, x < l - 1 ? i + 1 : -1, i - l, i + l];
        for (const v of voisins) {
            if (v < 0 || v >= l * h || vus[v]) continue;
            const e = ecart(v);
            if (e >= BORD) continue;
            vus[v] = 1;
            if (e < FOND) aVoir.push(v);
            else p[v * 4 + 3] = Math.min(p[v * 4 + 3], Math.round((255 * (e - FOND)) / (BORD - FOND)));
        }
    }
    dessin.putImageData(pixels, 0, 0);

    return canvas;
}
