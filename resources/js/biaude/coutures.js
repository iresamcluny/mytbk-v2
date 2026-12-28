/*
 * Ce qui se coud sur le modèle lui-même, en plus des pièces de geometrie.js :
 * fanals, poche poitrine droite, image des poches, manches et revers colorés.
 * Tout se calcule sur une blouse droite, avant que la vue ne la tourne.
 *
 * Les parties du modèle sont reconnues à leur nom ; une partie absente est
 * simplement laissée de côté.
 */
import * as THREE from 'three';
import { creerGeometrie } from './geometrie';
import { enToile, ETOFFE, petitEcran } from './matieres';

/** La grille extérieure d'une manche : 85 rangs de l'épaule au poignet, 73 points par tour. */
export const MANCHE = { rangs: 85, points: 73 };

/** Fanal : longueur sur le bras, écart avec la manche, et évasement du bas. */
const FANAL = { longueur: 0.14, ecart: 0.003, evasement: 0.004 };
/** Longueur d'un bout de manche, comptée depuis le poignet (mètres). */
const BOUT_DE_MANCHE = 0.08;

const ECART_DES_POCHES = 0.0025;

/** Du bord de la poche au bord du tissu. Celle du blason est couverte jusqu'aux bords. */
export const MARGE = 0.006;
export const MARGE_DU_BLASON = 0.0015;

/** Nom de nos pièces => partie du modèle. « l » est le côté cœur. */
const PARTIES = {
    manche_gauche: /^sleeve_tube_l/,
    manche_droite: /^sleeve_tube_r/,
    revers_gauche: /revers_l/,
    revers_droit: /revers_r/,
    poche_haut_gauche: /pocket_chest/,
    poche_bas_gauche: /pocket_l_/,
    poche_bas_droite: /pocket_r_/,
    dos: /back/,
    devant_gauche: /left_l/,
    devant_droit: /front_r/,
    coutures: /coutures/,
};

/** Les surfaces du modèle qui appartiennent à cette partie. */
export function trouverParties(blouse, nom) {
    const trouvees = [];
    blouse.traverse((objet) => {
        if (!objet.isMesh) return;
        for (let o = objet; o && o !== blouse; o = o.parent) {
            if (PARTIES[nom].test(o.name)) {
                trouvees.push(objet);
                return;
            }
        }
    });

    return trouvees;
}

/** La première, ou null. */
export const trouverPartie = (blouse, nom) => trouverParties(blouse, nom)[0] ?? null;

function memePlace(objet, modele) {
    objet.position.copy(modele.position);
    objet.quaternion.copy(modele.quaternion);
    objet.scale.copy(modele.scale);
}

const point = (attribut, i) => new THREE.Vector3().fromBufferAttribute(attribut, i);

/* ------------------------------ Manches et revers ------------------------------ */

/**
 * Prépare une partie du modèle à recevoir une couleur ou une image. Rend une
 * fonction `habiller(oui)` qui passe du tissu gris d'origine au nôtre.
 */
function preparerTissu(partie, texture, uv = null) {
    const gris = partie.material.clone();
    const tissu = new THREE.MeshStandardMaterial({ map: texture, roughness: ETOFFE.rugosite, vertexColors: gris.vertexColors, side: gris.side, ...enToile(0.7) });
    const uvDOrigine = partie.geometry.attributes.uv;
    partie.material = gris;

    return (oui) => {
        const voulu = oui ? tissu : gris;
        if (partie.material === voulu) return;
        voulu.emissive.copy(partie.material.emissive); // la pièce survolée reste éclairée
        voulu.emissiveIntensity = partie.material.emissiveIntensity;
        partie.material = voulu;
        if (uv) partie.geometry.setAttribute('uv', oui ? uv : uvDOrigine);
    };
}

export function preparerRevers(partie, texture) {
    texture.wrapS = texture.wrapT = THREE.RepeatWrapping;
    texture.offset.set(0.45, 0); // le liseré tombe sur les bords

    return preparerTissu(partie, texture);
}

