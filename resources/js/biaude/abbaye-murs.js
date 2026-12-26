/*
 * Les murs du décor « Abbaye de Cluny », d'après les vrais volumes, simplifiés :
 * clocher de l'Eau-Bénite sur le bras du grand transept, tour de l'Horloge,
 * bâtiment du XVIIIe siècle, maisons du bourg. Les détails sont peints
 * (abbaye-pinceaux.js). Tout est en mètres réels ; abbaye.js met à l'échelle.
 */
import * as THREE from 'three';
import { allumer, arcade, arcatures, baie, baiesJumelees, BORDURE, corniche, couvrir, hasard, maconner, peindre, teinter } from './abbaye-pinceaux';
import { petitEcran } from './matieres';
import { borner } from './tissu-porte';

/** D'où vient le soleil : du même côté que la lumière de la biaude. */
const SOLEIL = new THREE.Vector3(-0.5, 0.62, 0.6).normalize();

/** Teinte de l'heure (uT), force des projecteurs (uF) et des fenêtres allumées (uW). */
export const eclairage = { uT: { value: new THREE.Color(1, 1, 1) }, uF: { value: 0 }, uW: { value: 0 } };
function brancherLaNuit(m) {
    m.onBeforeCompile = (nuanceur) => {
        Object.assign(nuanceur.uniforms, eclairage);
        nuanceur.vertexShader = 'varying float vY;\n' + nuanceur.vertexShader.replace('#include <begin_vertex>', '#include <begin_vertex>\nvY=position.y;');
        nuanceur.fragmentShader =
            'uniform vec3 uT;uniform float uF,uW;varying float vY;\n' +
            nuanceur.fragmentShader.replace('#include <map_fragment>', '#include <map_fragment>\nfloat al=texelColor.a;diffuseColor.a=1.;').replace(
                '#include <color_fragment>',
                `#include <color_fragment>
    float lw=clamp((1.-al)*6.,0.,1.)*uW;diffuseColor.rgb*=uT+uF*vec3(1.,.60,.27)*(.30+.95*exp(-vY*.055)+.45*exp(-abs(vY-34.)*.12));
    diffuseColor.rgb=mix(diffuseColor.rgb,vec3(1.,.58,.20)*(.75+.5*al),lw);`,
            );
    };
}

/** Image => ses murs : tout ce qui partage une image est réuni en un seul objet. */
const murs = new Map();

// quadrilatère a,b,c,d (sens trigonométrique vu de dehors), éclairé selon son orientation
function quadrilatere(map, a, b, c, d, uv, clarte = 1) {
    let A = murs.get(map);
    if (!A) murs.set(map, (A = { p: [], u: [], c: [] }));
    const v = (i, o) => new THREE.Vector3(i[0] - o[0], i[1] - o[1], i[2] - o[2]),
        n = v(b, a).cross(v(d, a)).normalize();
    if (!n.lengthSq()) n.copy(v(c, a).cross(v(d, a)).normalize());
    const L = Math.max(0, n.dot(SOLEIL)),
        l = clarte * (0.6 + 0.46 * L),
        q = [l * 1.02, l * 0.995, l * (0.94 + 0.12 * (1 - L))];
    for (const [P, i] of [
        [a, 0],
        [b, 1],
        [c, 2],
        [a, 0],
        [c, 2],
        [d, 3],
    ]) {
        A.p.push(P[0], P[1], P[2]);
        A.u.push(uv[i][0], uv[i][1]);
        A.c.push(...q);
    }
}
const UNE_FOIS = [
        [0, 0],
        [1, 0],
        [1, 1],
        [0, 1],
    ],
    repeter = (w, h) => [
        [0, 0],
        [w, 0],
        [w, h],
        [0, h],
    ];
