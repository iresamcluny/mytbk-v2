/*
 * Le mannequin qui porte la biaude, en mode Admirer : tissu qui bouge, marche,
 * vêtements. Téléchargé au premier besoin (resources/biaude/mannequin.json,
 * fabriqué par resources/biaude/mannequin.py : aucun modèle acheté).
 *
 * Sur un appareil lent, tout s'allège par paliers : ombres, netteté, puis plus
 * aucun mouvement. Et après une minute sans rien toucher, tout se calme.
 */
import * as THREE from 'three';
import adresseDuMannequin from '../../biaude/mannequin.json?url';
import { petitEcran } from './matieres';
import { deformer, mettreLeGrain } from './nuanceurs';
import { creerCanvas } from './tissus';
import { adoucir, borner, creerTissuPorte, GRILLE, placerLesJambes } from './tissu-porte';

const enRadians = (degres) => (degres * Math.PI) / 180;

/** Bras baissés et coudes pliés, en radians. */
const POSE = { bras: enRadians(27), coude: enRadians(15) };

/** Du haut de la casquette aux semelles, en mètres dans le repère du modèle, et la largeur bras compris. */
const TAILLE = { haut: 1.95, bas: -0.02, largeur: 1.32 };

/** Sans rien toucher pendant ce temps (en ms), le tissu et la marche s'arrêtent en 4 secondes. */
const REPOS = 60000;

/**
 * @param {{scene: THREE.Scene, rendu: THREE.WebGLRenderer, pivot: THREE.Group, blouse: THREE.Object3D, socle: THREE.Mesh,
 *   rallongePortee: () => boolean, sansMouvement: () => boolean, alleger: () => void}} options
 */
