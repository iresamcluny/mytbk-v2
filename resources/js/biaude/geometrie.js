/*
 * Les pièces de tissu ajoutées au modèle 3D. Le modèle n'a que la blouse
 * grise : chaque pièce est une surface calculée pour épouser la forme de la
 * blouse. Les longueurs sont en mètres, y vers le haut, le dos vers z négatif.
 *
 * Toutes ces fonctions s'appellent quand la blouse n'est pas encore tournée.
 */
import * as THREE from 'three';
import { enToile } from './matieres';

const TOUR = Math.PI * 2;

/** La moutarde, au niveau des épaules, et le zados juste dessous. */
const MOUTARDE = { largeur: 0.35, bas: 1.469, haut: 1.531 };
const ZADOS = { largeur: 0.4, bas: 0.765, haut: 1.467 };

/** La rallonge : hauteur de tissu, recouvrement de l'ourlet, écart avec la blouse, nombre de secteurs du tour et de rangées. */
const RALLONGE = { hauteur: 0.6, recouvre: 0.025, ecart: 0.006, secteurs: 120, rangees: 16 };

/** Secteurs du tour du col, et épaisseur du tissu du col. */
const SECTEURS_DU_COL = 180;
const EPAISSEUR_DU_COL = 0.003;

/** L'objet est-il dans une partie du modèle dont le nom contient ce mot (« sleeve », « collar ») ? */
function faitPartieDe(objet, blouse, noms) {
    for (let o = objet; o && o !== blouse; o = o.parent) if (noms.test(o.name)) return true;
    return false;
}

/** Tous les sommets de la blouse sans ses manches ni son col, dans le repère de la blouse. */
function sommetsDuCorps(blouse) {
    const versBlouse = new THREE.Matrix4().copy(blouse.matrixWorld).invert();
    const matrice = new THREE.Matrix4();
    const sommets = [];
    blouse.traverse((objet) => {
        if (!objet.isMesh || faitPartieDe(objet, blouse, /sleeve|collar/)) return;
        matrice.multiplyMatrices(versBlouse, objet.matrixWorld);
        const positions = objet.geometry.attributes.position;
        for (let i = 0; i < positions.count; i++) {
            sommets.push(new THREE.Vector3().fromBufferAttribute(positions, i).applyMatrix4(matrice));
        }
    });

    return sommets;
}

export function creerGeometrie(positions, uv, triangles) {
    const geometrie = new THREE.BufferGeometry();
    geometrie.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3));
    geometrie.setAttribute('uv', new THREE.Float32BufferAttribute(uv, 2));
    geometrie.setIndex(triangles);
    geometrie.computeVertexNormals();

    return geometrie;
}

function creerTissu(texture, reglages) {
    return new THREE.MeshStandardMaterial({ map: texture, transparent: true, alphaTest: 0.02, ...reglages });
}

/* ------------------------------ Dos ------------------------------ */

/**
 * Plaque posée sur le dos. On relève la profondeur du dos sur une grille, on
 * en prend l'enveloppe extérieure (à 1,2 cm près) puis on lisse : aucun pli de
 * la blouse ne traverse le tissu.
 */