/**
 * La manche, avec l'image déroulée du poignet (v = 0) à l'épaule (v = 1), et le
 * tour du bras en u. Rend aussi ses `mesures`, pour la montrer dépliée (patron.js).
 */
export function preparerManche(partie, texture, cote) {
    const positions = partie.geometry.attributes.position;
    const { rangs, points } = MANCHE;

    // Le milieu du bras à chaque rang, et la longueur parcourue depuis l'épaule.
    const milieux = [];
    const parcours = [0];
    for (let r = 0; r < rangs; r++) {
        const milieu = new THREE.Vector3();
        for (let p = 0; p < points - 1; p++) milieu.add(point(positions, r * points + p));
        milieux.push(milieu.divideScalar(points - 1));
        if (r > 0) parcours.push(parcours[r - 1] + milieu.distanceTo(milieux[r - 1]));
    }
    const longueur = parcours[rangs - 1];

    const tourAu = (rang) => {
        let tour = 0;
        for (let p = 0; p < points - 1; p++) tour += point(positions, rang * points + p).distanceTo(point(positions, rang * points + p + 1));
        return tour;
    };

    const uv = new Float32Array(positions.count * 2);
    for (let i = 0; i < positions.count; i++) {
        let rang = Math.floor(i / points);
        let u = (i % points) / (points - 1);
        if (rang >= rangs) {
            // Intérieur et poignet, hors de la grille : la couleur du rang le plus proche.
            const ici = point(positions, i);
            const ecarts = milieux.map((milieu) => milieu.distanceToSquared(ici));
            rang = ecarts.indexOf(Math.min(...ecarts));
            u = 0.5;
        }
        uv[i * 2] = cote === 'gauche' ? u : 1 - u;
        uv[i * 2 + 1] = 1 - parcours[rang] / longueur;
    }

    return {
        habiller: preparerTissu(partie, texture, new THREE.BufferAttribute(uv, 2)),
        proportion: longueur / tourAu(40),
        mesures: { longueur, haut: tourAu(4), poignet: tourAu(rangs - 1) },
    };
}

/* ------------------------------ Fanals ------------------------------ */

/** Écart entre le fanal et la manche, de l'épaule (0) à son bord (1) : il s'évase vers le bas. */
export const ecartDuFanal = (descente) => FANAL.ecart + FANAL.evasement * Math.max(0, (descente - 0.35) / 0.65) ** 1.6;

/** Le rang de la manche où le fanal s'arrête. */
export function finDuFanal(manche) {
    const positions = manche.geometry.attributes.position;
    const { points } = MANCHE;
    const dessus = Math.floor(points / 2);
    let rang = 0;
    for (let longueur = 0; rang < MANCHE.rangs - 1; rang++) {
        longueur += point(positions, rang * points + dessus).distanceTo(point(positions, (rang + 1) * points + dessus));
        if (longueur > FANAL.longueur) break;
    }

    return rang;
}

/** L'épaulette : le haut de la manche, un peu plus grand, qui part sous la couture. */
export function creerFanal(manche, texture, cote) {
    const positions = manche.geometry.attributes.position;
    const normales = manche.geometry.attributes.normal;
    const { points } = MANCHE;
    const rangs = finDuFanal(manche) + 1;

    const sommets = [];
    const uv = [];
    const triangles = [];
    for (let r = 1; r < rangs; r++) {
        const descente = (r - 1) / (rangs - 2); // 0 à l'épaule, 1 en bas du fanal
        const ecart = ecartDuFanal(descente);
        for (let p = 0; p < points; p++) {
            const i = r * points + p;
            sommets.push(...point(positions, i).addScaledVector(point(normales, i).normalize(), ecart).toArray());
            const u = p / (points - 1);
            uv.push(cote === 'gauche' ? u : 1 - u, 1 - descente);
            if (r < rangs - 1 && p < points - 1) {
                const a = (r - 1) * points + p;
                triangles.push(a, a + 1, a + points, a + 1, a + points + 1, a + points);
            }
        }
    }

    const fanal = new THREE.Mesh(
        creerGeometrie(sommets, uv, triangles),
        new THREE.MeshStandardMaterial({ map: texture, roughness: 0.88, side: THREE.DoubleSide, polygonOffset: true, polygonOffsetFactor: -2, ...enToile(0.64) }),
    );
    fanal.castShadow = true;
    memePlace(fanal, manche);
    manche.parent.add(fanal);

    return fanal;
}

