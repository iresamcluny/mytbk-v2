/*
 * L'aspect du tissu : mat, avec un léger relief de trame qui accroche la
 * lumière. Le relief est une « normal map » calculée ici, à partir de l'image
 * du coton du modèle ou d'un tissage dessiné.
 */
import * as THREE from 'three';
import { creerCanvas } from './tissus';

/** Rugosité minimum du coton, et force du relief. */
export const ETOFFE = { rugosite: 0.93, relief: 0.55 };

/** Téléphone ou petit écran : des images plus petites, le calcul reste rapide. */
export const petitEcran = () => window.matchMedia('(pointer: coarse)').matches || window.innerWidth <= 700;

/** Une image en relief : les pentes entre pixels voisins deviennent des directions. */
function enRelief(hauteurs, largeur, hauteur, force) {
    const canvas = creerCanvas([largeur, hauteur]);
    const dessin = canvas.getContext('2d');
    const image = dessin.createImageData(largeur, hauteur);
    const lire = (x, y) => hauteurs[((y + hauteur) % hauteur) * largeur + ((x + largeur) % largeur)];
    let i = 0;
    for (let y = 0; y < hauteur; y++) {
        for (let x = 0; x < largeur; x++) {
            const nx = (lire(x - 1, y) - lire(x + 1, y)) * force;
            const ny = (lire(x, y - 1) - lire(x, y + 1)) * force;
            const longueur = Math.hypot(nx, ny, 1);
            image.data[i++] = ((nx / longueur) * 0.5 + 0.5) * 255;
            image.data[i++] = ((ny / longueur) * 0.5 + 0.5) * 255;
            image.data[i++] = (0.5 / longueur + 0.5) * 255;
            image.data[i++] = 255;
        }
    }
    dessin.putImageData(image, 0, 0);
    const texture = new THREE.CanvasTexture(canvas);
    texture.wrapS = texture.wrapT = THREE.RepeatWrapping;
    texture.anisotropy = 8;

    return texture;
}

/** Le relief d'une image : ce qui est clair ressort (broderie, dentelle, coton photographié). */
export function reliefDeLImage(image) {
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

/** Le relief du coton : un sergé 2/1 (deux fils dessus, un dessous), aux fils un peu irréguliers. Calculé une seule fois. */
export function reliefDeToile() {
    if (tissage) return tissage;

    const [taille, fils] = petitEcran() ? [512, 96] : [1024, 150];
    const epaisseurs = Float32Array.from({ length: fils * 2 }, () => 0.85 + 0.3 * Math.random());
    const hauteurs = new Float32Array(taille * taille);
    for (let y = 0; y < taille; y++) {
        for (let x = 0; x < taille; x++) {
            const [a, b] = [(x / taille) * fils, (y / taille) * fils];
            const [colonne, ligne] = [Math.floor(a), Math.floor(b)];
            const [auTravers, auLong] = [Math.sin(Math.PI * (a - colonne)), Math.sin(Math.PI * (b - ligne))];
            const chaineDessus = (((colonne - ligne) % 3) + 3) % 3 < 2;
            const bombe = chaineDessus ? auTravers * (0.75 + 0.25 * auLong) * epaisseurs[colonne] : auLong * (0.75 + 0.25 * auTravers) * epaisseurs[fils + ligne];
            hauteurs[y * taille + x] = 0.35 + 0.5 * Math.max(0, bombe) ** 0.7 + 0.07 * (Math.random() - 0.5);
        }
    }
    tissage = enRelief(hauteurs, taille, taille, 1.6);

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

/**
 * Le duvet du coton : un reflet doux sur les bords, là où le tissu tourne. Il se
 * branche une fois pour toutes sur les matières de la scène qui ont du relief
 * (les pins, en métal, n'en ont pas) : une matière copiée le garde.
 */
const DUVET = `{
    float bord = pow(1.0 - clamp(dot(normal, normalize(vViewPosition)), 0.0, 1.0), 2.5);
    gl_FragColor.rgb += (diffuseColor.rgb * 0.9 + vec3(0.1)) * bord * FORCE;
}
#include <tonemapping_fragment>`;

const estDuveteuse = (matiere) => Boolean(matiere.normalMap) && matiere.metalness <= 0.3;

THREE.MeshStandardMaterial.prototype.onBeforeCompile = function (nuanceur) {
    if (!estDuveteuse(this)) return;
    nuanceur.fragmentShader = nuanceur.fragmentShader.replace('#include <tonemapping_fragment>', DUVET.replace('FORCE', petitEcran() ? '0.12' : '0.16'));
};

THREE.MeshStandardMaterial.prototype.customProgramCacheKey = function () {
    return estDuveteuse(this) ? 'duvet' : '';
};
