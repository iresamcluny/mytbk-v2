/*
 * Le bas de la biaude portée : un petit tissu simulé (33 × 18 points) qui suit
 * le vent, la rotation et les jambes du mannequin. Que des nombres ici : la
 * carte graphique applique ensuite l'écart à toutes les pièces (mannequin.js).
 *
 * Repère du modèle, en mètres : y vers le haut, z vers l'avant, sol à y = 0.
 */
const TOUR = Math.PI * 2;

/** Le tissu est libre sous cette hauteur, d'un bord avant (`angle`) à l'autre ; `x` et `z` : demi-largeur et demi-profondeur. */
export const LIBRE = { haut: 1.28, angle: 2.96, x: 0.246, z: 0.143 };

const COLONNES = 33;
const RANGS = 18;
const POINTS = COLONNES * RANGS;

/** La grille envoyée à la carte graphique : deux fois plus fine, pour un tombé lisse. */
export const GRILLE = { largeur: (COLONNES - 1) * 2 + 1, hauteur: (RANGS - 1) * 2 + 1 };

/** Un pas : [où l'on en est dans le pas, inclinaison du pied] ; pointe en l'air : positif. */
const PIED = [[0, 0.1], [1.1, 0.26], [1.57, 0.24], [2.15, 0], [3.3, 0], [4.1, -0.3], [4.75, -0.72], [5.3, -0.55], [TOUR, 0.1]];

export const borner = (v, mini, maxi) => Math.min(maxi, Math.max(mini, v));
export const melanger = (a, b, part) => a + (b - a) * part;

/** De 0 à 1 entre `a` et `b`, sans à-coup. */
export function adoucir(a, b, v) {
    const part = borner((v - a) / (b - a), 0, 1);
    return part * part * (3 - 2 * part);
}

function inclinaisonDuPied(phase) {
    const ici = ((phase % TOUR) + TOUR) % TOUR;
    const i = PIED.findIndex((_, k) => k === PIED.length - 2 || ici <= PIED[k + 1][0]);
    return melanger(PIED[i][1], PIED[i + 1][1], adoucir(PIED[i][0], PIED[i + 1][0], ici));
}

/**
 * Les deux jambes à ce moment du pas (`marche` : de 0, à l'arrêt, à 1). Le plus
 * bas des talons et des pointes touche le sol : `elan` est la montée du corps.
 */
export function placerLesJambes(phase, marche) {
    let plusBas = 9;
    const jambes = [0, 1].map((cote) => {
        const f = phase + (cote ? Math.PI : 0);
        const cuisse = (Math.sin(f) * 0.36 + 0.03) * marche;
        const genou = (Math.max(0, Math.sin(f + 2)) ** 1.4 * 0.8 + 0.07) * marche;
        const pied = inclinaisonDuPied(f) * marche;
        const jambe = {
            cuisse,
            genou,
            pied,
            cheville: pied - (cuisse - genou),
            x: cote ? 0.094 : -0.094,
            genouY: 0.93 - 0.43 * Math.cos(cuisse),
            genouZ: 0.43 * Math.sin(cuisse),
        };
        jambe.chevilleY = jambe.genouY - 0.415 * Math.cos(cuisse - genou);
        jambe.chevilleZ = jambe.genouZ + 0.415 * Math.sin(cuisse - genou);
        const [c, s] = [Math.cos(pied), Math.sin(pied)];
        plusBas = Math.min(plusBas, jambe.chevilleY - 0.085 * c - 0.055 * s, jambe.chevilleY - 0.085 * c + 0.17 * s);

        return jambe;
    });

    return { jambes, elan: marche > 0 ? -plusBas : 0 };
}

/** Un nombre en demi-flottant (16 bits), le format de l'image lue par la carte graphique. */
const enFlottant = new Float32Array(1);
const enEntier = new Int32Array(enFlottant.buffer);

function demiFlottant(valeur) {
    enFlottant[0] = valeur;
    const bits = enEntier[0];
    const signe = (bits >> 16) & 0x8000;
    const exposant = ((bits >> 23) & 255) - 112;
    if (exposant <= 0) return signe;
    if (exposant >= 31) return signe | 0x7bff;
    return signe | (exposant << 10) | ((bits >> 13) & 1023);
}