/** Le bout de manche : une pièce noire autour du poignet, de la même longueur que le reste d'un fanal réduit. */
export function creerBoutDeManche(manche) {
    const positions = manche.geometry.attributes.position;
    const normales = manche.geometry.attributes.normal;
    const { points, rangs } = MANCHE;
    const dessus = Math.floor(points / 2);
    let premier = rangs - 1;
    for (let longueur = 0; premier > 1 && longueur < BOUT_DE_MANCHE; premier--) {
        longueur += point(positions, premier * points + dessus).distanceTo(point(positions, (premier - 1) * points + dessus));
    }

    const sommets = [];
    const uv = [];
    const triangles = [];
    const lignes = rangs - premier;
    for (let r = 0; r < lignes; r++) {
        for (let p = 0; p < points; p++) {
            const i = (premier + r) * points + p;
            sommets.push(...point(positions, i).addScaledVector(point(normales, i).normalize(), FANAL.ecart).toArray());
            uv.push(p / (points - 1), 1 - r / (lignes - 1));
            if (r < lignes - 1 && p < points - 1) {
                const a = r * points + p;
                triangles.push(a, a + 1, a + points, a + 1, a + points + 1, a + points);
            }
        }
    }

    const bout = new THREE.Mesh(
        creerGeometrie(sommets, uv, triangles),
        new THREE.MeshStandardMaterial({ color: '#121314', roughness: 0.88, side: THREE.DoubleSide, polygonOffset: true, polygonOffsetFactor: -2, ...enToile(0.64) }),
    );
    bout.castShadow = true;
    memePlace(bout, manche);
    manche.parent.add(bout);

    return bout;
}

/* ------------------------------ Poches ------------------------------ */

/** Retourne une surface de l'autre côté de la biaude (x devient -x), avancée de `dz`. */
function enMiroir(geometrie, dz) {
    const index = geometrie.index.array;
    for (let t = 0; t < index.length; t += 3) [index[t + 1], index[t + 2]] = [index[t + 2], index[t + 1]];
    geometrie.scale(-1, 1, 1);
    geometrie.translate(0, 0, dz);
    geometrie.deleteAttribute('normal');
    geometrie.computeVertexNormals();

    return geometrie;
}

/** La poche poitrine droite : celle de gauche en miroir, avec ses surpiqûres. */
export function creerPocheDroite(blouse) {
    const gauche = trouverPartie(blouse, 'poche_haut_gauche');
    if (!gauche) return null;

    const geometrie = gauche.geometry.clone();
    geometrie.computeBoundingBox();
    const boite = geometrie.boundingBox.clone().expandByScalar(0.004);
    const centre = geometrie.boundingBox.getCenter(new THREE.Vector3());

    // Les deux devants ne sont pas à la même profondeur : l'un passe sur l'autre.
    const profondeur = (nom, x) => {
        const devant = trouverPartie(blouse, nom);
        if (!devant) return null;
        const depart = gauche.parent.localToWorld(new THREE.Vector3(x, centre.y, 1));
        const vers = gauche.parent.localToWorld(new THREE.Vector3(x, centre.y, 0)).sub(depart).normalize();
        const [touche] = new THREE.Raycaster(depart, vers).intersectObject(devant, false);
        return touche ? gauche.parent.worldToLocal(touche.point.clone()).z : null;
    };
    const aGauche = profondeur('devant_gauche', centre.x);
    const aDroite = profondeur('devant_droit', -centre.x);
    const dz = aGauche === null || aDroite === null ? 0 : aDroite - aGauche;

    const poche = new THREE.Mesh(enMiroir(geometrie, dz), gauche.material.clone());
    poche.castShadow = true;
    memePlace(poche, gauche);

    const coutures = trouverPartie(blouse, 'coutures');
    if (coutures?.geometry.index) {
        const positions = coutures.geometry.attributes.position;
        const index = coutures.geometry.index.array;
        const gardes = [];
        for (let t = 0; t < index.length; t += 3) {
            const triangle = [index[t], index[t + 1], index[t + 2]];
            if (triangle.every((i) => boite.containsPoint(point(positions, i)))) gardes.push(...triangle);
        }
        if (gardes.length) {
            // Seulement les points gardés : la caméra vise le milieu de la poche, coutures comprises.
            const tout = coutures.geometry.clone();
            tout.setIndex(gardes);
            const fil = tout.toNonIndexed();
            fil.setIndex([...gardes.keys()]);
            const surpiqure = new THREE.Mesh(enMiroir(fil, dz), coutures.material.clone());
            surpiqure.position.copy(coutures.position).sub(gauche.position);
            poche.add(surpiqure);
        }
    }
    gauche.parent.add(poche);
    poche.updateMatrixWorld(true);

    return poche;
}

