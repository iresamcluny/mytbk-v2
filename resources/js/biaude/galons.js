/*
 * Les galons : de petites bandes cousues le long des coutures (Galons.php). Sur
 * les manches, elles suivent la grille du modèle ; autour du corps et sur la
 * couture d'épaule, on relève la forme du tissu avec des rayons.
 *
 * Tout se calcule dans le repère de la blouse : on peut ajouter un galon
 * pendant que la biaude tourne.
 */
import * as THREE from 'three';
import { ecartDuFanal, finDuFanal, MANCHE, trouverPartie, trouverParties } from './coutures';
import { creerGeometrie } from './geometrie';
import { reliefDeLImage } from './matieres';

/** Autour du corps : la hauteur du bord haut, en mètres, d'après la largeur et le réglage (de 0 à 1). */
const HAUTEURS = {
    rallonge: (largeur) => 0.741 + largeur,
    pectoraux: () => 1.437,
    corps: (largeur, reglage) => 0.78 + 0.72 * reglage,
};

/** Écart avec le tissu, en mètres : assez pour ne pas le traverser, trop peu pour se voir. */
const ECART = { manche: 0.0016, corps: 0.0025, rallonge: 0.006, epaule: 0.0035 };

/** Un bout de ruban (rubans.js) couvre 9 fois sa largeur ; 4 fois sur l'épaule, qui est courte. */
const REPETITION = { tour: 9, epaule: 4 };

/** Où chercher la couture d'épaule : du col au haut de la manche. */
const EPAULE = { x: [0.1, 0.255], z: 0.12, y: 1.35, pas: 70, rayons: 60 };

const TOUR = { secteurs: 180, rangs: 4, rayon: 0.9 };

const CORPS = ['dos', 'devant_gauche', 'devant_droit', 'revers_gauche', 'revers_droit', 'poche_haut_gauche', 'poche_bas_gauche', 'poche_bas_droite'];

/**
 * Une bande de `rangs` × `colonnes` carreaux ; un carreau sans tissu dessous est
 * laissé vide. `dehors` : vers où elle regarde, à son premier point (null :
 * déjà dans le bon sens). Elle n'a que cette face : par l'ouverture de la blouse, on ne la voit pas à l'envers.
 */
function creerBande(sommets, uv, rangs, colonnes, dehors, existe = () => true) {
    const point = (i) => new THREE.Vector3().fromArray(sommets, i * 3);
    const [bord, voisin, dessous] = [point(0), point(1), point(colonnes + 1)];
    const aLEndroit = !dehors || dessous.sub(bord).cross(voisin.sub(bord)).dot(dehors) > 0;
    const triangles = [];
    for (let r = 0; r < rangs; r++) {
        for (let c = 0; c < colonnes; c++) {
            if (!existe(r, c)) continue;
            const a = r * (colonnes + 1) + c;
            const b = a + colonnes + 1;
            if (aLEndroit) triangles.push(a, b, a + 1, a + 1, b, b + 1);
            else triangles.push(a, a + 1, b, a + 1, b + 1, b);
        }
    }

    return creerGeometrie(sommets, uv, triangles);
}

/** Les triangles de ces surfaces, dans le repère de la blouse : neuf nombres chacun. */
function trianglesDe(surfaces, blouse) {
    const versBlouse = blouse.matrixWorld.clone().invert();
    const sommets = [];
    const point = new THREE.Vector3();
    for (const surface of surfaces) {
        const matrice = versBlouse.clone().multiply(surface.matrixWorld);
        const { position } = surface.geometry.attributes;
        const index = surface.geometry.index?.array ?? [...Array(position.count).keys()];
        for (const i of index) sommets.push(...point.fromBufferAttribute(position, i).applyMatrix4(matrice).toArray());
    }

    return sommets;
}