function boite(front, side, x, y, z, w, h, d, us = UNE_FOIS) {
    const x0 = x - w / 2,
        x1 = x + w / 2,
        z0 = z - d / 2,
        z1 = z + d / 2,
        y1 = y + h;
    quadrilatere(front, [x0, y, z1], [x1, y, z1], [x1, y1, z1], [x0, y1, z1], UNE_FOIS);
    quadrilatere(side, [x1, y, z1], [x1, y, z0], [x1, y1, z0], [x1, y1, z1], us);
    quadrilatere(side, [x0, y, z0], [x0, y, z1], [x0, y1, z1], [x0, y1, z0], us);
}
// toit à deux pans ou en croupe, faîtage selon x (retrait e aux extrémités)
function toit(m, x, y, z, w, h, d, e, s = 6) {
    const x0 = x - w / 2,
        x1 = x + w / 2,
        z0 = z - d / 2,
        z1 = z + d / 2,
        yt = y + h,
        l = Math.hypot(h, d / 2) / s;
    quadrilatere(
        m,
        [x0, y, z1],
        [x1, y, z1],
        [x1 - e, yt, z],
        [x0 + e, yt, z],
        [
            [0, 0],
            [w / s, 0],
            [(w - e) / s, l],
            [e / s, l],
        ],
    );
    if (e) {
        quadrilatere(
            m,
            [x1, y, z1],
            [x1, y, z0],
            [x1 - e, yt, z],
            [x1 - e, yt, z],
            [
                [0, 0],
                [d / s, 0],
                [d / 2 / s, l],
                [d / 2 / s, l],
            ],
        );
        quadrilatere(
            m,
            [x0, y, z0],
            [x0, y, z1],
            [x0 + e, yt, z],
            [x0 + e, yt, z],
            [
                [0, 0],
                [d / s, 0],
                [d / 2 / s, l],
                [d / 2 / s, l],
            ],
        );
    }
}
function tourelle(map, x, z, r, y, h, n, rot, r2 = r, uv = UNE_FOIS, clarte) {
    for (let i = 0; i < n; i++) {
        const a = rot + (i / n) * Math.PI * 2,
            b = rot + ((i + 1) / n) * Math.PI * 2,
            P = (t, q, yy) => [x + Math.sin(t) * q, yy, z + Math.cos(t) * q];
        if (Math.cos((a + b) / 2) < -0.35) continue;
        quadrilatere(map, P(a, r, y), P(b, r, y), P(b, r2, y + h), P(a, r2, y + h), uv, clarte);
    }
}

