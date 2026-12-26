/*
 * Le décor « Abbaye de Cluny » du mode Admirer, à trois heures de la journée.
 * Fait maison (aucune photo), téléchargé et construit au premier appui sur
 * « Abbaye ». Murs, jardins et ciel ont leur fichier ; ici, l'heure et la caméra.
 */
import * as THREE from 'three';
import { CIELS, ciel, dessinerLAstre, tendreLeCiel } from './abbaye-ciel';
import { MONTEE, planterLeJardin } from './abbaye-jardin';
import { construireLAbbaye, eclairage } from './abbaye-murs';
import { adoucir, borner } from './tissu-porte';

/** Un mètre réel de l'abbaye, dans la scène ; et où elle est, au fond du jardin. */
const ECHELLE = 0.116;
const LOIN = -37;

/**
 * Pour chaque heure (jour, coucher de soleil, nuit) : la teinte du décor, les
 * projecteurs, les fenêtres allumées, l'ombre du mannequin, et les lumières de
 * la biaude (couleur et force : ambiance, principale, douce, contre-jour).
 */
const HEURES = [
    { teinte: [1, 1, 1], projecteurs: 0, fenetres: 0, ombre: 0.34, lampes: null },
    { teinte: [1.1, 0.8, 0.62], projecteurs: 0, fenetres: 0.55, ombre: 0.3, lampes: [[0xffdcc2, 0.6], [0xffb478, 1.12], [0xc9b6ff, 0.36], [0xff9a5c, 0.95]] },
    { teinte: [0.115, 0.155, 0.3], projecteurs: 0.62, fenetres: 1, ombre: 0.42, lampes: [[0xaebdf0, 0.52], [0xffe2bd, 0.8], [0x7f9bff, 0.42], [0xffb060, 0.95]] },
];

/**
 * @param {number} sol la hauteur du sol, dans la scène
 * @param {THREE.Light[]} lampes ambiance, principale, douce, contre-jour (scene.js)
 */
export function creerAbbaye({ scene, rendu, pivot, sol, lampes, sansMouvement }) {
    const groupe = new THREE.Group();
    const abbaye = construireLAbbaye();
    abbaye.scale.setScalar(ECHELLE);
    abbaye.position.set(5, sol + MONTEE, LOIN);
    groupe.add(abbaye);
    planterLeJardin(groupe, sol);
    const { dome, voute, astre, etoiles } = tendreLeCiel(groupe, sol, rendu.getPixelRatio());
    scene.add(groupe);

    const astres = []; // dessinés au premier besoin
    let heure = 0;
    let dernier = 0;

    function changerLHeure(nouvelle) {
        heure = nouvelle;
        const { teinte, projecteurs, fenetres, ombre } = HEURES[heure];
        eclairage.uT.value.setRGB(...teinte);
        eclairage.uF.value = projecteurs;
        eclairage.uW.value = fenetres;
        groupe.traverse((objet) => {
            if (!objet.isMesh || [dome, voute, astre].includes(objet) || objet.parent === abbaye) return;
            for (const matiere of [objet.material].flat()) {
                if (matiere.isShadowMaterial) {
                    matiere.opacity = ombre;
                    matiere.color.setHex(heure === 2 ? 0x04060b : 0x1c2438);
                    continue;
                }
                const deJour = (matiere.userData.deJour ??= matiere.color.clone());
                matiere.color.setRGB(deJour.r * teinte[0], deJour.g * teinte[1], deJour.b * teinte[2]);
            }
        });
        dome.material.map = ciel(heure);
        voute.material.color.set(CIELS[heure][0]).convertSRGBToLinear();
        etoiles.visible = heure === 2;
        astre.visible = heure > 0;
        if (heure === 0) return;
        astres[heure] ??= dessinerLAstre(heure);
        astre.material.map = astres[heure];
        astre.material.needsUpdate = true;
        astre.scale.setScalar(heure === 2 ? 0.62 : 1.25);
    }

    /**
     * Dessine la scène avec le décor. Le mannequin reste debout : incliner la vue
     * fait monter la caméra au lieu de pencher la biaude.
     */
    function dessiner(camera) {
        const inclinaison = pivot.rotation.x;
        const { far } = camera;
        const place = camera.position.clone();
        const direction = camera.quaternion.clone();

        // Le point visé, à la verticale de la biaude.
        const regard = camera.getWorldDirection(new THREE.Vector3());
        const distance = place.z / Math.max(0.05, -regard.z);
        const vise = place.clone().addScaledVector(regard, distance);
        const penche = Math.atan2(Math.sin(inclinaison), Math.cos(inclinaison));
        const auSol = Math.asin(borner((sol + 0.16 - vise.y) / distance, -1, 1));
        const montee = borner(Math.asin(borner(-regard.y, -1, 1)) + penche, auSol, 1.35);
        const large = adoucir(0.5, 1.3, camera.aspect);
        abbaye.position.x = 2.7 + 2.3 * large; // écran étroit : le clocher reste à côté de la tête
        if (heure) astre.position.set(heure === 2 ? -5 - 9 * large : -5 - 18 * large, sol + (heure === 2 ? 12 : 7.5), -88);

        pivot.rotation.x = 0;
        camera.position.set(vise.x, vise.y + Math.sin(montee) * distance, vise.z + Math.cos(montee) * distance);
        camera.lookAt(vise);
        camera.far = 130;
        camera.updateProjectionMatrix();

        const deLHeure = HEURES[heure].lampes;
        const avant = lampes.map(({ color, intensity }) => [color.getHex(), intensity]);
        const regler = (valeurs) => lampes.forEach((lampe, i) => {
            lampe.color.setHex(valeurs[i][0]);
            lampe.intensity = valeurs[i][1];
        });
        if (deLHeure) regler(deLHeure);

        // Les nuages passent lentement.
        const maintenant = performance.now();
        if (!sansMouvement()) dome.rotation.y += borner((maintenant - dernier) / 1000, 0, 0.1) * 0.0025;
        dernier = maintenant;

        groupe.visible = true;
        rendu.render(scene, camera);
        groupe.visible = false; // ailleurs (Modifier, fiche, réalité augmentée), pas de décor

        regler(avant);
        pivot.rotation.x = inclinaison;
        camera.position.copy(place);
        camera.quaternion.copy(direction);
        camera.far = far;
        camera.updateProjectionMatrix();
    }

    groupe.visible = false;
    changerLHeure(0);

    return { dessiner, changerLHeure };
}