/** @param {THREE.Object3D} blouse  @param {?THREE.Mesh} pocheDroite cousue en option  @param {(cote: string) => boolean} fanalPorte */
export function creerGalons(blouse, pocheDroite, fanalPorte) {
    blouse.updateMatrixWorld(true);
    const rayon = new THREE.Raycaster();
    // Sans le tissu posé sur les poches (coutures.js), attaché à leur objet : il peut être caché.
    const duModele = CORPS.flatMap((nom) => trouverParties(blouse, nom)).filter(({ parent }) => !parent.isMesh);
    const corps = trianglesDe(duModele, blouse);
    const poche = pocheDroite ? trianglesDe([pocheDroite], blouse) : [];
    const cretes = {}; // côté => la couture d'épaule, relevée une seule fois
    const galons = new Map(); // id => { matiere, objets, reglages }

    /** Ce qui, du corps, touche cette boîte : le rayon n'a que ça à traverser. */
    function morceau(boite) {
        const gardes = [];
        const triangle = new THREE.Box3();
        for (const sommets of pocheDroite?.visible ? [corps, poche] : [corps]) {
            for (let i = 0; i < sommets.length; i += 9) {
                triangle.min.set(
                    Math.min(sommets[i], sommets[i + 3], sommets[i + 6]),
                    Math.min(sommets[i + 1], sommets[i + 4], sommets[i + 7]),
                    Math.min(sommets[i + 2], sommets[i + 5], sommets[i + 8]),
                );
                triangle.max.set(
                    Math.max(sommets[i], sommets[i + 3], sommets[i + 6]),
                    Math.max(sommets[i + 1], sommets[i + 4], sommets[i + 7]),
                    Math.max(sommets[i + 2], sommets[i + 5], sommets[i + 8]),
                );
                if (boite.intersectsBox(triangle)) for (let k = 0; k < 9; k++) gardes.push(sommets[i + k]);
            }
        }
        const geometrie = new THREE.BufferGeometry();
        geometrie.setAttribute('position', new THREE.Float32BufferAttribute(gardes, 3));

        return new THREE.Mesh(geometrie, new THREE.MeshBasicMaterial({ side: THREE.DoubleSide }));
    }

    function toucher(tissu, depart, vers) {
        rayon.set(depart, vers);
        return rayon.intersectObject(tissu, false)[0] ?? null;
    }

    /* ---------------- Autour du corps ---------------- */

    function autourDuCorps({ place, largeur, hauteur }) {
        const { secteurs, rangs } = TOUR;
        const l = largeur / 1000;
        const haut = HAUTEURS[place](l, hauteur / 100);
        // Un quart de tour à la fois : quatre fois moins de tissu à traverser pour chaque rayon.
        const quarts = [[0, 0], [0, -2], [-2, -2], [-2, 0]].map(([x, z]) =>
            morceau(new THREE.Box3(new THREE.Vector3(x - 0.01, haut - l, z - 0.01), new THREE.Vector3(x + 2.01, haut, z + 2.01))),
        );

        const lignes = [];
        for (let r = 0; r <= rangs; r++) {
            const y = haut - (l * r) / rangs;
            const ligne = [];
            for (let s = 0; s <= secteurs; s++) {
                const angle = (s / secteurs) * Math.PI * 2;
                const vers = new THREE.Vector3(-Math.sin(angle), 0, -Math.cos(angle));
                const quart = quarts[Math.min(3, Math.floor((4 * s) / secteurs))];
                const touche = toucher(quart, vers.clone().multiplyScalar(-TOUR.rayon).setY(y), vers);
                // Plus loin que le milieu, c'est l'intérieur du dos, vu par l'ouverture.
                if (touche && touche.distance < TOUR.rayon) {
                    const dehors = touche.face.normal.clone();
                    if (dehors.dot(vers) > 0) dehors.negate();
                    ligne.push(touche.point.addScaledVector(dehors, ECART[place] ?? ECART.corps).setY(y));
                } else ligne.push(null); // l'ouverture de la blouse
            }
            lignes.push(ligne);
        }

        const longueurs = [0];
        for (let s = 1; s <= secteurs; s++) {
            const [avant, ici] = [lignes[0][s - 1], lignes[0][s]];
            longueurs.push(longueurs[s - 1] + (avant && ici ? avant.distanceTo(ici) : 0));
        }
        // Là où il manque un point, aucun carreau : on en répète un vrai, pour ne pas fausser la taille du galon.
        const unPoint = lignes.flat().find(Boolean);
        if (!unPoint) return null;
        const sommets = lignes.flatMap((ligne) => ligne.flatMap((p) => (p ?? unPoint).toArray()));
        const uv = lignes.flatMap((ligne, r) => ligne.flatMap((_, s) => [longueurs[s] / (l * REPETITION.tour), 1 - r / rangs]));
        const existe = (r, s) => {
            const [a, b, c, d] = [lignes[r][s], lignes[r][s + 1], lignes[r + 1][s], lignes[r + 1][s + 1]];
            // Un saut entre deux points voisins : on passe d'un devant à l'autre, le ruban s'arrête là.
            return a && b && c && d && a.distanceTo(b) < 0.03;
        };

        return creerBande(sommets, uv, rangs, secteurs, null, existe);
    }

    /* ---------------- Couture d'épaule ---------------- */

    /** Le point le plus haut du tissu entre le devant et le dos, du col vers la manche, puis lissé. */
    function releverLaCrete(cote) {
        const sens = cote === 'gauche' ? 1 : -1;
        const [debut, fin] = EPAULE.x;
        const tissu = morceau(
            new THREE.Box3(new THREE.Vector3(sens > 0 ? debut : -fin, EPAULE.y, -EPAULE.z), new THREE.Vector3(sens > 0 ? fin : -debut, 2.2, EPAULE.z)),
        );
        const bas = new THREE.Vector3(0, -1, 0);
        const crete = [];
        for (let i = 0; i <= EPAULE.pas; i++) {
            const x = sens * (debut + ((fin - debut) * i) / EPAULE.pas);
            let sommet = null;
            for (let j = 0; j <= EPAULE.rayons; j++) {
                const touche = toucher(tissu, new THREE.Vector3(x, 2.2, EPAULE.z * ((2 * j) / EPAULE.rayons - 1)), bas);
                if (touche && (!sommet || touche.point.y > sommet.y)) sommet = touche.point;
            }
            if (!sommet) continue;
            const avant = crete[crete.length - 1];
            if (avant && sommet.y < avant.y - 0.012) break; // on tombe de l'épaule : la manche commence
            if (!avant || sommet.y <= avant.y + 0.004) crete.push(sommet);
        }

        for (let passe = 0; passe < 8; passe++) {
            for (let i = 1; i < crete.length - 1; i++) crete[i].lerp(crete[i - 1].clone().add(crete[i + 1]).multiplyScalar(0.5), 0.5);
        }

        return crete;
    }

    function surLEpaule({ largeur }, cote) {
        const crete = (cretes[cote] ??= releverLaCrete(cote));
        if (crete.length < 3) return null;

        const l = largeur / 1000;
        const bandes = 4;
        const sommets = [];
        const uv = [];
        let longueur = 0;
        crete.forEach((point, i) => {
            const vers = crete[Math.min(crete.length - 1, i + 1)].clone().sub(crete[Math.max(0, i - 1)]).normalize();
            const dehors = new THREE.Vector3(0, 1, 0).addScaledVector(vers, -vers.y).normalize();
            const travers = dehors.clone().cross(vers).normalize();
            if (i) longueur += point.distanceTo(crete[i - 1]);
            for (let b = 0; b <= bandes; b++) {
                const f = b / bandes - 0.5;
                // La bande redescend de part et d'autre de la couture, comme l'épaule.
                sommets.push(...point.clone().addScaledVector(travers, f * l).addScaledVector(dehors, ECART.epaule - f * f * l * 0.5).toArray());
                uv.push(longueur / (l * REPETITION.epaule), 1 - b / bandes);
            }
        });

        return creerBande(sommets, uv, crete.length - 1, bandes, new THREE.Vector3(0, 1, 0));
    }

    /* ---------------- Manches ---------------- */

    function surLaManche({ place, largeur, hauteur }, cote, manche) {
        const { rangs, points } = MANCHE;
        const { position, normal } = manche.geometry.attributes;
        const dessus = Math.floor(points / 2);
        const lire = (attribut, rang, p) => new THREE.Vector3().fromBufferAttribute(attribut, rang * points + p);

        // La longueur parcourue depuis l'épaule, sur le dessus du bras.
        const parcours = [0];
        for (let r = 1; r < rangs; r++) parcours.push(parcours[r - 1] + lire(position, r, dessus).distanceTo(lire(position, r - 1, dessus)));

        const l = largeur / 1000;
        const [couture, bout, poignet] = [parcours[1], parcours[finDuFanal(manche)], parcours[rangs - 1]];
        const porte = fanalPorte(cote);
        const depart = {
            fanal: Math.min(poignet - l, bout - (porte ? 0.006 : 0)), // glissé sous le bord du fanal
            emmanchure: couture + 0.002,
            poignet: poignet - l - 0.003,
            manche: couture + ((poignet - couture - l) * hauteur) / 100,
        }[place];

        /** Par-dessus le fanal s'il est porté, puis contre la manche juste après son bord. */
        const ecartA = (s) => {
            if (!porte) return ECART.manche;
            const enDescendant = Math.min(1, Math.max(0, (s - couture) / (bout - couture)));
            return ECART.manche + ecartDuFanal(enDescendant) * Math.max(0, 1 - Math.max(0, s - bout) / 0.005);
        };

        const rangees = place === 'fanal' ? 16 : 6;
        const sommets = [];
        for (let r = 0; r <= rangees; r++) {
            const s = depart + (l * r) / rangees;
            let i = 0;
            while (i < rangs - 2 && parcours[i + 1] < s) i++;
            const part = Math.min(1, Math.max(0, (s - parcours[i]) / (parcours[i + 1] - parcours[i] || 1)));
            for (let p = 0; p < points; p++) {
                const dehors = lire(normal, i, p).lerp(lire(normal, i + 1, p), part).normalize();
                sommets.push(...lire(position, i, p).lerp(lire(position, i + 1, p), part).addScaledVector(dehors, ecartA(s)).toArray());
            }
        }

        let tour = 0;
        for (let p = 1; p < points; p++) tour += Math.hypot(...[0, 1, 2].map((axe) => sommets[p * 3 + axe] - sommets[(p - 1) * 3 + axe]));
        const fois = Math.max(1, Math.round(tour / (l * REPETITION.tour)));
        const uv = [];
        for (let r = 0; r <= rangees; r++) {
            for (let p = 0; p < points; p++) {
                const u = p / (points - 1);
                uv.push((cote === 'gauche' ? u : 1 - u) * fois, 1 - r / rangees);
            }
        }

        return creerBande(sommets, uv, rangees, points - 1, lire(normal, 1, 0));
    }

    /* ---------------- Coudre, retirer ---------------- */

    function coudre(galon) {
        const { reglages, matiere } = galon;
        decoudre(galon);
        const ajouter = (geometrie, parent, modele = null) => {
            if (!geometrie) return;
            const objet = new THREE.Mesh(geometrie, matiere);
            if (modele) {
                objet.position.copy(modele.position);
                objet.quaternion.copy(modele.quaternion);
                objet.scale.copy(modele.scale);
            }
            objet.castShadow = true;
            objet.renderOrder = 1; // par-dessus les zones et les poches
            parent.add(objet);
            galon.objets.push(objet);
        };

        if (HAUTEURS[reglages.place]) {
            ajouter(autourDuCorps(reglages), blouse);
            return;
        }
        for (const cote of reglages.cote === 'deux' ? ['gauche', 'droite'] : [reglages.cote]) {
            if (reglages.place === 'epaule') {
                ajouter(surLEpaule(reglages, cote), blouse);
                continue;
            }
            const manche = trouverPartie(blouse, `manche_${cote}`);
            if (manche) ajouter(surLaManche(reglages, cote, manche), manche.parent, manche);
        }
    }

    function decoudre({ objets }) {
        for (const objet of objets.splice(0)) {
            objet.parent.remove(objet);
            objet.geometry.dispose();
        }
    }

    /** Pose un galon, ou le refait s'il existe. Rend ses objets 3D (toujours la même liste). */
    function poser(id, ruban, reglages) {
        let galon = galons.get(id);
        if (!galon) {
            const texture = new THREE.CanvasTexture(ruban);
            texture.encoding = THREE.sRGBEncoding;
            texture.wrapS = THREE.RepeatWrapping;
            texture.anisotropy = 8;
            const matiere = new THREE.MeshStandardMaterial({
                map: texture,
                roughness: 0.82,
                normalScale: new THREE.Vector2(0.9, 0.9), // les fils ressortent
                transparent: true,
                alphaTest: 0.4, // les jours de la dentelle
                polygonOffset: true,
                polygonOffsetFactor: -4,
                polygonOffsetUnits: -4,
            });
            galon = { matiere, objets: [] };
            galons.set(id, galon);
        }
        galon.reglages = reglages;
        galon.matiere.map.needsUpdate = true;
        galon.matiere.normalMap?.dispose();
        galon.matiere.normalMap = reliefDeLImage(ruban);
        galon.matiere.normalMap.wrapT = THREE.ClampToEdgeWrapping;
        coudre(galon);

        return galon.objets;
    }

    function retirer(id) {
        const galon = galons.get(id);
        if (!galon) return;
        decoudre(galon);
        galon.matiere.map.dispose();
        galon.matiere.normalMap.dispose();
        galon.matiere.dispose();
        galons.delete(id);
    }

    /** Un fanal ou la poche droite vient d'être mis ou retiré : les galons s'y posent autrement. */
    function refaire() {
        galons.forEach(coudre);
    }

    return { poser, retirer, refaire };
}