function plaqueDuDos(sommets, { largeur, bas, haut }, ecart, colonnes, lignes) {
    const rang = (i, j) => j * (colonnes + 1) + i;
    const cases = (colonnes + 1) * (lignes + 1);

    // Profondeur la plus en arrière dans chaque case.
    const releve = new Array(cases).fill(Infinity);
    for (const { x, y, z } of sommets) {
        if (z > -0.02) continue; // devant de la blouse
        const i = Math.round(((x + largeur / 2) / largeur) * colonnes);
        const j = Math.round(((y - bas) / (haut - bas)) * lignes);
        if (i < 0 || j < 0 || i > colonnes || j > lignes) continue;
        releve[rang(i, j)] = Math.min(releve[rang(i, j)], z);
    }

    // Enveloppe extérieure sur les cases voisines (celles du bord sont prolongées).
    const lire = (i, j) => releve[rang(Math.min(colonnes, Math.max(0, i)), Math.min(lignes, Math.max(0, j)))];
    const voisinsX = Math.ceil(0.012 / (largeur / colonnes));
    const voisinsY = Math.ceil(0.012 / ((haut - bas) / lignes));
    let profondeur = [];
    for (let j = 0; j <= lignes; j++) {
        for (let i = 0; i <= colonnes; i++) {
            let z = Infinity;
            for (let b = -voisinsY; b <= voisinsY; b++) {
                for (let a = -voisinsX; a <= voisinsX; a++) z = Math.min(z, lire(i + a, j + b));
            }
            profondeur.push(Number.isFinite(z) ? z : -0.15);
        }
    }

    // Trois lissages, sans jamais rentrer dans la blouse.
    for (let passe = 0; passe < 3; passe++) {
        const lisse = [];
        for (let j = 0; j <= lignes; j++) {
            for (let i = 0; i <= colonnes; i++) {
                let somme = 0;
                let nombre = 0;
                for (let b = Math.max(0, j - 1); b <= Math.min(lignes, j + 1); b++) {
                    for (let a = Math.max(0, i - 1); a <= Math.min(colonnes, i + 1); a++) {
                        somme += profondeur[rang(a, b)];
                        nombre++;
                    }
                }
                lisse.push(Math.min(somme / nombre, profondeur[rang(i, j)]));
            }
        }
        profondeur = lisse;
    }

    const positions = [];
    const uv = [];
    const triangles = [];
    for (let j = 0; j <= lignes; j++) {
        for (let i = 0; i <= colonnes; i++) {
            positions.push(-largeur / 2 + (largeur * i) / colonnes, bas + ((haut - bas) * j) / lignes, profondeur[rang(i, j)] - ecart);
            uv.push(1 - i / colonnes, j / lignes); // vu de dos, la gauche est à droite
            if (i < colonnes && j < lignes) {
                const [a, b, c, d] = [rang(i, j), rang(i + 1, j), rang(i, j + 1), rang(i + 1, j + 1)];
                triangles.push(a, d, b, a, c, d);
            }
        }
    }

    return creerGeometrie(positions, uv, triangles);
}

export function creerMoutarde(blouse, texture) {
    const piece = new THREE.Mesh(
        plaqueDuDos(sommetsDuCorps(blouse), MOUTARDE, 0.006, 70, 12),
        new THREE.MeshStandardMaterial({ map: texture, roughness: 0.9, side: THREE.DoubleSide, polygonOffset: true, polygonOffsetFactor: -3, ...enToile(0.64) }),
    );
    piece.castShadow = true;

    return piece;
}

export function creerZados(blouse, texture) {
    return new THREE.Mesh(
        plaqueDuDos(sommetsDuCorps(blouse), ZADOS, 0.005, 70, 140),
        creerTissu(texture, { roughness: 0.8, side: THREE.DoubleSide, polygonOffset: true, polygonOffsetFactor: -2, ...enToile(0.55) }),
    );
}

/* ---------------------------- Tour (ourlet, col) ---------------------------- */

/** Angle autour de l'axe vertical, de 0 (devant) à un tour complet. */
function angle(x, z) {
    const a = Math.atan2(x, z);
    return a < 0 ? a + TOUR : a;
}

/**
 * L'ouverture de la blouse, devant : la plus longue suite de secteurs vides.
 * Rend [début, fin[ ; la fin peut dépasser le nombre de secteurs (on tourne en rond).
 */
function ouverture(estVide, secteurs) {
    let trouvee = [0, 0];
    let debut = null;
    for (let i = 0; i < 2 * secteurs; i++) {
        const vide = estVide(i % secteurs);
        if (vide && debut === null) debut = i;
        if (!vide && debut !== null) {
            if (i - debut > trouvee[1] - trouvee[0]) trouvee = [debut, i];
            debut = null;
        }
    }

    return trouvee;
}

/** Moyenne d'une suite de valeurs autour d'un rang. */
function moyenneAutour(valeurs, rang, portee) {
    const autour = valeurs.slice(Math.max(0, rang - portee), rang + portee + 1);
    return autour.reduce((somme, v) => somme + v, 0) / autour.length;
}

/* ---------------------------- Rallonge ---------------------------- */

