/*
 * L'aspect du tissu : mat, avec un léger relief de trame qui accroche la
 * lumière. Le relief est une « normal map » calculée ici, à partir de l'image
 * du coton du modèle ou d'un tissage dessiné.
 */
import * as THREE from 'three';
import { creerCanvas } from './tissus';

/** Rugosité minimum du coton, et force du relief. */
export const ETOFFE = { rugosite: 0.93, relief: 0.55 };

const TAILLE = 512;
const FILS = 110; // dans la largeur du tissage dessiné

/** Une image en relief : les pentes entre pixels voisins deviennent des directions. */
function enRelief(hauteurs, largeur, hauteur, force) {
    const canvas = creerCanvas([largeur, hauteur]);
    const dessin = canvas.getContext('2d');
    const image = dessin.createImageData(largeur, hauteur);
    const lire = (x, y) => hauteurs[((y + hauteur) % hauteur) * largeur + ((x + largeur) % largeur)];
    for (let y = 0; y < hauteur; y++) {
        for (let x = 0; x < largeur; x++) {
            const nx = (lire(x - 1, y) - lire(x + 1, y)) * force;
            const ny = (lire(x, y - 1) - lire(x, y + 1)) * force;
            const longueur = Math.hypot(nx, ny, 1);
            image.data.set([nx, ny, 1, 1].map((n, i) => (i === 3 ? 255 : ((n / longueur) * 0.5 + 0.5) * 255)), (y * largeur + x) * 4);
        }
    }
    dessin.putImageData(image, 0, 0);
    const texture = new THREE.CanvasTexture(canvas);
    texture.wrapS = texture.wrapT = THREE.RepeatWrapping;
    texture.anisotropy = 8;

    return texture;
}

function reliefDeLImage(image) {
    const largeur = Math.min(1024, image.width);
    const hauteur = Math.min(1024, image.height);
    const dessin = creerCanvas([largeur, hauteur]).getContext('2d');
    dessin.drawImage(image, 0, 0, largeur, hauteur);
    const pixels = dessin.getImageData(0, 0, largeur, hauteur).data;
    const hauteurs = new Float32Array(largeur * hauteur);
    for (let i = 0; i < hauteurs.length; i++) hauteurs[i] = (pixels[i * 4] * 0.3 + pixels[i * 4 + 1] * 0.59 + pixels[i * 4 + 2] * 0.11) / 255;

    return enRelief(hauteurs, largeur, hauteur, 2.2);
}

let tissage = null;

/** Le relief d'une toile : fils dessus, fils dessous. Calculé une seule fois. */
export function reliefDeToile() {
    if (tissage) return tissage;

    const hauteurs = new Float32Array(TAILLE * TAILLE);
    for (let y = 0; y < TAILLE; y++) {
        for (let x = 0; x < TAILLE; x++) {
            const [a, b] = [(x / TAILLE) * FILS, (y / TAILLE) * FILS];
            const dessus = (Math.floor(a) + Math.floor(b)) % 2 === 1;
            const [long, travers] = dessus ? [a, b] : [b, a];
            const fil = Math.sin(long * 2 * Math.PI) * Math.sin(travers * Math.PI);
            hauteurs[y * TAILLE + x] = 0.5 + 0.25 * fil + 0.06 * (Math.random() - 0.5);
        }
    }
    tissage = enRelief(hauteurs, TAILLE, TAILLE, 1.6);

    return tissage;
}

/** Ce qu'il faut ajouter à une matière pour qu'elle ait le relief de la toile. */
export const enToile = (part = 0.5) => ({
    normalMap: reliefDeToile(),
    normalScale: new THREE.Vector2(ETOFFE.relief * part, ETOFFE.relief * part),
});

/** Le coton du modèle : mat, et en relief d'après sa propre image. */
export function rendreMate(blouse) {
    const reliefs = new Map(); // image du modèle => son relief
    const vues = new Set();
    blouse.traverse(({ material: matiere, geometry: geometrie }) => {
        if (!matiere?.isMeshStandardMaterial || vues.has(matiere)) return;
        vues.add(matiere);
        matiere.metalness = 0;
        matiere.roughness = Math.max(matiere.roughness, ETOFFE.rugosite);
        if (!matiere.map?.image || !geometrie.attributes.uv) return;
        if (!reliefs.has(matiere.map)) {
            const relief = reliefDeLImage(matiere.map.image);
            relief.repeat.copy(matiere.map.repeat);
            relief.offset.copy(matiere.map.offset);
            relief.flipY = matiere.map.flipY;
            reliefs.set(matiere.map, relief);
        }
        matiere.normalMap = reliefs.get(matiere.map);
        matiere.normalScale.set(ETOFFE.relief, ETOFFE.relief);
        matiere.needsUpdate = true;
    });
}
