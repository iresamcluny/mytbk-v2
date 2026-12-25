/*
 * Remettre à plat un morceau de tissu pris en photo : quatre coins (et, si le
 * tissu bombe, le milieu de ses bords haut et bas) deviennent un rectangle.
 * Un point est une paire [x, y], en fraction de la photo (0 à 1).
 */
import { borner } from './tissu-porte';
import { creerCanvas } from './tissus';

/** Le passage du carré (u, v de 0 à 1) aux quatre coins, en perspective. */
function perspective([[x0, y0], [x1, y1], [x2, y2], [x3, y3]]) {
    const [dx1, dx2, dx3] = [x1 - x2, x3 - x2, x0 - x1 + x2 - x3];
    const [dy1, dy2, dy3] = [y1 - y2, y3 - y2, y0 - y1 + y2 - y3];
    const d = dx1 * dy2 - dx2 * dy1;
    const g = d ? (dx3 * dy2 - dx2 * dy3) / d : 0;
    const h = d ? (dx1 * dy3 - dx3 * dy1) / d : 0;

    return (u, v) => {
        const w = g * u + h * v + 1;

        return [((x1 - x0 + g * x1) * u + (x3 - x0 + h * x3) * v + x0) / w, ((y1 - y0 + g * y1) * u + (y3 - y0 + h * y3) * v + y0) / w];
    };
}

/** Où tombe le point (u, v) du tissu à plat. `milieux` : ceux du bord haut et du bord bas, ou null. */
export function plaquer(coins, milieux) {
    const droit = perspective(coins);
    const ecart = (v, i) => (milieux ? milieux[i].map((m, k) => m - droit(0.5, v)[k]) : [0, 0]);
    const [haut, bas] = [ecart(0, 0), ecart(1, 1)];

    return (u, v) => {
        const p = droit(u, v);
        const bombe = 4 * u * (1 - u);

        return p.map((c, k) => c + bombe * (haut[k] * (1 - v) + bas[k] * v));
    };
}

export const milieuxDesBords = ([a, b, c, d]) => [
    [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2],
    [(d[0] + c[0]) / 2, (d[1] + c[1]) / 2],
];

/** Découpe et redresse ce morceau de photo, à cette taille. */
export function redresser(photo, coins, milieux, largeur, hauteur) {
    const { width: l, height: h } = photo;
    const enPixels = (p) => [p[0] * l, p[1] * h];
    const placer = plaquer(coins.map(enPixels), milieux?.map(enPixels));
    const source = photo.getContext('2d', { willReadFrequently: true }).getImageData(0, 0, l, h).data;
    const canvas = creerCanvas([largeur, hauteur]);
    const dessin = canvas.getContext('2d');
    const image = dessin.createImageData(largeur, hauteur);

    let n = 0;
    for (let j = 0; j < hauteur; j++) {
        for (let i = 0; i < largeur; i++) {
            const p = placer((i + 0.5) / largeur, (j + 0.5) / hauteur);
            const x = borner(p[0] - 0.5, 0, l - 1.001);
            const y = borner(p[1] - 0.5, 0, h - 1.001);
            const [fx, fy] = [x % 1, y % 1];
            const a = ((y | 0) * l + (x | 0)) * 4;
            const b = a + l * 4;
            for (let c = 0; c < 3; c++) {
                image.data[n + c] = (source[a + c] * (1 - fx) + source[a + 4 + c] * fx) * (1 - fy) + (source[b + c] * (1 - fx) + source[b + 4 + c] * fx) * fy;
            }
            image.data[n + 3] = 255;
            n += 4;
        }
    }
    dessin.putImageData(image, 0, 0);

    return eclaircir(canvas);
}

/** Une photo un peu sombre est remontée doucement, sans toucher aux teintes. */
function eclaircir(canvas) {
    const dessin = canvas.getContext('2d', { willReadFrequently: true });
    const image = dessin.getImageData(0, 0, canvas.width, canvas.height);
    const d = image.data;
    const clartes = [];
    for (let i = 0; i < d.length; i += 64) clartes.push(d[i] * 0.3 + d[i + 1] * 0.59 + d[i + 2] * 0.11);
    clartes.sort((a, b) => a - b);
    const leClair = clartes[Math.floor(clartes.length * 0.98)];
    const force = borner(1 + (236 / Math.max(1, leClair) - 1) * 0.6, 1, 1.45);
    if (force < 1.03) return canvas;
    for (let i = 0; i < d.length; i++) if (i % 4 < 3) d[i] *= force;
    dessin.putImageData(image, 0, 0);

    return canvas;
}

/** La couleur d'un morceau de tissu (médiane), en #rrggbb. */
export function couleurDuTissu(canvas) {
    const { data } = canvas.getContext('2d', { willReadFrequently: true }).getImageData(0, 0, canvas.width, canvas.height);
    const mediane = (c) => {
        const valeurs = [];
        for (let i = c; i < data.length; i += 4) valeurs.push(data[i]);

        return valeurs.sort((a, b) => a - b)[valeurs.length >> 1];
    };

    return `#${[0, 1, 2].map((c) => mediane(c).toString(16).padStart(2, '0')).join('')}`;
}