/**
 * Le relief d'une poche vue de face, sur une grille : pour chaque point, sa
 * `hauteur` vers l'avant et vers où le tissu regarde (`dehors`), ou null à côté.
 * Chaque triangle est projeté sur la grille et le plus en avant gagne : bien
 * plus rapide que des milliers de rayons.
 */
function releverLaFace(poche, { droite, haut, avant }, { min, max }, colonnes, lignes) {
    const { position } = poche.geometry.attributes;
    const index = poche.geometry.index?.array ?? [...Array(position.count).keys()];
    const face = poche.material.side;
    const monde = Array.from({ length: position.count }, (_, i) => point(position, i).applyMatrix4(poche.matrixWorld));
    const plans = monde.map((p) => [p.dot(droite), p.dot(haut), p.dot(avant)]);
    const [pasX, pasY] = [(max.x - min.x) / colonnes, (max.y - min.y) / lignes];
    const grille = new Array((colonnes + 1) * (lignes + 1)).fill(null);

    for (let t = 0; t < index.length; t += 3) {
        const [i, j, k] = [index[t], index[t + 1], index[t + 2]];
        const dehors = monde[j].clone().sub(monde[i]).cross(monde[k].clone().sub(monde[i])).normalize();
        const versNous = dehors.dot(avant);
        if ((face === THREE.FrontSide && versNous <= 0) || (face === THREE.BackSide && versNous >= 0)) continue;
        if (versNous < 0) dehors.negate();

        const [[ax, ay, az], [bx, by, bz], [cx, cy, cz]] = [plans[i], plans[j], plans[k]];
        const aire = (by - cy) * (ax - cx) + (cx - bx) * (ay - cy);
        if (Math.abs(aire) < 1e-14) continue;
        const c0 = Math.max(0, Math.ceil((Math.min(ax, bx, cx) - min.x) / pasX));
        const c1 = Math.min(colonnes, Math.floor((Math.max(ax, bx, cx) - min.x) / pasX));
        const l0 = Math.max(0, Math.ceil((max.y - Math.max(ay, by, cy)) / pasY));
        const l1 = Math.min(lignes, Math.floor((max.y - Math.min(ay, by, cy)) / pasY));
        for (let l = l0; l <= l1; l++) {
            const y = max.y - pasY * l;
            for (let c = c0; c <= c1; c++) {
                const x = min.x + pasX * c;
                const partA = ((by - cy) * (x - cx) + (cx - bx) * (y - cy)) / aire;
                const partB = ((cy - ay) * (x - cx) + (ax - cx) * (y - cy)) / aire;
                const partC = 1 - partA - partB;
                if (Math.min(partA, partB, partC) < -1e-6) continue; // hors du triangle
                const hauteur = partA * az + partB * bz + partC * cz;
                const rang = l * (colonnes + 1) + c;
                if (!grille[rang] || hauteur > grille[rang].hauteur) grille[rang] = { hauteur, dehors };
            }
        }
    }

    return grille;
}

