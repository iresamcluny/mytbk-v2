/*
 * Patchs et pins : des images collées sur la biaude, là où le PG les pose. Le
 * décalque (DecalGeometry) épouse toutes les surfaces autour du point : un patch
 * peut être à cheval sur une poche et le devant.
 *
 * Un patch garde son `point` et sa `normale` dans le repère de la biaude, pas de
 * l'écran : il tourne avec elle et se retrouve au même endroit une fois enregistré.
 */
import * as THREE from 'three';
import { DecalGeometry } from 'three/examples/jsm/geometries/DecalGeometry.js';
import { reliefDeLImage } from './matieres';

const MATIERES = {
    patch: { roughness: 0.92, metalness: 0, normalScale: new THREE.Vector2(0.8, 0.8) },
    pin: { roughness: 0.28, metalness: 0.55, normalScale: new THREE.Vector2(1.1, 1.1) },
};

/** @param {THREE.Group} pivot la biaude qui tourne  @param {(objet) => boolean} estAffiche */
export function creerPatchs(pivot, estAffiche) {
    const groupe = new THREE.Group();
    pivot.add(groupe);
    const patchs = new Map(); // id => { genre, taille, rotation, proportion, point, normale, objet }
    const boites = new WeakMap(); // géométrie d'une surface => sa boîte dans le repère de la biaude

    /** Les surfaces affichées à portée du patch (découper les autres serait long pour rien). */
    function surfacesAutour(centre, portee) {
        const versBiaude = pivot.matrixWorld.clone().invert();
        const surfaces = [];
        pivot.traverse((objet) => {
            if (!objet.isMesh || objet.parent === groupe || !objet.geometry.attributes.normal || !estAffiche(objet)) return;
            if (!boites.has(objet.geometry)) {
                objet.geometry.computeBoundingBox();
                boites.set(objet.geometry, objet.geometry.boundingBox.clone().applyMatrix4(versBiaude.clone().multiply(objet.matrixWorld)));
            }
            if (boites.get(objet.geometry).distanceToPoint(centre) <= portee) surfaces.push(objet);
        });

        return surfaces;
    }

    function coller(patch) {
        if (!patch.point) return;
        pivot.updateMatrixWorld(true);
        const point = patch.point.clone().applyMatrix4(pivot.matrixWorld);
        const repere = new THREE.Object3D();
        repere.position.copy(point);
        repere.lookAt(point.clone().add(patch.normale.clone().transformDirection(pivot.matrixWorld)));
        repere.rotateZ((-patch.rotation * Math.PI) / 180);

        const cote = patch.taille / 1000; // la taille est en millimètres
        const volume = new THREE.Vector3(cote, cote * patch.proportion, Math.max(0.03, cote * 0.5));
        const sommets = [];
        const uv = [];
        for (const surface of surfacesAutour(patch.point, volume.length() / 2 + 0.01)) {
            const { position, uv: image } = new DecalGeometry(surface, point, repere.rotation, volume).attributes;
            for (const valeur of position.array) sommets.push(valeur);
            for (const valeur of image.array) uv.push(valeur);
        }

        const geometrie = new THREE.BufferGeometry();
        geometrie.setAttribute('position', new THREE.Float32BufferAttribute(sommets, 3));
        geometrie.setAttribute('uv', new THREE.Float32BufferAttribute(uv, 2));
        geometrie.applyMatrix4(pivot.matrixWorld.clone().invert());
        geometrie.computeVertexNormals();
        patch.objet.geometry.dispose();
        patch.objet.geometry = geometrie;
        patch.objet.visible = true;
    }

    /** Un patch de plus, pas encore posé. Rend son objet 3D. */
    function ajouter(id, image, { genre, taille, rotation }) {
        const texture = new THREE.CanvasTexture(image);
        texture.encoding = THREE.sRGBEncoding;
        texture.anisotropy = 8;
        const objet = new THREE.Mesh(
            new THREE.BufferGeometry(),
            new THREE.MeshStandardMaterial({ map: texture, normalMap: reliefDeLImage(image), transparent: true, alphaTest: 0.08, polygonOffset: true, polygonOffsetFactor: -6, polygonOffsetUnits: -6 }),
        );
        objet.visible = false;
        objet.renderOrder = 2; // par-dessus les zones, les poches et les galons, à la même profondeur
        Object.assign(objet.material, MATIERES[genre]);
        groupe.add(objet);
        patchs.set(id, { genre, taille, rotation, proportion: image.height / image.width, point: null, normale: null, objet });

        return objet;
    }

    function regler(id, { genre, taille, rotation }) {
        const patch = patchs.get(id);
        if (!patch) return;
        Object.assign(patch, { genre, taille, rotation });
        Object.assign(patch.objet.material, MATIERES[genre], { needsUpdate: true });
        coller(patch);
    }

    /** `endroit` : { point, normale } en Vector3 ou en listes, ou null pour le décoller. */
    function placer(id, endroit) {
        const patch = patchs.get(id);
        const enVecteur = (v) => (Array.isArray(v) ? new THREE.Vector3().fromArray(v) : v);
        patch.point = endroit ? enVecteur(endroit.point) : null;
        patch.normale = endroit ? enVecteur(endroit.normale) : null;
        patch.objet.visible = false;
        coller(patch);
    }

    /** Où il est posé, en listes de nombres ; null s'il ne l'est pas. */
    function endroit(id) {
        const patch = patchs.get(id);
        return patch?.point ? { point: patch.point.toArray(), normale: patch.normale.toArray() } : null;
    }

    function retirer(id) {
        const { objet } = patchs.get(id);
        groupe.remove(objet);
        objet.geometry.dispose();
        objet.material.map.dispose();
        objet.material.normalMap.dispose();
        objet.material.dispose();
        patchs.delete(id);
    }

    /** L'image a changé (fond retiré) : le patch reste où il est. */
    function changerLImage(id, image) {
        const patch = patchs.get(id);
        const { material: matiere } = patch.objet;
        matiere.map.dispose();
        matiere.normalMap.dispose();
        matiere.map = new THREE.CanvasTexture(image);
        matiere.map.encoding = THREE.sRGBEncoding;
        matiere.map.anisotropy = 8;
        matiere.normalMap = reliefDeLImage(image);
        patch.proportion = image.height / image.width;
        coller(patch);
    }

    return { groupe, ajouter, regler, placer, endroit, retirer, changerLImage };
}