export function creerMannequin({ scene, rendu, pivot, blouse, socle, rallongePortee, sansMouvement, alleger }) {
    const imageDuTissu = new Uint16Array(GRILLE.largeur * GRILLE.hauteur * 4);
    const ecarts = new THREE.DataTexture(imageDuTissu, GRILLE.largeur, GRILLE.hauteur, THREE.RGBAFormat, THREE.HalfFloatType);
    ecarts.minFilter = ecarts.magFilter = THREE.LinearFilter;
    ecarts.generateMipmaps = false;
    const tissu = creerTissuPorte(imageDuTissu);

    let soleil = null;
    scene.traverse((o) => {
        if (o.isDirectionalLight && o.castShadow) soleil = o;
    });
    const valeurs = {
        versMonde: { value: new THREE.Matrix4() },
        versModele: { value: new THREE.Matrix4() },
        vueDeLaLumiere: { value: soleil.shadow.camera.matrixWorldInverse },
        ecarts: { value: ecarts },
        portee: { value: 0 },
        basDuTissu: { value: 0.13 },
        bras: { value: new THREE.Vector4() },
        balancement: { value: new THREE.Vector2() },
        jambes: { value: new THREE.Vector4() },
        chevilles: { value: new THREE.Vector2() },
        torsion: { value: 0 },
        elan: { value: 0 },
    };

    // Au moment du dessin : la place exacte de la biaude (vue tournée, image partagée, vidéo…).
    scene.onBeforeRender = () => {
        valeurs.versMonde.value.copy(blouse.matrixWorld);
        valeurs.versModele.value.copy(blouse.matrixWorld).invert();
    };

    /* ---------------- Matières ---------------- */

    /** Ajoute la déformation à une matière, une seule fois. */
    function faireSuivre(matiere, corps = false) {
        if (matiere.userData.suit) return;
        matiere.userData.suit = true;
        const { onBeforeCompile: avant, customProgramCacheKey: cle } = matiere;
        matiere.onBeforeCompile = function (nuanceur) {
            avant.call(this, nuanceur);
            Object.assign(nuanceur.uniforms, valeurs);
            deformer(nuanceur, { corps, ombre: this.isMeshDepthMaterial });
        };
        matiere.customProgramCacheKey = function () {
            return `${cle.call(this)}|${corps ? 'corps' : 'porte'}`;
        };
        matiere.needsUpdate = true;
    }

    function matiereDeLOmbre(corps) {
        const matiere = new THREE.MeshDepthMaterial({ depthPacking: THREE.RGBADepthPacking, side: THREE.DoubleSide });
        faireSuivre(matiere, corps);
        return matiere;
    }
    const ombreDuTissu = matiereDeLOmbre(false);
    const ombreDuCorps = matiereDeLOmbre(true);

    /** Tout ce qui est cousu suit le mouvement ; à refaire si une pièce a été ajoutée ou a changé de matière. */
    function habiller() {
        pivot.traverse((objet) => {
            if (!objet.isMesh || objet === corps || objet.parent === corps) return;
            faireSuivre(objet.material);
            objet.customDepthMaterial = ombreDuTissu;
            objet.frustumCulled = false; // sa place réelle n'est connue que de la carte graphique
        });
    }

    /* ---------------- Le mannequin ---------------- */

    let corps = null;
    let telechargement = null;

    function telecharger() {
        telechargement ??= fetch(adresseDuMannequin)
            .then((reponse) => {
                if (!reponse.ok) throw new Error(`Erreur ${reponse.status}`);
                return reponse.json();
            })
            .then(modeler)
            .catch((e) => {
                telechargement = null; // on pourra réessayer
                throw e;
            });

        return telechargement;
    }

    function modeler({ p, ech, nor, c, i, m, cuir, emb }) {
        const octets = (texte) => Uint8Array.from(atob(texte), (lettre) => lettre.charCodeAt(0)).buffer;
        const geometrie = new THREE.BufferGeometry();
        geometrie.setAttribute('position', new THREE.BufferAttribute(Float32Array.from(new Int16Array(octets(p)), (n) => n * ech), 3));
        geometrie.setAttribute('normal', new THREE.BufferAttribute(new Int8Array(octets(nor)), 3, true));
        geometrie.setAttribute('color', new THREE.BufferAttribute(Float32Array.from(new Uint8Array(octets(c)), (n) => (n / 255) ** 2.2), 3));
        geometrie.setIndex(new THREE.BufferAttribute(new Uint16Array(octets(i)), 1));
        geometrie.addGroup(0, cuir, 1); // les mocassins, en cuir
        geometrie.addGroup(cuir, geometrie.index.count - cuir, 0);

        const etoffe = new THREE.MeshStandardMaterial({ vertexColors: true, roughness: 0.8 });
        const mocassins = new THREE.MeshStandardMaterial({ vertexColors: true, roughness: 0.32 });
        if (rendu.capabilities.isWebGL2) {
            geometrie.setAttribute('etoffe', new THREE.BufferAttribute(new Uint8Array(octets(m)), 1));
            etoffe.onBeforeCompile = mettreLeGrain;
            etoffe.customProgramCacheKey = () => 'grain';
        }
        faireSuivre(etoffe, true);
        faireSuivre(mocassins, true);

        corps = new THREE.Mesh(geometrie, [etoffe, mocassins]);
        corps.customDepthMaterial = ombreDuCorps;
        corps.castShadow = corps.receiveShadow = true;
        corps.frustumCulled = false;
        corps.userData.mannequin = true; // jamais pris pour une pièce de la biaude
        corps.add(broderieDeLaCasquette(emb));
    }

    function broderieDeLaCasquette({ p, n, uv, i }) {
        const geometrie = new THREE.BufferGeometry();
        geometrie.setAttribute('position', new THREE.Float32BufferAttribute(p, 3));
        geometrie.setAttribute('normal', new THREE.Float32BufferAttribute(n, 3));
        geometrie.setAttribute('uv', new THREE.Float32BufferAttribute(uv, 2));
        geometrie.setIndex(i);
        const texture = new THREE.CanvasTexture(dessinerLaBroderie());
        texture.encoding = THREE.sRGBEncoding;
        texture.anisotropy = 8;
        const matiere = new THREE.MeshStandardMaterial({ map: texture, roughness: 0.6, transparent: true, depthWrite: false, polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -2 });
        faireSuivre(matiere, true);
        const broderie = new THREE.Mesh(geometrie, matiere);
        broderie.receiveShadow = true;
        broderie.frustumCulled = false;
        broderie.userData.mannequin = true;

        return broderie;
    }

    /* ---------------- Avancer ---------------- */

    let porte = false; // le veut-on ?
    let marche = false;
    let presence = 0; // de 0 (biaude seule) à 1 (portée)
    let part = 0; // de 0 (arrêté) à 1 (il marche)
    let phase = 0;
    let dernier = 0;
    let reste = 0;
    let tourAvant = null;
    let rotation = 0;
    let palier = 0; // 0 : tout ; 1 : moins d'ombres ; 2 : moins net ; 3 : immobile
    let vivacite = 0;
    let touche = performance.now();
    let dernierDessin = 0;
    let dessins = 0;
    let filme = false;
    const tactile = petitEcran();

    const fige = () => palier >= 3 || sansMouvement();
    const actif = () => porte && corps !== null;

    /** Le PG a touché quelque chose : on repart pour une minute. */
    function reveiller() {
        touche = performance.now();
    }

    /** `tour` : où la biaude est tournée, en radians. */
    function avancer(temps, tour) {
        if (!actif() && presence === 0) {
            dernier = temps;
            return;
        }
        const ecoule = dernier ? Math.max(0, (temps - dernier) / 1000) : 0;
        dernier = temps;
        surveillerLaFluidite(ecoule);
        const dt = Math.min(ecoule, 0.1);

        presence = sansMouvement() ? Number(actif()) : borner(presence + (actif() ? dt : -dt) / 0.8, 0, 1);
        valeurs.portee.value = adoucir(0, 1, presence);
        for (const matiere of corps ? [...corps.material, corps.children[0].material] : []) {
            matiere.opacity = adoucir(0, 0.5, presence);
            matiere.transparent = presence < 0.5 || matiere.map !== null;
        }
        if (presence === 0) {
            corps?.parent?.remove(corps);
            return;
        }

        tourAvant ??= tour;
        const vitesse = dt ? borner((tour - tourAvant) / dt, -4.5, 4.5) : 0;
        tourAvant = tour;
        const nouvelle = rotation + (vitesse - rotation) * Math.min(1, dt * 9);
        const acceleration = dt ? borner((nouvelle - rotation) / dt, -22, 22) : 0;
        rotation = nouvelle;

        const calme = filme ? 0 : adoucir(REPOS, REPOS + 4000, performance.now() - touche);
        vivacite = fige() ? 0 : 1 - calme;
        part += ((marche && !fige() ? 1 - calme : 0) - part) * Math.min(1, dt * 2.6);
        if (part < 0.002) part = 0;
        if (part) phase += dt * Math.PI * 2 * 0.8;

        const { jambes, elan } = placerLesJambes(phase, part);
        const pas = Math.sin(phase);
        const souffle = Math.sin(temps * 0.0012) * 0.012 * vivacite;
        valeurs.jambes.value.set(jambes[0].cuisse, jambes[1].cuisse, jambes[0].genou, jambes[1].genou);
        valeurs.chevilles.value.set(jambes[0].cheville, jambes[1].cheville);
        valeurs.torsion.value = -pas * 0.075 * part;
        valeurs.bras.value.set(POSE.bras + souffle, POSE.coude + 0.1 * part, POSE.bras - souffle * 0.6, 0);
        valeurs.balancement.value.set(pas * 0.34 * part + souffle, -pas * 0.34 * part - souffle);
        valeurs.elan.value = elan;

        const bas = rallongePortee() ? 0.13 : 0.73;
        if (bas !== tissu.bas()) {
            tissu.coudre(bas);
            valeurs.basDuTissu.value = bas;
            ecarts.needsUpdate = true;
        }
        if (fige() || !rendu.capabilities.isWebGL2) return;
        reste = Math.min(reste + dt, 0.05);
        let avance = false;
        for (; reste >= 1 / 60; reste -= 1 / 60) {
            tissu.avancer(1 / 60, { rotation, acceleration, vent: (0.9 + part * 0.5) * vivacite, jambes });
            avance = true;
        }
        if (!avance) return;
        tissu.envoyer();
        ecarts.needsUpdate = true;
    }

    /** Faut-il une nouvelle image ? 30 par seconde sur téléphone, plus rien quand tout est calme. */
    function bouge(temps) {
        if (presence > 0 && presence < 1) return true;
        if (!actif() || vivacite < 0.001) return false;
        if (temps - dernierDessin < (tactile || palier ? 30 : 15)) return false;
        dernierDessin = temps;
        return true;
    }

    /** Les ombres coûtent cher : une image sur trois sur téléphone. */
    function ombreARefaire() {
        dessins++;
        return !(tactile || palier) || dessins % 3 === 0;
    }

    let moyenne = 0;
    let mesures = 0;

    function surveillerLaFluidite(ecoule) {
        if (!actif() || presence < 1 || fige() || document.hidden || ecoule > 0.6 || filme) {
            mesures = 0;
            return;
        }
        moyenne = mesures ? moyenne * 0.93 + ecoule * 0.07 : ecoule;
        mesures++;
        if (mesures < 45 || moyenne < 0.048) return; // au moins 20 images par seconde : ça va
        mesures = 0;
        palier++;
        if (palier === 2) alleger();
        if (palier === 3) {
            part = 0;
            tissu.calmer();
            ecarts.needsUpdate = true;
        }
    }

    /* ---------------- Entrer, sortir ---------------- */

    const ombre = { y: socle.position.y, echelle: socle.scale.clone() };

    async function porter() {
        porte = true;
        await telecharger();
        if (!porte) return;
        habiller();
        blouse.add(corps);
        socle.position.y = blouse.position.y + pivot.position.y + 0.004;
        socle.scale.set(0.62, 0.95, 1);
        tourAvant = null;
        reveiller();
    }

    /** `aussitot` : la biaude redevient seule tout de suite, sans fondu. */
    function retirer(aussitot = false) {
        porte = false;
        socle.position.y = ombre.y;
        socle.scale.copy(ombre.echelle);
        if (!aussitot) return;
        presence = 0;
        valeurs.portee.value = 0;
        corps?.parent?.remove(corps);
    }

    /** Le temps d'une image (la fiche, la réalité augmentée), la biaude seule. */
    function sansLui(dessiner) {
        const avant = valeurs.portee.value;
        valeurs.portee.value = 0;
        if (corps) corps.visible = false;
        try {
            return dessiner();
        } finally {
            valeurs.portee.value = avant;
            if (corps) corps.visible = true;
        }
    }

    /**
     * Où regarder et de combien reculer pour le voir en entier, entre des bandes
     * (en pixels) prises en haut et en bas par les boutons.
     */
    function cadrer(largeur, hauteur, [enHaut, enBas]) {
        const { haut, bas, largeur: deLarge } = TAILLE;
        const echelle = blouse.scale.x;
        const sol = blouse.position.y + pivot.position.y;
        const pente = Math.tan(enRadians(15));
        const visible = Math.max(0.4, (hauteur - enHaut - enBas) / hauteur);
        const distance = Math.max(((haut - bas) * echelle) / visible / (2 * pente), deLarge / ((2 * pente * largeur) / hauteur)) + 0.3;
        const parPixel = (2 * distance * pente) / hauteur;

        return { y: sol + ((haut + bas) / 2) * echelle + ((enHaut - enBas) / 2) * parPixel, distance };
    }

    return {
        porter,
        retirer,
        sansLui,
        habiller,
        avancer,
        bouge,
        ombreARefaire,
        reveiller,
        cadrer,
        marcher: (oui) => (marche = oui),
        filmer: (oui) => (filme = oui),
        estPorte: actif,
        peutMarcher: () => rendu.capabilities.isWebGL2 && !fige(),
        detruire: () => ecarts.dispose(),
    };
}