/** L'abbaye entière, en mètres réels, posée au sol en (0, 0). */
export function construireLAbbaye() {
    const ardoise = couvrir(6, 6, [112, 122, 140]),
        tuile = couvrir(6, 6, [176, 112, 80]),
        mur = peindre(12, 12, 16, (g, w, h) => maconner(g, w, h), true),
        bordure = peindre(4, 1, 16, (g, w, h) => {
            g.fillStyle = teinter(BORDURE, 1);
            g.fillRect(0, 0, w, h);
            g.fillStyle = 'rgba(80,60,34,.35)';
            g.fillRect(0, 0, w, 0.22);
        });
    /* --- clocher de l'Eau-Bénite, sur le bras sud du grand transept --- */
    const X = 0,
        W = 15,
        D = 16,
        transept = peindre(W, 31, 22, (g, w, h) => {
            maconner(g, w, h);
            baie(g, w / 2, 3, 3.4, 8.5, { cadre: 0.6 });
            allumer(g, w / 2, 3.2, 2.4, 6.2, 1);
            for (const x of [3.6, w - 3.6]) baie(g, x, 14.2, 1.9, 6, { cadre: 0.35 });
            baie(g, w / 2, 14.2, 2.4, 7.4, { cadre: 0.45 });
            for (const x of [4.2, w / 2, w - 4.2]) baie(g, x, 24, 1.5, 3.6, { cadre: 0.3 });
            corniche(g, w, 12.4);
            corniche(g, w, 22.8, 0.4);
            arcatures(g, w, 30.2, 13);
            corniche(g, w, 30.3, 0.7);
        });
    boite(transept, mur, X, 0, 0, W, 31, D, repeter(D / 12, 31 / 12));
    for (const s of [-1, 1]) {
        boite(mur, mur, X + s * (W / 2 - 0.6), 0, D / 2 + 0.7, 2.1, 27, 1.6, repeter(0.13, 2.2));
        quadrilatere(
            ardoise,
            [X + s * (W / 2 - 0.6) - 1.05, 27, D / 2 + 1.5],
            [X + s * (W / 2 - 0.6) + 1.05, 27, D / 2 + 1.5],
            [X + s * (W / 2 - 0.6) + 1.05, 29, D / 2],
            [X + s * (W / 2 - 0.6) - 1.05, 29, D / 2],
            repeter(0.3, 0.4),
        );
    }
    // souche carrée puis glacis vers l'octogone
    tourelle(ardoise, X, 0, (Math.SQRT2 * W) / 2 + 0.4, 31, 3.6, 4, Math.PI / 4, 8.0, repeter(2.4, 0.8));
    const r = 7.1,
        fw = 2 * r * Math.sin(Math.PI / 8),
        clocher = peindre(fw, 17.5, 38, (g, w, h) => {
            maconner(g, w, h, 0.42);
            for (const x of [w * 0.27, w * 0.73]) baie(g, x, 0.7, 1.5, 2.9, { aveugle: true, cadre: 0.16 });
            corniche(g, w, 4.3, 0.38);
            baiesJumelees(g, w / 2, 5.2, 3.5, 4.9);
            corniche(g, w, 11, 0.38);
            baiesJumelees(g, w / 2, 11.8, 3.3, 4.3);
            arcatures(g, w, 17, 8);
            corniche(g, w, 17, 0.5);
            for (const x of [0, w - 0.42]) {
                g.fillStyle = teinter(BORDURE, 0.98);
                g.fillRect(x, 0, 0.42, h);
                g.fillStyle = 'rgba(80,60,34,.35)';
                g.fillRect(x ? x - 0.1 : 0.42, 0, 0.1, h);
            }
        });
    tourelle(clocher, X, 0, r, 32.4, 17.5, 8, Math.PI / 8);
    tourelle(bordure, X, 0, r + 0.45, 49.9, 0.7, 8, Math.PI / 8);
    tourelle(ardoise, X, 0, r + 0.6, 50.5, 12.6, 8, Math.PI / 8, 0.12, repeter(1, 2.1));
    tourelle(bordure, X, 0, 0.14, 62.9, 2.6, 6, 0, 0.05);
    /* --- chapelle basse et croisillon, à droite --- */
    const chapelle = peindre(20, 17, 20, (g, w, h) => {
        maconner(g, w, h);
        for (const x of [3.4, 10, 16.6]) {
            baie(g, x, 5, 2.1, 7.4, { cadre: 0.4 });
            allumer(g, x, 5.2, 1.5, 5.6, 1);
        }
        corniche(g, w, 3.6, 0.35);
        arcatures(g, w, 16.3, 18);
        corniche(g, w, 16.3, 0.6);
    });
    boite(chapelle, mur, 17.5, 0, -1, 20, 17, 12, repeter(1, 1.4));
    toit(tuile, 17.5, 17, -1, 21, 5.5, 13.4, 0);
    quadrilatere(mur, [27.5, 17, 5], [27.5, 17, -7], [27.5, 22, -1], [27.5, 22, -1], repeter(1, 0.4));
    /* --- tour de l'Horloge --- */
    const H = 31.5,
        horloge = peindre(8, 34, 30, (g, w, h) => {
            maconner(g, w, h);
            baie(g, w / 2, 2, 2, 4.4, { cadre: 0.35 });
            baie(g, w / 2, 10, 1.2, 3, { cadre: 0.25 });
            corniche(g, w, 16, 0.35);
            for (const x of [2.5, 5.5]) baie(g, x, 27.2, 1.45, 3.9, { cadre: 0.22, abatSons: true });
            corniche(g, w, 26, 0.35);
            arcatures(g, w, 33.2, 8);
            corniche(g, w, 33.3, 0.7);
            g.fillStyle = teinter(BORDURE, 1.03);
            g.beginPath();
            g.arc(w / 2, 21.2, 2.1, 0, 7);
            g.fill();
            g.fillStyle = '#f7f3e6';
            g.beginPath();
            g.arc(w / 2, 21.2, 1.7, 0, 7);
            g.fill();
            g.strokeStyle = '#2c2a2a';
            g.lineWidth = 0.13;
            g.stroke();
            for (let i = 0; i < 12; i++) {
                const a = (i / 12) * Math.PI * 2;
                g.beginPath();
                g.moveTo(w / 2 + Math.sin(a) * 1.25, 21.2 + Math.cos(a) * 1.25);
                g.lineTo(w / 2 + Math.sin(a) * 1.52, 21.2 + Math.cos(a) * 1.52);
                g.stroke();
            }
            g.lineWidth = 0.2;
            g.beginPath();
            g.moveTo(w / 2 - 0.62, 21.75);
            g.lineTo(w / 2, 21.2);
            g.lineTo(w / 2 + 0.55, 22.3);
            g.stroke();
            allumer(g, w / 2, 19.6, 2.6, 3.2, 1);
        });
    boite(horloge, mur, H, 0, 1, 8, 34, 8, repeter(0.67, 2.8));
    tourelle(bordure, H, 1, Math.SQRT2 * 4 + 0.5, 34, 0.6, 4, Math.PI / 4);
    tourelle(ardoise, H, 1, Math.SQRT2 * 4 + 0.7, 34.6, 9.6, 4, Math.PI / 4, 0.15, repeter(1.4, 1.8));
    /* --- grand bâtiment du XVIIIe siècle, côté jardins --- */
    const L = 92,
        cx = -55,
        zc = 4,
        facade = peindre(L, 15.5, petitEcran() ? 20 : 21, (g, w, h) => {
            maconner(g, w, h, 0.6, [232, 217, 186]);
            const n = 23,
                l = w / n;
            const win = (x, y, ww, hh, ar) => {
                g.fillStyle = teinter(BORDURE, 1.02);
                ar ? arcade(g, x, y - 0.2, ww + 0.7, hh + 0.55) : (g.beginPath(), g.rect(x - ww / 2 - 0.33, y - 0.3, ww + 0.66, hh + 0.66));
                g.fill();
                g.strokeStyle = 'rgba(96,76,48,.4)';
                g.lineWidth = 0.06;
                g.stroke();
                g.fillStyle = '#5d6b78';
                ar ? arcade(g, x, y, ww, hh) : (g.beginPath(), g.rect(x - ww / 2, y, ww, hh));
                g.fill();
                g.fillStyle = 'rgba(214,230,242,.30)';
                g.fillRect(x - ww / 2, y + hh * 0.45, ww * 0.5, hh * 0.3);
                g.strokeStyle = '#f3efe4';
                g.lineWidth = 0.11;
                g.beginPath();
                g.moveTo(x, y);
                g.lineTo(x, y + hh);
                for (let q = 1; q < 4; q++) {
                    g.moveTo(x - ww / 2, y + (hh * q) / 4);
                    g.lineTo(x + ww / 2, y + (hh * q) / 4);
                }
                g.stroke();
                allumer(g, x, y, ww, hh, 0.45);
            };
            for (let i = 0; i < n; i++) {
                const x = (i + 0.5) * l;
                win(x, 1, 1.75, 4.3, true);
                win(x, 7.2, 1.55, 3.3);
                win(x, 12, 1.35, 1.6);
            }
            corniche(g, w, 6.2, 0.4);
            corniche(g, w, 14.8, 0.7);
            for (const i of [0, 3, 10, 13, 20, 23]) {
                const x = borner(i * l, 0.5, w - 0.5);
                for (let y = 0; y < 14.8; y += 0.62) {
                    g.fillStyle = teinter(BORDURE, 0.96 + hasard() * 0.08);
                    g.fillRect(x - 0.45, y + 0.03, 0.9, 0.55);
                }
            }
        });
    boite(facade, mur, cx, 0, zc, L, 15.5, 14, repeter(1.2, 1.3));
    toit(ardoise, cx, 15.5, zc, L + 1.4, 6.6, 15.4, 6);
    // fronton central
    const fronton = peindre(12, 4, 24, (g, w, h) => {
        maconner(g, w, h, 0.5, [232, 217, 186]);
        g.strokeStyle = teinter(BORDURE, 1.04);
        g.lineWidth = 0.6;
        g.beginPath();
        g.moveTo(0, 0.2);
        g.lineTo(w, 0.2);
        g.moveTo(-0.2, 0);
        g.lineTo(w / 2, h - 0.2);
        g.lineTo(w + 0.2, 0);
        g.stroke();
        g.fillStyle = '#6d5b40';
        g.beginPath();
        g.arc(w / 2, 1.5, 0.72, 0, 7);
        g.fill();
        g.fillStyle = '#5d6b78';
        g.beginPath();
        g.arc(w / 2, 1.5, 0.55, 0, 7);
        g.fill();
    });
    quadrilatere(
        fronton,
        [cx - 6, 15.5, zc + 7.5],
        [cx + 6, 15.5, zc + 7.5],
        [cx, 19.5, zc + 7.5],
        [cx, 19.5, zc + 7.5],
        [
            [0, 0],
            [1, 0],
            [0.5, 1],
            [0.5, 1],
        ],
    );
    quadrilatere(ardoise, [cx + 6.3, 15.4, zc + 7.7], [cx + 6.3, 15.4, zc + 2], [cx, 19.7, zc + 2], [cx, 19.7, zc + 7.7], repeter(1, 1.2));
    quadrilatere(ardoise, [cx - 6.3, 15.4, zc + 2], [cx - 6.3, 15.4, zc + 7.7], [cx, 19.7, zc + 7.7], [cx, 19.7, zc + 2], repeter(1, 1.2));
    for (let i = 0; i < 9; i++) {
        const x = cx - 40 + i * 10;
        if (i !== 4) {
            quadrilatere(mur, [x - 0.9, 16.2, zc + 7], [x + 0.9, 16.2, zc + 7], [x + 0.9, 18.6, zc + 7], [x - 0.9, 18.6, zc + 7], repeter(0.15, 0.2), 1.05);
            quadrilatere(ardoise, [x - 1.1, 18.6, zc + 7.1], [x + 1.1, 18.6, zc + 7.1], [x, 19.8, zc + 6.4], [x, 19.8, zc + 6.4], repeter(0.4, 0.3));
            quadrilatere(petiteFenetre(), [x - 0.5, 16.4, zc + 7.05], [x + 0.5, 16.4, zc + 7.05], [x + 0.5, 18.2, zc + 7.05], [x - 0.5, 18.2, zc + 7.05], UNE_FOIS);
        }
        if (i % 2) {
            boite(mur, mur, x + 5, 19.6, zc - 0.5, 1.8, 4.4, 1.2, repeter(0.1, 0.3));
        }
    }
    // mur de clôture à droite et maisons du bourg
    boite(mur, mur, 68, 0, 8, 64, 4.2, 1, repeter(0.1, 0.35));
    for (const [x, w, h, c] of [
        [44, 12, 9, 1],
        [57, 11, 8, 0.96],
        [71, 14, 10, 1.03],
        [88, 13, 8.5, 0.98],
        [-112, 13, 9, 1],
        [-127, 14, 8, 0.97],
    ]) {
        quadrilatere(mur, [x - w / 2, 0, -14], [x + w / 2, 0, -14], [x + w / 2, h, -14], [x - w / 2, h, -14], repeter(w / 12, h / 12), c);
        toit(tuile, x, h, -18, w + 1, 4.6, 9, 0);
        for (let i = 0; i < 3; i++)
            quadrilatere(
                petiteFenetre(),
                [x - w / 2 + (w * (i + 0.7)) / 3.6 - 0.5, h * 0.55, -13.95],
                [x - w / 2 + (w * (i + 0.7)) / 3.6 + 0.5, h * 0.55, -13.95],
                [x - w / 2 + (w * (i + 0.7)) / 3.6 + 0.5, h * 0.55 + 1.7, -13.95],
                [x - w / 2 + (w * (i + 0.7)) / 3.6 - 0.5, h * 0.55 + 1.7, -13.95],
                UNE_FOIS,
            );
    }
    const abbaye = new THREE.Group();
    for (const [image, pan] of murs) {
        const geometrie = new THREE.BufferGeometry();
        geometrie.setAttribute('position', new THREE.Float32BufferAttribute(pan.p, 3));
        geometrie.setAttribute('uv', new THREE.Float32BufferAttribute(pan.u, 2));
        geometrie.setAttribute('color', new THREE.Float32BufferAttribute(pan.c, 3));
        const matiere = new THREE.MeshBasicMaterial({ map: image, vertexColors: true, side: THREE.DoubleSide });
        brancherLaNuit(matiere);
        abbaye.add(new THREE.Mesh(geometrie, matiere));
    }
    murs.clear();

    return abbaye;
}

let fenetre = null;

/** Une petite fenêtre, peinte une seule fois. */
function petiteFenetre() {
    fenetre ??= peindre(1, 1.8, 40, (g, w, h) => {
        g.fillStyle = teinter(BORDURE, 1);
        g.fillRect(0, 0, w, h);
        g.fillStyle = '#56636f';
        g.fillRect(0.1, 0.1, 0.8, 1.6);
        g.strokeStyle = '#efe9dc';
        g.lineWidth = 0.06;
        g.beginPath();
        g.moveTo(0.5, 0.1);
        g.lineTo(0.5, 1.7);
        g.moveTo(0.1, 0.9);
        g.lineTo(0.9, 0.9);
        g.stroke();
        allumer(g, 0.5, 0.1, 0.8, 1.6, 1);
    });

    return fenetre;
}