/** Entre deux points d'une courbe lisse (Catmull-Rom), au milieu. */
const auMilieu = (a, b, c, d) => (-a + 9 * b + 9 * c - d) / 16;

/** @param {Uint16Array} image l'image à remplir, GRILLE.largeur × GRILLE.hauteur × 4 */
export function creerTissuPorte(image) {
    const places = new Float32Array(POINTS * 3);
    const avant = new Float32Array(POINTS * 3);
    const cousu = new Float32Array(POINTS * 3); // la forme cousue
    const repos = new Float32Array(POINTS * 3); // la même, une fois tombée
    const plis = new Float32Array(POINTS * 3);
    const lignes = new Float32Array(GRILLE.largeur * RANGS * 3);
    let fils = []; // [point, point, longueur, raideur quand on tire, quand on pousse]
    let bas = null;
    let temps = 0;

    /** Un point du contour de la biaude (un ovale un peu carré). */
    function surLeContour(angle, y, i) {
        const [s, c] = [Math.sin(angle), Math.cos(angle)];
        const e = c > 0 ? 2.75 : 2.35;
        const r = 1 / (Math.abs(s) ** e + Math.abs(c) ** e) ** (1 / e);
        cousu[i] = LIBRE.x * r * s;
        cousu[i + 1] = y;
        cousu[i + 2] = -LIBRE.z * r * c;
    }

    /** Vers le dehors du contour, à ce point : [x, z]. */
    function versLeDehors(a) {
        const x = cousu[a] / LIBRE.x ** 2;
        const z = cousu[a + 2] / LIBRE.z ** 2;
        const longueur = Math.hypot(x, z) || 1;
        return [x / longueur, z / longueur];
    }

    function nouer(a, b, tire, pousse) {
        const [i, j] = [a * 3, b * 3];
        fils.push([i, j, Math.hypot(cousu[i] - cousu[j], cousu[i + 1] - cousu[j + 1], cousu[i + 2] - cousu[j + 2]), tire, pousse]);
    }

    /** Les plis du tombé : rien en haut, de plus en plus marqués vers le bas, toujours vers le dehors. */
    function plisser() {
        const longueur = adoucir(0.05, 1.1, LIBRE.haut - bas);
        for (let r = 0; r < RANGS; r++) {
            for (let c = 0; c < COLONNES; c++) {
                const descente = r / (RANGS - 1);
                const u = (c / (COLONNES - 1)) * 2 - 1;
                const a = (r * COLONNES + c) * 3;
                const vague = Math.sin(u * 21 + 0.8 * descente + 1.1) * 0.62 + Math.sin(u * 12.3 - 1.4 * descente + 2.6) * 0.55 + Math.sin(u * 33 + 0.5) * 0.22;
                const force = (0.013 + vague * 0.021) * descente ** 1.1 * (1 - Math.abs(u) ** 14 * 0.7) * longueur;
                const [x, z] = versLeDehors(a);
                plis[a] = x * force;
                plis[a + 2] = z * force;
            }
        }
    }

    /** (Re)coud le tissu, dont le bas est à cette hauteur : au sol avec la rallonge, aux genoux sans. */
    function coudre(hauteurDuBas) {
        if (hauteurDuBas === bas) return;
        bas = hauteurDuBas;
        fils = [];
        for (let r = 0; r < RANGS; r++) {
            for (let c = 0; c < COLONNES; c++) {
                surLeContour(((c / (COLONNES - 1)) * 2 - 1) * LIBRE.angle, melanger(LIBRE.haut, bas, r / (RANGS - 1)), (r * COLONNES + c) * 3);
            }
        }
        for (let r = 1; r < RANGS; r++) {
            for (let c = 0; c < COLONNES; c++) {
                const a = r * COLONNES + c;
                nouer(a - COLONNES, a, 0.5, 0.5);
                if (c) {
                    nouer(a - 1, a, 0.22, 0.1);
                    nouer(a - COLONNES - 1, a, 0.06, 0.03);
                    nouer(a - COLONNES, a - 1, 0.06, 0.03);
                }
                if (r > 1) nouer(a - 2 * COLONNES, a, 0.05, 0.05);
                if (c > 1) nouer(a - 2, a, 0.05, 0.05);
            }
        }
        plisser();

        // On le laisse tomber sans vent : ensuite, seul compte l'écart avec cette forme.
        places.set(cousu);
        avant.set(cousu);
        repos.set(cousu);
        const { jambes } = placerLesJambes(0, 0);
        for (let k = 0; k < 150; k++) avancer(1 / 60, { jambes, tombe: true });
        repos.set(places);
        calmer();
    }

    /** Un soixantième de seconde. `rotation` et `acceleration` : de la biaude ; `vent` : de 0 à 1,5. */
    function avancer(dt, { rotation = 0, acceleration = 0, vent = 0, jambes, tombe = false }) {
        temps += dt;
        const poids = -9.8 * dt * dt;
        const frein = tombe ? 0.9 : 0.982;
        const [ventX, ventZ] = [Math.sin(temps * 0.23) * 0.5 + 0.25, -0.55 + 0.35 * Math.sin(temps * 0.31 + 1)];
        const rafale = vent * (0.55 + 0.45 * Math.sin(temps * 0.9) * Math.sin(temps * 0.37 + 2) + 0.25 * Math.sin(temps * 2.3));

        for (let r = 1; r < RANGS; r++) {
            const descente = r / (RANGS - 1);
            for (let c = 0; c < COLONNES; c++) {
                const a = (r * COLONNES + c) * 3;
                const [x, y, z] = [places[a], places[a + 1], places[a + 2]];
                let vx = (x - avant[a]) * frein;
                let vy = (y - avant[a + 1]) * frein;
                let vz = (z - avant[a + 2]) * frein;
                const vitesse = Math.hypot(vx, vy, vz);
                if (vitesse > 0.04) {
                    vx *= 0.04 / vitesse;
                    vy *= 0.04 / vitesse;
                    vz *= 0.04 / vitesse;
                }
                // Quand la biaude tourne, le tissu traîne et s'évase.
                let ax = -acceleration * z + rotation * rotation * x - (2 * rotation * vz) / dt;
                let az = acceleration * x + rotation * rotation * z + (2 * rotation * vx) / dt;
                const rayon = Math.hypot(x, z) || 1;
                const [dehorsX, dehorsZ] = [x / rayon, z / rayon];
                const frisson = Math.sin(x * 9 + temps * 2.1 + y * 5) * 0.6 + Math.sin(z * 11 - temps * 1.7 + y * 8) * 0.5;
                const poussee = (ventX * dehorsX + ventZ * dehorsZ) * 1.6 + frisson;
                ax += rafale * (poussee * dehorsX + ventX * 0.5) * (0.3 + descente);
                az += rafale * (poussee * dehorsZ + ventZ * 0.5) * (0.3 + descente);
                // Rappel doux vers la forme cousue, plus fort en haut.
                const rappel = 0.05 * (1 - descente) ** 2 + 0.0035;
                avant[a] = x;
                avant[a + 1] = y;
                avant[a + 2] = z;
                places[a] = x + vx + ax * dt * dt + (repos[a] - x) * rappel;
                places[a + 1] = y + vy + poids;
                places[a + 2] = z + vz + az * dt * dt + (repos[a + 2] - z) * rappel;
            }
        }

        const cousues = COLONNES * 3; // le premier rang ne bouge pas
        for (let tour = 0; tour < 7; tour++) {
            for (const fil of fils) tendre(fil, cousues);
            if (tour % 2 === 0) for (let a = cousues; a < POINTS * 3; a += 3) resterDehors(a, jambes);
        }
    }

    function tendre([a, b, longueur, tire, pousse], cousues) {
        const [dx, dy, dz] = [places[b] - places[a], places[b + 1] - places[a + 1], places[b + 2] - places[a + 2]];
        const ici = Math.sqrt(dx * dx + dy * dy + dz * dz) || 1e-6;
        const force = ((ici - longueur) / ici) * (ici > longueur ? tire : pousse);
        const partA = a < cousues ? 0 : force;
        const partB = a < cousues ? 2 * force : force;
        places[a] += dx * partA;
        places[a + 1] += dy * partA;
        places[a + 2] += dz * partA;
        places[b] -= dx * partB;
        places[b + 1] -= dy * partB;
        places[b + 2] -= dz * partB;
    }

    /** Le tissu ne traverse ni le bassin, ni les jambes, ni le sol. */
    function resterDehors(a, jambes) {
        let [x, y, z] = [places[a], places[a + 1], places[a + 2]];
        const [dehorsX, dehorsZ] = versLeDehors(a);

        if (y > 0.8) {
            const d = Math.hypot(x / 0.186, z / 0.128);
            if (d < 1 && d > 1e-4) {
                x /= d;
                z /= d;
            }
        }

        /** Un os : il pousse le tissu, toujours du même côté même s'il va très vite. */
        function repousser(x0, y0, z0, x1, y1, z1, r0, r1) {
            const [ux, uy, uz] = [x1 - x0, y1 - y0, z1 - z0];
            const part = borner(((x - x0) * ux + (y - y0) * uy + (z - z0) * uz) / (ux * ux + uy * uy + uz * uz), 0, 1);
            const [dx, dy, dz] = [x - x0 - ux * part, y - y0 - uy * part, z - z0 - uz * part];
            const dehors = dx * dehorsX + dz * dehorsZ;
            const travers = dx * dehorsZ - dz * dehorsX;
            const reste = melanger(r0, r1, part) ** 2 - travers * travers - dy * dy;
            const manque = reste > 0 ? Math.min(Math.sqrt(reste) - dehors, 0.06) : 0;
            if (manque <= 0) return;
            x += dehorsX * manque;
            z += dehorsZ * manque;
        }

        if (y < 1.05) {
            for (const j of jambes) {
                repousser(j.x, 0.93, 0, j.x, j.genouY, j.genouZ, 0.12, 0.116);
                repousser(j.x, j.genouY, j.genouZ, j.x * 1.1, j.chevilleY, j.chevilleZ, 0.116, 0.11);
                const [c, s] = [Math.cos(j.pied), Math.sin(j.pied)];
                const [y0, z0] = [j.chevilleY - 0.045 * c, j.chevilleZ + 0.045 * s];
                repousser(j.x * 1.1, y0 - 0.05 * s, z0 - 0.05 * c, j.x * 1.25, y0 + 0.15 * s, z0 + 0.15 * c, 0.075, 0.06);
            }
        }
        places[a] = x;
        places[a + 1] = Math.max(0.02, y);
        places[a + 2] = z;
    }

    /** Écrit l'écart de chaque point dans l'image lue par la carte graphique, deux fois plus fine. */
    function envoyer() {
        const { largeur, hauteur } = GRILLE;
        for (let r = 0; r < RANGS; r++) {
            for (let c = 0; c < largeur; c++) {
                for (let axe = 0; axe < 3; axe++) {
                    const ecart = (n) => {
                        const a = (r * COLONNES + borner(n, 0, COLONNES - 1)) * 3 + axe;
                        return places[a] - repos[a] + plis[a];
                    };
                    const n = c >> 1;
                    lignes[(r * largeur + c) * 3 + axe] = c % 2 ? auMilieu(ecart(n - 1), ecart(n), ecart(n + 1), ecart(n + 2)) : ecart(n);
                }
            }
        }
        for (let l = 0; l < hauteur; l++) {
            for (let c = 0; c < largeur; c++) {
                for (let axe = 0; axe < 3; axe++) {
                    const ecart = (n) => lignes[(borner(n, 0, RANGS - 1) * largeur + c) * 3 + axe];
                    const n = l >> 1;
                    image[(l * largeur + c) * 4 + axe] = demiFlottant(l % 2 ? auMilieu(ecart(n - 1), ecart(n), ecart(n + 1), ecart(n + 2)) : ecart(n));
                }
            }
        }
    }

    /** Remet le tissu dans sa forme de repos, sans mouvement. */
    function calmer() {
        places.set(repos);
        avant.set(repos);
        envoyer();
    }

    return { coudre, avancer, envoyer, calmer, bas: () => bas };
}
