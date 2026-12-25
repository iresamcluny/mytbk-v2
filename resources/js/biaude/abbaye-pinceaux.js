/*
 * De quoi peindre le décor « Abbaye de Cluny » : la pierre, les baies romanes,
 * les tuiles, dessinées dans des canvas. Dessin maison, sans aucune photo.
 *
 * Dans ces dessins : g = le contexte du canvas, (x, y) = un point et w, h =
 * largeur et hauteur, en mètres réels.
 */
import * as THREE from 'three';
import { petitEcran } from './matieres';
import { borner } from './tissu-porte';

/** Images deux fois moins grandes sur téléphone. */
export const finesse = petitEcran() ? 0.5 : 1;

/** Un tirage toujours pareil : l'abbaye est la même à chaque visite. */
let graine = 1088;
export function hasard() {
    graine = (graine * 16807) % 2147483647;
    return graine / 2147483647;
}

/** Une image de `w` × `h` mètres, à `k` points par mètre, y vers le haut. `f` y dessine ; `rep` : elle se répète. */
export function peindre(w, h, k, f, rep) {
    k *= finesse;
    const c = document.createElement('canvas');
    c.width = Math.round(w * k);
    c.height = Math.round(h * k);
    const g = c.getContext('2d');
    g.setTransform(c.width / w, 0, 0, -c.height / h, 0, c.height);
    f(g, w, h);
    const t = new THREE.CanvasTexture(c);
    t.encoding = THREE.sRGBEncoding;
    t.anisotropy = 8;
    if (rep) t.wrapS = t.wrapT = THREE.RepeatWrapping;
    return t;
}
export const teinter = (c, k) => 'rgb(' + c.map((v) => Math.round(borner(v * k, 0, 255))).join() + ')';

/** Les couleurs de la pierre, en RVB. */
const PIERRE = [226, 208, 172];
export const BORDURE = [240, 227, 198];
const OMBRE = '#4a4238';

export function maconner(g, w, h, bh = 0.55, base = PIERRE) {
    g.fillStyle = teinter(base, 1);
    g.fillRect(0, 0, w, h);
    for (let y = 0, r = 0; y < h; y += bh, r++)
        for (let x = -(r % 2) * 0.5; x < w;) {
            const l = 0.7 + hasard() * 0.7;
            g.fillStyle = teinter(base, 0.9 + hasard() * 0.16);
            g.fillRect(x + 0.02, y + 0.02, l - 0.04, bh - 0.04);
            x += l;
        }
    for (let i = 0; i < (w * h) / 14; i++) {
        const x = hasard() * w,
            y = hasard() * h,
            r = 0.5 + hasard() * 2.2,
            q = g.createRadialGradient(x, y, 0, x, y, r);
        q.addColorStop(0, hasard() < 0.6 ? 'rgba(120,98,66,.10)' : 'rgba(255,246,222,.12)');
        q.addColorStop(1, 'rgba(0,0,0,0)');
        g.fillStyle = q;
        g.fillRect(x - r, y - r, 2 * r, 2 * r);
    }
}
export const arcade = (g, x, y, w, h) => {
    g.beginPath();
    g.moveTo(x - w / 2, y);
    g.lineTo(x - w / 2, y + h - w / 2);
    g.arc(x, y + h - w / 2, w / 2, Math.PI, 0, true);
    g.lineTo(x + w / 2, y);
    g.closePath();
};
// baie romane en plein cintre : encadrement, ébrasement à l'ombre, vide sombre
export function baie(g, x, y, w, h, o = {}) {
    const f = o.cadre ?? 0.32;
    g.fillStyle = teinter(BORDURE, 1);
    arcade(g, x, y, w + 2 * f, h + f);
    g.fill();
    g.strokeStyle = 'rgba(96,76,48,.55)';
    g.lineWidth = 0.07;
    g.stroke();
    g.fillStyle = teinter(PIERRE, 0.66);
    arcade(g, x, y, w, h);
    g.fill();
    g.save();
    arcade(g, x, y, w, h);
    g.clip();
    g.fillStyle = o.aveugle ? teinter(PIERRE, 0.82) : OMBRE;
    arcade(g, x + w * 0.1, y - 0.1, w * (o.aveugle ? 0.92 : 0.86), h - w * 0.1);
    g.fill();
    if (o.abatSons) {
        g.strokeStyle = 'rgba(150,136,116,.75)';
        g.lineWidth = 0.13;
        for (let i = y + 0.4; i < y + h; i += 0.55) {
            g.beginPath();
            g.moveTo(x - w / 2, i);
            g.lineTo(x + w / 2, i + 0.12);
            g.stroke();
        }
    }
    g.restore();
}
export function baiesJumelees(g, x, y, w, h, o) {
    baie(g, x, y, w, h, Object.assign({ aveugle: true, cadre: 0.42 }, o));
    const q = (w - 0.55) / 2;
    for (const s of [-1, 1]) baie(g, x + s * (q / 2 + 0.27), y, q, h * 0.74, { cadre: 0.1, abatSons: true });
    g.fillStyle = teinter(BORDURE, 1.02);
    g.fillRect(x - 0.17, y, 0.34, h * 0.74 - q / 2);
    g.fillStyle = 'rgba(60,44,24,.35)';
    g.fillRect(x + 0.06, y, 0.11, h * 0.74 - q / 2);
    g.fillStyle = teinter(BORDURE, 0.92);
    g.fillRect(x - 0.32, y + h * 0.74 - q / 2 - 0.1, 0.64, 0.35);
}
export const corniche = (g, w, y, t = 0.5) => {
    g.fillStyle = 'rgba(66,50,28,.42)';
    g.fillRect(0, y - 0.28, w, 0.28);
    g.fillStyle = teinter(BORDURE, 1.03);
    g.fillRect(0, y, w, t);
};
// arcatures lombardes sous les corniches
export const arcatures = (g, w, y, n) => {
    for (let i = 0; i < n; i++) {
        const l = w / n;
        g.fillStyle = 'rgba(96,76,46,.62)';
        arcade(g, (i + 0.5) * l, y - 0.75, l * 0.66, 0.75);
        g.fill();
    }
};
export const couvrir = (w, h, c) =>
    peindre(
        w,
        h,
        24,
        (g) => {
            g.fillStyle = teinter(c, 0.9);
            g.fillRect(0, 0, w, h);
            for (let y = 0, r = 0; y < h; y += 0.5, r++)
                for (let x = -(r % 2) * 0.25; x < w; x += 0.5) {
                    g.fillStyle = teinter(c, 0.82 + hasard() * 0.34);
                    g.fillRect(x + 0.02, y + 0.05, 0.46, 0.45);
                }
        },
        true,
    );

// une fenêtre sur deux environ s'allume la nuit : on y rend l'image un peu transparente, c'est le repère lu par brancherLaNuit (abbaye-murs.js)
export const allumer = (g, x, y, w, h, p = 0.5) => {
    if (hasard() > p) return;
    g.save();
    g.globalCompositeOperation = 'destination-out';
    g.fillStyle = 'rgba(0,0,0,' + (0.16 + hasard() * 0.1) + ')';
    g.fillRect(x - w / 2, y, w, h);
    g.restore();
};