/** Bande qui suit l'ourlet d'un bord avant à l'autre, puis descend tout droit jusqu'aux pieds. */
export function creerRallonge(blouse, texture) {
    const { secteurs } = RALLONGE;
    const corps = sommetsDuCorps(blouse);
    const yMin = corps.reduce((min, { y }) => Math.min(min, y), Infinity);
    const ourlet = corps.filter(({ y }) => y < yMin + 0.12);
    const centreX = ourlet.reduce((somme, { x }) => somme + x, 0) / ourlet.length;
    const centreZ = ourlet.reduce((somme, { z }) => somme + z, 0) / ourlet.length;

    // Pour chaque secteur du tour : le rayon de l'ourlet et sa hauteur.
    const rayons = new Array(secteurs).fill(-1);
    const hauteurs = new Array(secteurs).fill(Infinity);
    for (const { x, y, z } of ourlet) {
        const s = Math.min(secteurs - 1, Math.floor((angle(x - centreX, z - centreZ) / TOUR) * secteurs));
        rayons[s] = Math.max(rayons[s], Math.hypot(x - centreX, z - centreZ));
        hauteurs[s] = Math.min(hauteurs[s], y);
    }

    const [debut, fin] = ouverture((s) => rayons[s] < 0, secteurs);
    const tour = [];
    for (let i = fin; i < debut + secteurs; i++) if (rayons[i % secteurs] >= 0) tour.push(i % secteurs);

    // Lissage : contour sans bosse, haut sans escalier. La fenêtre rétrécit aux
    // deux bouts pour que la bande ne rentre pas sous le devant.
    const rayonsDuTour = tour.map((s) => rayons[s]);
    const rayonsLisses = rayonsDuTour.map((_, k) => moyenneAutour(rayonsDuTour, k, Math.max(2, Math.min(5, k, tour.length - 1 - k))));
    const basDuTour = tour.map((_, k) => Math.min(...tour.slice(Math.max(0, k - 2), k + 3).map((s) => hauteurs[s])));
    const hautDeBande = basDuTour.map((y, k) => Math.max(yMin, y - 0.012, moyenneAutour(basDuTour, k, 9)) + RALLONGE.recouvre);

    // Plusieurs rangées de points, pour qu'elle ondule quand le mannequin la porte.
    const nombre = tour.length;
    const { rangees } = RALLONGE;
    const positions = [];
    const uv = [];
    const triangles = [];
    for (let r = 0; r <= rangees; r++) {
        const v = r / rangees;
        tour.forEach((secteur, k) => {
            const dansLeSecteur = k === 0 ? 0 : k === nombre - 1 ? 1 : 0.5;
            const a = ((secteur + dansLeSecteur) / secteurs) * TOUR;
            const rayon = rayonsLisses[k] + RALLONGE.ecart;
            const bas = yMin - RALLONGE.hauteur;
            positions.push(centreX + rayon * Math.sin(a), bas + (hautDeBande[k] - bas) * v, centreZ + rayon * Math.cos(a));
            uv.push(k / (nombre - 1), v);
            if (r === rangees || k === nombre - 1) return;
            const [ici, dessus] = [r * nombre + k, (r + 1) * nombre + k];
            triangles.push(ici, ici + 1, dessus + 1, ici, dessus + 1, dessus);
        });
    }

    const geometrie = creerGeometrie(positions, uv, triangles);
    const dehors = new THREE.Mesh(geometrie, creerTissu(texture, { roughness: 0.92, side: THREE.FrontSide, ...enToile() }));
    dehors.castShadow = true;
    // Le dedans est dans l'ombre : sombre et sans reflet, sinon il brille par l'ouverture.
    const dedans = new THREE.Mesh(geometrie, new THREE.MeshStandardMaterial({ color: 0x1c1f22, roughness: 1, side: THREE.BackSide }));
    dedans.receiveShadow = true;

    return new THREE.Group().add(dehors, dedans);
}

/* ---------------------------- Col de prom's ---------------------------- */

/** Bande posée sur les deux faces principales du col, d'une pointe à l'autre. */
export function creerCol(blouse, texture) {
    const faces = [];
    blouse.traverse((objet) => {
        if (objet.isMesh && faitPartieDe(objet, blouse, /collar/)) faces.push(objet);
    });
    faces.sort((a, b) => b.geometry.attributes.position.count - a.geometry.attributes.position.count);

    const col = new THREE.Group();
    for (const face of faces.slice(0, 2)) {
        const bande = new THREE.Mesh(
            geometrieDuCol(face.geometry),
            creerTissu(texture, { roughness: 0.92, side: THREE.FrontSide, polygonOffset: true, polygonOffsetFactor: -2, ...enToile(0.55) }),
        );
        bande.position.copy(face.position);
        bande.quaternion.copy(face.quaternion);
        bande.scale.copy(face.scale);
        col.add(bande);
    }
    faces[0]?.parent.add(col); // même repère que le col du modèle

    return col;
}