/** L'emblème de la casquette, brodé en fil blanc : dessiné au trait, l'axe au milieu, puis en miroir. */
function dessinerLaBroderie() {
    const canvas = creerCanvas([512, 512]);
    const dessin = canvas.getContext('2d');
    dessin.setTransform(0.5, 0, 0, 0.6, 256, -66.8);
    dessin.lineCap = dessin.lineJoin = 'round';
    dessin.strokeStyle = dessin.fillStyle = '#fff';
    const trait = (epaisseur, chemin) => {
        dessin.lineWidth = epaisseur * 1.3;
        dessin.stroke(new Path2D(chemin));
    };
    const point = (x, y, rayon) => {
        dessin.beginPath();
        dessin.arc(x, y, rayon, 0, Math.PI * 2);
        dessin.fill();
    };

    for (const cote of [1, -1]) {
        dessin.save();
        dessin.scale(cote, 1);
        trait(27, 'M0 172 L115 450 C165 560 215 615 295 625 C390 640 462 590 460 515 C455 470 425 462 410 480');
        trait(27, 'M4 795 L115 450 C135 365 165 312 212 308 C275 305 312 385 312 470 C312 600 285 700 195 775 L170 765');
        trait(44, 'M158 345 C185 300 240 300 268 345');
        trait(34, 'M215 598 C265 628 330 636 380 618');
        point(414, 496, 30);
        point(160, 762, 31);
        trait(27, 'M0 862 C35 862 62 842 70 812');
        trait(25, 'M0 912 C40 892 82 862 118 830');
        dessin.restore();
    }
    trait(17, 'M28 352 C8 326 -38 338 -30 372 C-24 392 -2 390 12 392 M4 392 C-52 390 -78 430 -66 470 C-50 512 32 514 56 470 C66 448 60 428 52 412 M-8 438 C14 440 30 414 64 412');

    // Le relief du fil : de fines hachures, seulement sur la broderie.
    dessin.setTransform(1, 0, 0, 1, 0, 0);
    dessin.globalCompositeOperation = 'source-atop';
    dessin.strokeStyle = 'rgba(120, 130, 165, 0.34)';
    dessin.lineWidth = 1.4;
    dessin.beginPath();
    for (let x = -512; x < 512; x += 5) {
        dessin.moveTo(x, 512);
        dessin.lineTo(x + 300, 0);
    }
    dessin.stroke();

    return canvas;
}
