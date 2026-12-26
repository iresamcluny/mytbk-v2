/*
 * Les jardins du décor « Abbaye de Cluny » : pelouse, allée, dallage sous les
 * pieds du mannequin, tilleuls, haies, massifs et collines. Ici, l'unité est
 * celle de la scène (la biaude fait 1,85) ; l'abbaye est vers z négatif.
 */
import * as THREE from 'three';
import { hasard, peindre, teinter } from './abbaye-pinceaux';
import { petitEcran } from './matieres';
import { adoucir, borner } from './tissu-porte';

/** De combien le terrain monte jusqu'à l'abbaye. */
export const MONTEE = 1.15;

// découpe nette et toujours opaque (sinon le fond de la page transparaît sur les bords des feuilles)
const decouper = (m) => {
    m.onBeforeCompile = (nuanceur) => {
        nuanceur.fragmentShader = nuanceur.fragmentShader.replace('#include <alphatest_fragment>', '#include <alphatest_fragment>\ndiffuseColor.a=1.;');
    };
    return m;
};
export function planterLeJardin(groupe, sol) {
    /** Le terrain monte doucement de l'allée vers l'abbaye. */
    const altitude = (z) => sol + MONTEE * adoucir(-7, -29, z);

    const semer = (w, h, base, n, a) =>
        peindre(
            w,
            h,
            128,
            (g) => {
                g.fillStyle = teinter(base, 1);
                g.fillRect(0, 0, w, h);
                for (let i = 0; i < n; i++) a(g, hasard() * w, hasard() * h);
            },
            true,
        );
    const herbe = semer(4, 4, [128, 150, 88], 26000, (g, x, y) => {
        g.strokeStyle = 'rgba(' + (hasard() < 0.5 ? '176,196,116,' : '70,104,48,') + (0.16 + hasard() * 0.24) + ')';
        g.lineWidth = 0.012;
        g.beginPath();
        g.moveTo(x, y);
        g.lineTo(x + (hasard() - 0.5) * 0.05, y + 0.05 + hasard() * 0.05);
        g.stroke();
    });
    const gravier = semer(2, 2, [218, 204, 176], 15000, (g, x, y) => {
        g.fillStyle = teinter([214, 199, 170], 0.78 + hasard() * 0.42);
        g.fillRect(x, y, 0.014 + hasard() * 0.016, 0.012 + hasard() * 0.012);
    });
    const bandeDeSol = (map, xf, z0, z1, nz, nx, s, dy, tint) => {
        const p = [],
            u = [],
            c = [],
            ix = [];
        for (let j = 0; j <= nz; j++) {
            const t = j / nz,
                z = z0 + (z1 - z0) * t;
            for (let i = 0; i <= nx; i++) {
                const x = xf(z)[0] + ((xf(z)[1] - xf(z)[0]) * i) / nx;
                p.push(x, altitude(z) + dy, z);
                u.push(x / s, -z / s);
                const l = tint(x, z);
                c.push(l[0], l[1], l[2]);
                if (i < nx && j < nz) {
                    const a = j * (nx + 1) + i;
                    ix.push(a, a + 1, a + nx + 2, a, a + nx + 2, a + nx + 1);
                }
            }
        }
        const g = new THREE.BufferGeometry();
        g.setAttribute('position', new THREE.Float32BufferAttribute(p, 3));
        g.setAttribute('uv', new THREE.Float32BufferAttribute(u, 2));
        g.setAttribute('color', new THREE.Float32BufferAttribute(c, 3));
        g.setIndex(ix);
        const m = new THREE.Mesh(g, new THREE.MeshBasicMaterial({ map, vertexColors: true }));
        groupe.add(m);
        return m;
    };
    // bandes de tonte et brume légère au loin
    const brume = (z) => adoucir(-8, -60, z),
        tonte = (x, z) => {
            const s = 0.95 + 0.05 * Math.sign(Math.sin(x * 1.05)) + 0.04 * Math.sin(x * 0.7 + z * 0.5),
                f = brume(z);
            return [s * (1 + 0.2 * f), s * (1 + 0.1 * f), s * (1 + 0.42 * f)];
        };
    bandeDeSol(herbe, () => [-60, 60], 12, -72, 60, 60, 2.6, 0, tonte);
    bandeDeSol(
        gravier,
        () => [-1.05, 1.05],
        -1.2,
        -29,
        30,
        2,
        1.6,
        0.003,
        (x, z) => [1 + 0.05 * brume(z), 1 + 0.05 * brume(z), 1 + 0.08 * brume(z)],
    );
    bandeDeSol(
        gravier,
        () => [-24, 24],
        -28,
        -31.6,
        6,
        2,
        1.6,
        0.01,
        () => [1.02, 1.02, 1.03],
    );
    // dallage rond sous les pieds
    const dalles = peindre(4, 4, petitEcran() ? 300 : 220, (g) => {
        g.translate(2, 2);
        g.fillStyle = '#a89a80';
        g.fillRect(-2, -2, 4, 4);
        let r0 = 0;
        for (const [r1, n] of [
            [0.34, 1],
            [0.72, 8],
            [1.1, 14],
            [1.5, 20],
            [1.97, 26],
        ]) {
            for (let i = 0; i < n; i++) {
                const a = ((i + ((r1 * 7) % 1)) / n) * Math.PI * 2,
                    b = a + (Math.PI * 2) / n,
                    e = 0.012;
                g.fillStyle = teinter([221, 207, 180], 0.9 + hasard() * 0.16);
                g.beginPath();
                if (n === 1) g.arc(0, 0, r1 - e, 0, 7);
                else {
                    g.arc(0, 0, r1 - e, a + e / r1, b - e / r1);
                    g.arc(0, 0, r0 + e, b - e / r0, a + e / r0, true);
                }
                g.fill();
            }
            r0 = r1;
        }
        for (let i = 0; i < 9000; i++) {
            g.fillStyle = hasard() < 0.5 ? 'rgba(120,100,70,.12)' : 'rgba(255,250,235,.14)';
            g.fillRect(hasard() * 4 - 2, hasard() * 4 - 2, 0.015, 0.012);
        }
    });
    const d = new THREE.Mesh(new THREE.CircleGeometry(1.95, 72), new THREE.MeshBasicMaterial({ map: dalles }));
    d.rotation.x = -Math.PI / 2;
    d.position.y = sol - 0.004 + 0.012;
    groupe.add(d);
    const ombre = new THREE.Mesh(new THREE.PlaneGeometry(9, 9), new THREE.ShadowMaterial({ opacity: 0.34, color: 0x1c2438 }));
    ombre.rotation.x = -Math.PI / 2;
    ombre.position.y = sol + 0.01;
    ombre.receiveShadow = true;
    groupe.add(ombre);
    // tilleuls : feuillage peint, toujours de face
    const tilleul = (k) =>
        peindre(8, 10, petitEcran() ? 56 : 44, (g) => {
            g.fillStyle = 'rgba(52,74,36,.10)';
            g.fillRect(0, 0, 8, 10);
            g.fillStyle = '#6b5a46';
            g.beginPath();
            g.moveTo(3.75, 0);
            g.lineTo(4.25, 0);
            g.lineTo(4.12, 4);
            g.lineTo(3.9, 4);
            g.fill();
            const P = [];
            for (let i = 0; i < 420; i++) {
                const a = hasard() * 6.283,
                    r = Math.sqrt(hasard()),
                    x = 4 + Math.cos(a) * r * 3.2 * (1 + 0.12 * Math.sin(a * 3 + k)),
                    y = 6.1 + Math.sin(a) * r * 3.5;
                P.push([x, y]);
            }
            g.fillStyle = 'rgb(58,80,38)';
            for (let i = 0; i < 26; i++) {
                const a = (i / 26) * 6.283,
                    q = i < 18 ? 2.35 : 1;
                g.beginPath();
                g.arc(4 + Math.cos(a) * q * 0.95 * (1 + 0.12 * Math.sin(a * 3 + k)), 6.1 + Math.sin(a) * q * 1.05, 1.05, 0, 7);
                g.fill();
            }
            P.sort((a, b) => a[1] - b[1]);
            for (const [x, y] of P) {
                const l = borner(0.62 + ((y - 2.6) / 7) * 0.42 - (x - 4) * 0.055, 0.5, 1.15);
                for (let j = 0; j < 7; j++) {
                    g.fillStyle = 'rgba(' + [104, 138, 66].map((v) => Math.round(v * l * (0.84 + hasard() * 0.34))).join() + ',.92)';
                    g.beginPath();
                    g.ellipse(x + (hasard() - 0.5) * 0.8, y + (hasard() - 0.5) * 0.8, 0.1 + hasard() * 0.13, 0.07 + hasard() * 0.08, hasard() * 3, 0, 7);
                    g.fill();
                }
            }
        });
    const feuillages = [tilleul(0), tilleul(2)].map((map) => {
            map.premultiplyAlpha = false;
            return decouper(new THREE.MeshBasicMaterial({ map, alphaTest: 0.45, side: THREE.DoubleSide }));
        }),
        pg = new THREE.PlaneGeometry(8, 10);
    pg.translate(0, 5, 0);
    const ombres = [];
    const planter = (x, z, s, i) => {
        ombres.push([x + s * 2.2, z - s * 2.4, s * 4.6, s * 3.4]);
        const m = new THREE.Mesh(pg, feuillages[i % 2]);
        m.position.set(x, altitude(z) - 0.03, z);
        m.scale.set((i % 3 ? 1 : -1) * s, s, s);
        groupe.add(m);
    };
    let n = 0;
    for (const s of [-1, 1]) for (const z of [-13, -17, -21, -25]) planter(s * (4.0 + (-13 - z) * 0.12) + (s > 0 ? 1.4 : 0), z, 0.235 + hasard() * 0.03, n++);
    for (const [x, z, s] of [
        [-20, -30, 0.34],
        [-24, -26, 0.3],
        [-15, -24, 0.24],
        [17, -30, 0.36],
        [21, -27, 0.34],
        [26, -31, 0.4],
        [14.5, -22, 0.25],
        [-29, -32, 0.42],
        [31, -34, 0.42],
    ])
        planter(x, z, s, n++);
    // ombres douces au pied des arbres et des haies, parterres fleuris devant les haies
    {
        const c = document.createElement('canvas');
        c.width = c.height = 64;
        const g = c.getContext('2d'),
            q = g.createRadialGradient(32, 32, 2, 32, 32, 32);
        q.addColorStop(0, 'rgba(22,32,20,.55)');
        q.addColorStop(0.55, 'rgba(22,32,20,.34)');
        q.addColorStop(1, 'rgba(22,32,20,0)');
        g.fillStyle = q;
        g.fillRect(0, 0, 64, 64);
        for (const s of [-1, 1]) for (const z of [-8, -14, -20]) ombres.push([s * 1.5 + 0.16, z, 0.5, 3.3]);
        const p = [],
            u = [],
            ix = [];
        ombres.forEach(([x, z, a, b], i) => {
            for (const [i1, j1] of [
                [-1, 1],
                [1, 1],
                [1, -1],
                [-1, -1],
            ]) {
                p.push(x + i1 * a, altitude(z + j1 * b) + 0.014, z + j1 * b);
                u.push((i1 + 1) / 2, (j1 + 1) / 2);
            }
            ix.push(i * 4, i * 4 + 1, i * 4 + 2, i * 4, i * 4 + 2, i * 4 + 3);
        });
        const G1 = new THREE.BufferGeometry();
        G1.setAttribute('position', new THREE.Float32BufferAttribute(p, 3));
        G1.setAttribute('uv', new THREE.Float32BufferAttribute(u, 2));
        G1.setIndex(ix);
        groupe.add(new THREE.Mesh(G1, new THREE.MeshBasicMaterial({ map: new THREE.CanvasTexture(c), transparent: true, depthWrite: false })));
    }
    {
        const fleurs = peindre(5, 0.5, petitEcran() ? 200 : 130, (g, w, h) => {
            g.fillStyle = 'rgba(60,84,40,.10)';
            g.fillRect(0, 0, w, h);
            for (let i = 0; i < 900; i++) {
                g.fillStyle = teinter([92, 124, 58], 0.55 + hasard() * 0.7);
                g.beginPath();
                g.ellipse(hasard() * w, hasard() * 0.2, 0.018, 0.034, hasard() * 3, 0, 7);
                g.fill();
            }
            const C = ['#c8452f', '#e8c23c', '#f3ede2', '#7c4fa8', '#d9789a'];
            for (let i = 0; i < 620; i++) {
                const x = hasard() * w,
                    y = 0.1 + hasard() * 0.25 * (0.7 + 0.3 * Math.sin(x * 9));
                g.fillStyle = C[(Math.floor(x / 0.5) + (hasard() < 0.2 ? 1 : 0)) % 5];
                for (let k = 0; k < 4; k++) {
                    g.beginPath();
                    g.arc(x + Math.cos(k * 1.57) * 0.011, y + Math.sin(k * 1.57) * 0.011, 0.011, 0, 7);
                    g.fill();
                }
                g.fillStyle = 'rgba(60,40,20,.5)';
                g.fillRect(x - 0.004, y - 0.004, 0.008, 0.008);
            }
        });
        const m = decouper(new THREE.MeshBasicMaterial({ map: fleurs, alphaTest: 0.5, side: THREE.DoubleSide }));
        // deux massifs ronds sur la pelouse, puis des fleurs le long des haies du fond
        const terre = new THREE.MeshBasicMaterial({ color: new THREE.Color(0.13, 0.085, 0.045) }),
            bordureDuMassif = new THREE.MeshBasicMaterial({ color: new THREE.Color(0.62, 0.55, 0.42) });
        for (const s of [-1, 1]) {
            const X = s * 3.55,
                Z = -6.6;
            for (const [r, mt, y] of [
                [0.98, bordureDuMassif, 0.008],
                [0.92, terre, 0.014],
            ]) {
                const d = new THREE.Mesh(new THREE.CircleGeometry(r, 40), mt);
                d.rotation.x = -Math.PI / 2;
                d.position.set(X, sol + y, Z);
                groupe.add(d);
            }
            for (let i = 0; i < 9; i++) {
                const dz = ((i / 8) * 2 - 1) * 0.8,
                    w = 2 * Math.sqrt(0.86 * 0.86 - dz * dz),
                    g = new THREE.PlaneGeometry(w, 0.3),
                    uv = g.attributes.uv,
                    o = hasard();
                for (let k = 0; k < 4; k++) uv.setX(k, Math.min(1, (uv.getX(k) * w) / 3.1 + o * 0.4));
                const f = new THREE.Mesh(g, m);
                f.position.set(X, sol + 0.15, Z + dz);
                f.rotation.x = -0.25;
                groupe.add(f);
            }
        }
        for (const s of [-1, 1])
            for (const z of [-14, -20])
                for (const d of [0, 0.1]) {
                    const f = new THREE.Mesh(new THREE.PlaneGeometry(5, 0.5 * 0.62), m);
                    f.rotation.y = (s * -Math.PI) / 2;
                    f.rotation.order = 'YXZ';
                    f.position.set(s * (1.24 - d * 0.6), (altitude(z - 2.5) + altitude(z + 2.5)) / 2 + 0.15 - d * 0.35, z + d);
                    f.rotation.z = s * Math.atan2(altitude(z - 2.5) - altitude(z + 2.5), 5);
                    groupe.add(f);
                }
    }
    // haies taillées le long de l'allée
    const haie = semer(2, 1, [92, 122, 62], 5200, (g, x, y) => {
        g.fillStyle = teinter([96, 128, 64], 0.62 + hasard() * 0.72);
        g.beginPath();
        g.arc(x, y, 0.014 + hasard() * 0.02, 0, 7);
        g.fill();
    });
    for (const s of [-1, 1])
        for (const [z0, z1] of [
            [-5.5, -10.5],
            [-11.5, -16.5],
            [-17.5, -22.5],
        ]) {
            const l = z0 - z1,
                m = new THREE.Mesh(
                    new THREE.BoxGeometry(0.42, 0.34, l, 1, 1, 1),
                    [0.66, 0.98, 1.12, 0.6, 0.92, 0.6].map((v) => new THREE.MeshBasicMaterial({ map: haie, color: new THREE.Color(v, v, v) })),
                );
            const uv = m.geometry.attributes.uv;
            const P = m.geometry.attributes.position,
                Nn = m.geometry.attributes.normal;
            for (let i = 0; i < uv.count; i++) {
                const nx = Math.abs(Nn.getX(i)),
                    ny = Math.abs(Nn.getY(i));
                uv.setXY(i, (nx > 0.5 || ny > 0.5 ? P.getZ(i) : P.getX(i)) / 1.1, (ny > 0.5 ? P.getX(i) : P.getY(i)) / 0.55);
            }
            m.position.set(s * 1.5, (altitude(z0) + altitude(z1)) / 2 + 0.15, (z0 + z1) / 2);
            m.rotation.x = Math.atan2(altitude(z1) - altitude(z0), l);
            groupe.add(m);
        }
    // collines du Clunisois
    for (const [z, h, c0, c1, f] of [
        [-66, 3.4, '#8fae88', '#a9c19a', 0.09],
        [-80, 5.6, '#a9c3bd', '#bcd0cd', 0.06],
    ]) {
        const p = [],
            c = [],
            ix = [],
            A = new THREE.Color(c0).convertSRGBToLinear(),
            D = new THREE.Color(c1).convertSRGBToLinear(),
            N = 90;
        for (let i = 0; i <= N; i++) {
            const x = -75 + (150 * i) / N,
                y = sol + MONTEE + h * (0.55 + 0.28 * Math.sin(x * f + z) + 0.17 * Math.sin(x * f * 2.3 + 1) + 0.03 * Math.sin(x * 1.9));
            p.push(x, sol - 1, z, x, y, z);
            c.push(D.r, D.g, D.b, A.r, A.g, A.b);
            if (i < N) {
                const a = i * 2;
                ix.push(a, a + 2, a + 3, a, a + 3, a + 1);
            }
        }
        const g = new THREE.BufferGeometry();
        g.setAttribute('position', new THREE.Float32BufferAttribute(p, 3));
        g.setAttribute('color', new THREE.Float32BufferAttribute(c, 3));
        g.setIndex(ix);
        groupe.add(new THREE.Mesh(g, new THREE.MeshBasicMaterial({ vertexColors: true })));
    }
}
