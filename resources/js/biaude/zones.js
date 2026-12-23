/*
 * Les zones grises qu'on peut remplir (Zones.php) : le tissu d'un panneau du
 * modèle, recoupé entre des bords droits. Partout ailleurs, la zone s'arrête à
 * la couture, comme le panneau. Gauche = côté cœur (x positif).
 */
import * as THREE from 'three';
import { trouverParties } from './coutures';
import { enToile } from './matieres';

/**
 * panneau : partie du modèle (PARTIES, coutures.js). x et y : les bords, en
 * mètres, plus larges que le panneau là où c'est la couture qui arrête la zone.
 * bascule : l'inclinaison du tissu, en degrés, pour que l'image ne s'étire pas.
 */
const ZONES = {
    depucelage: { panneau: 'dos', x: [-0.26, 0.26], y: [1.527, 1.8], bascule: 38 },
    dos_gauche: { panneau: 'dos', x: [0.17, 0.3], y: [0.6, 1.527], bascule: 0 },
    dos_droit: { panneau: 'dos', x: [-0.3, -0.17], y: [0.6, 1.527], bascule: 0 },
    pectoral_gauche: { panneau: 'devant_gauche', x: [0, 0.3], y: [1.437, 1.8], bascule: 30 },
    pectoral_droit: { panneau: 'devant_droit', x: [-0.3, 0], y: [1.437, 1.8], bascule: 30 },
    devant_gauche: { panneau: 'devant_gauche', x: [0, 0.3], y: [0.6, 1.437], bascule: 0 },
    devant_droit: { panneau: 'devant_droit', x: [-0.3, 0], y: [0.6, 1.437], bascule: 0 },
};

export const NOMS_DES_ZONES = Object.keys(ZONES);

/** Garde la partie d'un polygone où `reste(point)` est positif, en coupant ses côtés au bord. */
function couper(polygone, reste) {
    const garde = [];
    polygone.forEach((ici, i) => {
        const suivant = polygone[(i + 1) % polygone.length];
        const [a, b] = [reste(ici.point), reste(suivant.point)];
        if (a >= 0) garde.push(ici);
        if (a >= 0 !== b >= 0) {
            const part = a / (a - b);
            garde.push({ point: ici.point.clone().lerp(suivant.point, part), normale: ici.normale.clone().lerp(suivant.normale, part) });
        }
    });

    return garde;
}

/** Les triangles d'un panneau, dans le repère de la blouse, recoupés entre les bords de la zone. */
function decouper(blouse, panneau, [gauche, droite], [bas, haut]) {
    const bords = [(p) => p.x - gauche, (p) => droite - p.x, (p) => p.y - bas, (p) => haut - p.y];
    const versBlouse = blouse.matrixWorld.clone().invert().multiply(panneau.matrixWorld);
    const { position, normal } = panneau.geometry.attributes;
    const index = panneau.geometry.index?.array ?? [...Array(position.count).keys()];
    const sommets = Array.from({ length: position.count }, (_, i) => ({
        point: new THREE.Vector3().fromBufferAttribute(position, i).applyMatrix4(versBlouse),
        normale: new THREE.Vector3().fromBufferAttribute(normal, i).transformDirection(versBlouse),
    }));

    const triangles = [];
    for (let t = 0; t < index.length; t += 3) {
        let morceau = [sommets[index[t]], sommets[index[t + 1]], sommets[index[t + 2]]];
        for (const bord of bords) if (morceau.length) morceau = couper(morceau, bord);
        for (let i = 2; i < morceau.length; i++) triangles.push(morceau[0], morceau[i - 1], morceau[i]);
    }

    return triangles;
}

/** Rend la zone et la forme de son image (hauteur ÷ largeur), ou null si le modèle n'a pas ce panneau. */
export function creerZone(blouse, nom, texture) {
    const { panneau, x, y, bascule } = ZONES[nom];
    const sommets = trouverParties(blouse, panneau).flatMap((partie) => decouper(blouse, partie, x, y));
    if (!sommets.length) return null;

    // La hauteur le long du tissu : il penche vers l'épaule, en haut du dos comme du devant.
    const auDos = panneau === 'dos';
    const angle = (bascule * Math.PI) / 180;
    const hauteurs = sommets.map(({ point }) => point.y * Math.cos(angle) + (auDos ? 1 : -1) * point.z * Math.sin(angle));
    const bas = hauteurs.reduce((a, b) => Math.min(a, b));
    const haut = hauteurs.reduce((a, b) => Math.max(a, b));
    const uv = sommets.flatMap(({ point }, i) => {
        const u = (point.x - x[0]) / (x[1] - x[0]);
        return [auDos ? 1 - u : u, (hauteurs[i] - bas) / (haut - bas)]; // vu de dos, la gauche est à droite
    });

    const geometrie = new THREE.BufferGeometry();
    geometrie.setAttribute('position', new THREE.Float32BufferAttribute(sommets.flatMap(({ point }) => point.toArray()), 3));
    geometrie.setAttribute('normal', new THREE.Float32BufferAttribute(sommets.flatMap(({ normale }) => normale.normalize().toArray()), 3));
    geometrie.setAttribute('uv', new THREE.Float32BufferAttribute(uv, 2));

    const zone = new THREE.Mesh(
        geometrie,
        new THREE.MeshStandardMaterial({
            map: texture,
            roughness: 0.88,
            transparent: true,
            side: THREE.DoubleSide,
            polygonOffset: true,
            polygonOffsetFactor: -2,
            polygonOffsetUnits: -2,
            ...enToile(),
        }),
    );
    zone.receiveShadow = true;
    zone.userData.zone = true;
    blouse.add(zone);

    return { zone, proportion: (haut - bas) / (x[1] - x[0]) };
}

/** Une zone grise reste là, transparente : on peut la survoler (`lueur`, de 0 à 1) et la choisir. */
export function montrerLaZone(zone, remplie, lueur = 0) {
    zone.material.opacity = remplie ? 1 : Math.min(1, lueur * 1.4);
    zone.material.depthWrite = remplie;
    zone.castShadow = remplie;
}
