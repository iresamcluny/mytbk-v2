/*
 * Le ciel du décor « Abbaye de Cluny », à trois heures : jour, coucher de
 * soleil, nuit. Peint dans des canvas.
 */
import * as THREE from 'three';
import { finesse, hasard } from './abbaye-pinceaux';

/** Pour chaque heure : le haut du ciel, son dégradé, puis les nuages (couleur, opacité, nombre). */
export const CIELS = [
    ['#5b9bd6', ['#5b9bd6', '#8fc0ea', '#cfe5f6', '#eef4f6'], '255,255,255', 0.26, 17],
    ['#4a5f9e', ['#4a5f9e', '#9a86b4', '#f2a877', '#ffd9a0'], '255,196,160', 0.2, 20],
    ['#0b1430', ['#0b1430', '#14234c', '#2a3d6e', '#46588a'], '120,140,190', 0.07, 9],
];
const ciels = [];
/** L'image du ciel à cette heure, avec ses nuages. */
export function ciel(n) {
    if (ciels[n]) return ciels[n];
    const c = document.createElement('canvas');
    c.width = 2048 * finesse;
    c.height = 1024 * finesse;
    const g = c.getContext('2d');
    g.scale(finesse, finesse);
    const [, C, nu, al, nb] = CIELS[n],
        q = g.createLinearGradient(0, 0, 0, 1024);
    [0, 0.5, 0.86, 1].forEach((p, i) => q.addColorStop(p, C[i]));
    g.fillStyle = q;
    g.fillRect(0, 0, 2048, 1024);
    for (let k = 0; k < nb; k++) {
        const x = hasard() * 2048,
            y = 250 + hasard() * 600,
            s = (0.35 + (y - 250) / 900) * (0.7 + hasard() * 0.7) * (1.1 - (y - 250) / 900),
            m = 34;
        for (let i = 0; i < m; i++) {
            const a = (i / m - 0.5) * 2,
                px = x + a * 190 * s + (hasard() - 0.5) * 30,
                py = y - (1 - a * a) * 46 * s * hasard(),
                r = (24 + hasard() * 44) * s * (1.1 - Math.abs(a) * 0.6);
            for (const o of [-2048, 0, 2048]) {
                const h = g.createRadialGradient(px + o, py, 0, px + o, py, r);
                h.addColorStop(0, 'rgba(' + nu + ',' + al + ')');
                h.addColorStop(1, 'rgba(' + nu + ',0)');
                g.fillStyle = h;
                g.fillRect(px + o - r, py - r, 2 * r, 2 * r);
            }
        }
    }
    const t = new THREE.CanvasTexture(c);
    t.encoding = THREE.sRGBEncoding;
    t.wrapS = THREE.RepeatWrapping;
    return (ciels[n] = t);
}
/** Le dôme du ciel, son plafond, le soleil couchant ou la lune, et les étoiles. */
export function tendreLeCiel(groupe, sol, nettete) {
    const dome = new THREE.Mesh(new THREE.CylinderGeometry(92, 92, 62, 48, 1, true), new THREE.MeshBasicMaterial({ map: ciel(0), side: THREE.BackSide, depthWrite: false }));
    dome.position.y = sol + 30;
    dome.rotation.y = 1.2;
    dome.renderOrder = -10;
    groupe.add(dome);
    const voute = new THREE.Mesh(new THREE.CircleGeometry(93, 32), new THREE.MeshBasicMaterial({ side: THREE.BackSide }));
    voute.rotation.x = -Math.PI / 2;
    voute.position.y = sol + 61;
    groupe.add(voute);
    // soleil couchant et lune, derrière les collines ou au-dessus du bâtiment
    const astre = new THREE.Mesh(new THREE.PlaneGeometry(22, 22), new THREE.MeshBasicMaterial({ transparent: true, depthWrite: false }));
    astre.renderOrder = -9;
    astre.visible = false;
    groupe.add(astre);
    const p = [],
        c = [];
    for (let i = 0; i < 1500; i++) {
        const a = hasard() * 6.283,
            y = 5 + hasard() * 54,
            l = Math.pow(hasard(), 2.2) * 0.9 + 0.1;
        p.push(Math.sin(a) * 90, sol + y, Math.cos(a) * 90);
        c.push(l * (hasard() < 0.2 ? 1 : 0.86), l * 0.92, l * (hasard() < 0.2 ? 0.8 : 1));
    }
    const g = new THREE.BufferGeometry();
    g.setAttribute('position', new THREE.Float32BufferAttribute(p, 3));
    g.setAttribute('color', new THREE.Float32BufferAttribute(c, 3));
    const etoiles = new THREE.Points(
        g,
        new THREE.PointsMaterial({
            size: Math.max(2, 1.5 * nettete),
            sizeAttenuation: false,
            vertexColors: true,
            transparent: true,
            blending: THREE.AdditiveBlending,
            depthWrite: false,
        }),
    );
    etoiles.renderOrder = -9.5;
    etoiles.visible = false;
    groupe.add(etoiles);

    return { dome, voute, astre, etoiles };
}
/** Le soleil couchant (1) ou la lune (2). */
export function dessinerLAstre(n) {
    const c = document.createElement('canvas');
    c.width = c.height = 256;
    const g = c.getContext('2d'),
        q = g.createRadialGradient(128, 128, n === 2 ? 20 : 16, 128, 128, 128);
    q.addColorStop(0, n === 2 ? 'rgba(190,208,255,.40)' : 'rgba(255,226,160,.95)');
    q.addColorStop(0.25, n === 2 ? 'rgba(150,176,240,.12)' : 'rgba(255,196,120,.42)');
    q.addColorStop(1, 'rgba(255,190,120,0)');
    g.fillStyle = q;
    g.fillRect(0, 0, 256, 256);
    g.fillStyle = n === 2 ? '#f4f1e2' : '#fff3cf';
    g.beginPath();
    g.arc(128, 128, n === 2 ? 21 : 18, 0, 7);
    g.fill();
    if (n === 2) {
        g.fillStyle = 'rgba(150,152,160,.35)';
        for (const [x, y, r] of [
            [121, 121, 5],
            [134, 126, 6.5],
            [126, 138, 4],
            [139, 117, 3],
        ]) {
            g.beginPath();
            g.arc(x, y, r, 0, 7);
            g.fill();
        }
    }
    const t = new THREE.CanvasTexture(c);
    t.encoding = THREE.sRGBEncoding;
    return t;
}