/**
 * Le tissu posé sur une poche : une grille projetée sur sa face avant, qui en
 * suit les plis. `marge` : MARGE ou MARGE_DU_BLASON.
 */
export function couvrirPoche(poche, texture, marge) {
    poche.updateMatrixWorld(true);
    const positions = poche.geometry.attributes.position;
    const centre = new THREE.Box3().setFromObject(poche).getCenter(new THREE.Vector3());
    const rayon = new THREE.Raycaster();

    // Vers où regarde la poche (elle est presque toujours tournée vers nous).
    rayon.set(new THREE.Vector3(centre.x, centre.y, centre.z + 1), new THREE.Vector3(0, 0, -1));
    const [face] = rayon.intersectObject(poche, false);
    const avant = face ? face.face.normal.clone().transformDirection(poche.matrixWorld) : new THREE.Vector3(0, 0, 1);
    if (avant.z < 0) avant.negate();
    avant.setY(0).normalize();
    const droite = new THREE.Vector3(0, 1, 0).cross(avant).normalize();
    const haut = avant.clone().cross(droite).normalize();

    // Son contour dans ce plan.
    const contour = new THREE.Box3();
    for (let i = 0; i < positions.count; i++) {
        const p = point(positions, i).applyMatrix4(poche.matrixWorld);
        contour.expandByPoint(new THREE.Vector3(p.dot(droite), p.dot(haut), p.dot(avant)));
    }
    const { min, max } = contour;
    min.x += marge;
    min.y += marge;
    max.x -= marge;
    max.y -= marge === MARGE_DU_BLASON ? 0.002 : marge * 3.2; // sous l'ourlet du haut
    const proportion = (max.y - min.y) / (max.x - min.x);

    const colonnes = petitEcran() ? 90 : 140;
    const lignes = Math.max(16, Math.round(colonnes * proportion));
    const relief = releverLaFace(poche, { droite, haut, avant }, contour, colonnes, lignes);
    const sommets = [];
    const uv = [];
    const touches = [];
    for (let l = 0; l <= lignes; l++) {
        for (let c = 0; c <= colonnes; c++) {
            const touche = relief[l * (colonnes + 1) + c];
            const ici = centre.clone();
            if (touche) {
                ici.set(0, 0, 0)
                    .addScaledVector(droite, min.x + ((max.x - min.x) * c) / colonnes)
                    .addScaledVector(haut, max.y - ((max.y - min.y) * l) / lignes)
                    .addScaledVector(avant, touche.hauteur)
                    .addScaledVector(touche.dehors, ECART_DES_POCHES);
            }
            sommets.push(...poche.worldToLocal(ici).toArray());
            touches.push(Boolean(touche));
            uv.push(c / colonnes, 1 - l / lignes);
        }
    }

    // Un carreau à cheval sur le bord n'est gardé qu'à moitié : le tissu suit les coins et l'ouverture en biais.
    const triangles = [];
    for (let l = 0; l < lignes; l++) {
        for (let c = 0; c < colonnes; c++) {
            const a = l * (colonnes + 1) + c;
            const [b, d, e] = [a + 1, a + colonnes + 1, a + colonnes + 2];
            const manques = [a, b, d, e].filter((i) => !touches[i]);
            if (manques.length === 0) triangles.push(a, d, b, b, d, e);
            if (manques.length === 1) triangles.push(...{ [a]: [b, d, e], [b]: [a, d, e], [d]: [a, e, b], [e]: [a, d, b] }[manques[0]]);
        }
    }

    const tissu = new THREE.Mesh(
        creerGeometrie(sommets, uv, triangles),
        new THREE.MeshStandardMaterial({ map: texture, transparent: true, roughness: 0.8, side: THREE.DoubleSide, polygonOffset: true, polygonOffsetFactor: -2, ...enToile(0.55) }),
    );
    poche.add(tissu);

    return { tissu, proportion };
}