/** Copie d'une face du col, avec l'image enroulée autour du cou : u suit le tour, v la hauteur. */
function geometrieDuCol(origine) {
    const geometrie = origine.clone();
    const positions = geometrie.attributes.position;
    const normales = geometrie.attributes.normal;
    const nombre = positions.count;
    const secteur = (a) => Math.min(SECTEURS_DU_COL - 1, Math.floor((a / TOUR) * SECTEURS_DU_COL));

    let centreZ = 0;
    for (let i = 0; i < nombre; i++) centreZ += positions.getZ(i) / nombre;
    const angles = Array.from({ length: nombre }, (_, i) => angle(positions.getX(i), positions.getZ(i) - centreZ));

    const occupes = new Set(angles.map(secteur));
    const [debut, fin] = ouverture((s) => !occupes.has(s), SECTEURS_DU_COL);
    const depart = ((fin % SECTEURS_DU_COL) / SECTEURS_DU_COL) * TOUR;
    const etendue = TOUR - ((fin - debut) / SECTEURS_DU_COL) * TOUR;

    // Seulement les triangles tournés vers l'extérieur : à l'intérieur du col, l'image serait en miroir.
    const index = geometrie.index ? Array.from(geometrie.index.array) : Array.from({ length: nombre }, (_, i) => i);
    const gardes = [];
    for (let t = 0; t < index.length; t += 3) {
        const triangle = index.slice(t, t + 3);
        const normale = new THREE.Vector3();
        const centre = new THREE.Vector3();
        for (const i of triangle) {
            normale.add(new THREE.Vector3().fromBufferAttribute(normales, i));
            centre.add(new THREE.Vector3().fromBufferAttribute(positions, i));
        }
        normale.normalize();
        centre.divideScalar(3);
        const dz = centre.z - centreZ;
        const versDehors = (normale.x * centre.x + normale.z * dz) / (Math.hypot(centre.x, dz) || 1);
        if (versDehors + normale.y * 0.5 > 0.05) gardes.push(...triangle);
    }
    geometrie.setIndex(gardes);
    const visibles = [...new Set(gardes)];

    // Bas et haut du col dans chaque secteur, lissés sur onze secteurs.
    const bas = new Array(SECTEURS_DU_COL).fill(Infinity);
    const haut = new Array(SECTEURS_DU_COL).fill(-Infinity);
    for (const i of visibles) {
        const s = secteur(angles[i]);
        bas[s] = Math.min(bas[s], positions.getY(i));
        haut[s] = Math.max(haut[s], positions.getY(i));
    }
    const lisser = (valeurs) =>
        valeurs.map((_, s) => {
            const autour = [];
            for (let d = -5; d <= 5; d++) {
                const valeur = valeurs[(s + d + SECTEURS_DU_COL) % SECTEURS_DU_COL];
                if (Number.isFinite(valeur)) autour.push(valeur);
            }
            return autour.reduce((somme, v) => somme + v, 0) / autour.length;
        });
    const basLisse = lisser(bas);
    const hautLisse = lisser(haut);

    const borner = (valeur) => Math.min(1, Math.max(0, valeur));
    const uv = new Float32Array(nombre * 2);
    for (const i of visibles) {
        const s = secteur(angles[i]);
        const hauteur = hautLisse[s] - basLisse[s];
        uv[i * 2] = borner(((((angles[i] - depart) % TOUR) + TOUR) % TOUR) / etendue);
        uv[i * 2 + 1] = hauteur > 1e-4 ? borner((positions.getY(i) - basLisse[s]) / hauteur) : 0.5;
    }
    geometrie.setAttribute('uv', new THREE.BufferAttribute(uv, 2));

    // Le tissu passe juste au-dessus du col.
    for (let i = 0; i < nombre; i++) {
        const point = new THREE.Vector3().fromBufferAttribute(positions, i);
        point.addScaledVector(new THREE.Vector3().fromBufferAttribute(normales, i), EPAISSEUR_DU_COL);
        positions.setXYZ(i, point.x, point.y, point.z);
    }

    return geometrie;
}
