/*
 * La scène 3D : la blouse, la lumière, la caméra, et les gestes (glisser pour
 * tourner, molette ou deux doigts pour zoomer, clic droit, Maj ou deux doigts
 * pour déplacer la vue, flèches du clavier). Elle ne
 * connaît rien de la page : elle prévient par `surSurvol`, `surChoix` et `surPose`.
 */
import * as THREE from 'three';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';
import { couvrirPoche, creerFanal, creerPocheDroite, preparerManche, preparerRevers, trouverPartie } from './coutures';
import { creerCol, creerMoutarde, creerRallonge, creerZados } from './geometrie';
import { rendreMate } from './matieres';
import { creerPatchs } from './patchs';
import { creerCanvas } from './tissus';
import { creerZone, montrerLaZone, NOMS_DES_ZONES } from './zones';

const TOUR = Math.PI * 2;
const DISTANCE = { depart: 4.6, mini: 0.55, maxi: 8 };

/** Vues proposées sous la biaude : tour et bascule, en degrés. */
export const VUES = [
    { nom: 'Face', tour: 0, bascule: 0 },
    { nom: 'Trois-quarts', tour: 45, bascule: 0 },
    { nom: 'Profil', tour: 90, bascule: 0 },
    { nom: 'Dos', tour: 180, bascule: 0 },
    { nom: 'Dessus', tour: 0, bascule: 90 },
    { nom: 'Dessous', tour: 0, bascule: -90 },
];

/** D'où l'on regarde chaque pièce quand on la choisit : tour, bascule (en degrés) et distance. */
const REGARDS = {
    moutarde: [180, 6, 1.5],
    zados: [180, 0, 2.7],
    col: [160, 20, 1.3],
    rallonge: [180, -6, 3],
    fanal_gauche: [-60, 12, 1.6],
    fanal_droit: [60, 12, 1.6],
    revers: [0, 0, 2.6],
    poche_haut_gauche: [0, 4, 1.5],
    poche_haut_droite: [0, 4, 1.5],
    poche_bas_gauche: [-25, 0, 1.7],
    poche_bas_droite: [25, 0, 1.7],
    manche_gauche: [-70, 4, 2.1],
    manche_droite: [70, 4, 2.1],
    zone_depucelage: [180, 8, 1.7],
    zone_dos_gauche: [200, 0, 2.4],
    zone_dos_droit: [160, 0, 2.4],
    zone_pectoral_gauche: [20, 6, 1.6],
    zone_pectoral_droit: [-20, 6, 1.6],
    zone_devant_gauche: [20, 0, 2.4],
    zone_devant_droit: [-20, 0, 2.4],
};

const CENTRE = new THREE.Vector3(0, -0.15, 0);

/** Jusqu'où l'on peut déplacer la vue : la biaude ne se perd pas hors de l'écran. */
const BORDS = new THREE.Box3(new THREE.Vector3(-1.2, -1.4, -2), new THREE.Vector3(1.2, 1.3, 2));

/** La pièce survolée s'allume en fondu doré, puis bat doucement. */
const LUEUR = { couleur: 0xe9bc55, force: 0.3, battement: 0.13, vitesse: 0.0045 };

const enRadians = (degres) => (degres * Math.PI) / 180;
const bornerDistance = (d) => Math.min(DISTANCE.maxi, Math.max(DISTANCE.mini, d));

/** L'angle équivalent à `voulu` le plus proche de `actuel` : la biaude tourne toujours par le chemin le plus court. */
function parLePlusCourt(voulu, actuel) {
    let ecart = (((voulu - actuel) % TOUR) + TOUR) % TOUR;
    if (ecart > Math.PI) ecart -= TOUR;
    return actuel + ecart;
}

/**
 * @param {HTMLCanvasElement} canvas
 * @param {Object<string, HTMLCanvasElement>} tissus canvas de chaque pièce (tissus.js, TAILLES)
 * @param {{sansMouvement: () => boolean, surSurvol: Function, surChoix: Function, surPose: Function}} options
 */
export function creerScene(canvas, tissus, { sansMouvement, surSurvol, surChoix, surPose }) {
    const cadre = canvas.parentElement;
    const rendu = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true });
    rendu.setPixelRatio(Math.min(window.devicePixelRatio, 2));
    rendu.outputEncoding = THREE.sRGBEncoding;
    rendu.shadowMap.enabled = true;
    rendu.shadowMap.type = THREE.PCFSoftShadowMap;
    rendu.setClearColor(0, 0); // transparent : le fond vient du CSS

    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(30, 1, 0.02, 50);
    eclairer(scene);

    const pivot = new THREE.Group();
    pivot.position.copy(CENTRE);
    scene.add(pivot);

    const textures = {};
    for (const [nom, tissu] of Object.entries(tissus)) {
        textures[nom] = new THREE.CanvasTexture(tissu);
        textures[nom].encoding = THREE.sRGBEncoding;
        textures[nom].anisotropy = 8;
    }

    const pieces = {}; // nom => ses objets 3D (à survoler et à choisir), une fois le modèle chargé
    const montrer = {}; // nom du tissu => comment le montrer ou le cacher
    const portees = {}; // nom du tissu => est-il porté ?
    const patchs = creerPatchs(pivot, (objet) => estAffiche(objet) && !objet.userData.zone);

    /* ---------------- Chargement du modèle ---------------- */

    async function charger(adresse, surProgres) {
        const { scene: blouse } = await new Promise((reussi, rate) => {
            new GLTFLoader().load(adresse, reussi, ({ loaded }) => surProgres(loaded), rate);
        });
        if (detruite) return;

        blouse.traverse((objet) => {
            if (!objet.isMesh) return;
            objet.castShadow = objet.receiveShadow = true;
            if (objet.material.map) objet.material.map.anisotropy = rendu.capabilities.getMaxAnisotropy();
        });

        rendreMate(blouse);

        // Les pièces se calculent sur une blouse droite ; la boucle d'affichage la retourne ensuite.
        pivot.rotation.set(0, 0, 0);
        pivot.add(blouse);
        pivot.updateMatrixWorld(true);
        const dos = {
            moutarde: creerMoutarde(blouse, textures.moutarde),
            zados: creerZados(blouse, textures.zados),
            rallonge: creerRallonge(blouse, textures.rallonge),
            col: creerCol(blouse, textures.col), // s'ajoute lui-même, à côté du col du modèle
        };
        blouse.add(dos.moutarde, dos.zados, dos.rallonge);
        for (const [nom, objet] of Object.entries(dos)) {
            pieces[nom] = [objet];
            montrer[nom] = (oui) => (objet.visible = oui);
        }
        const formes = habiller(blouse);
        for (const nom in montrer) montrer[nom](portees[nom] ?? true);

        // Centrée, et à l'échelle de la vue.
        const boite = new THREE.Box3().setFromObject(blouse);
        const taille = boite.getSize(new THREE.Vector3());
        const echelle = Math.min(1.85 / taille.y, 2.9 / taille.x);
        blouse.scale.setScalar(echelle);
        blouse.position.copy(boite.getCenter(new THREE.Vector3())).multiplyScalar(-echelle);

        return formes;
    }

    /**
     * Les parties du modèle lui-même : fanaux, poches, manches, revers, zones.
     * Rend leur forme (hauteur ÷ largeur), pour leurs dessins, et les mesures des
     * manches, pour les montrer dépliées.
     */
    function habiller(blouse) {
        const proportions = {};
        const manches = {};

        const pocheDroite = creerPocheDroite(blouse);
        const poches = {
            poche_haut_gauche: trouverPartie(blouse, 'poche_haut_gauche'),
            poche_haut_droite: pocheDroite,
            poche_bas_gauche: trouverPartie(blouse, 'poche_bas_gauche'),
            poche_bas_droite: trouverPartie(blouse, 'poche_bas_droite'),
        };
        for (const [nom, poche] of Object.entries(poches)) {
            if (!poche) continue;
            if (poche !== pocheDroite) poche.material = poche.material.clone(); // pour l'éclairer seule
            // La poche haut gauche porte le blason : son tissu la couvre jusqu'aux bords.
            const { tissu, proportion } = couvrirPoche(poche, textures[nom], nom === 'poche_haut_gauche' ? 0.0015 : 0.006);
            proportions[nom] = proportion;
            pieces[nom] = [poche];
            montrer[nom] = (oui) => (tissu.visible = oui);
        }
        if (pocheDroite) montrer.poche_droite = (oui) => (pocheDroite.visible = oui);

        for (const [manche, fanal, cote] of [['manche_gauche', 'fanal_gauche', 'gauche'], ['manche_droite', 'fanal_droit', 'droite']]) {
            const partie = trouverPartie(blouse, manche);
            if (!partie) continue;
            const epaulette = creerFanal(partie, textures[fanal], cote);
            pieces[fanal] = [epaulette];
            montrer[fanal] = (oui) => (epaulette.visible = oui);

            const { habiller: colorer, proportion, mesures } = preparerManche(partie, textures[manche], cote);
            proportions[manche] = proportion;
            manches[cote] = mesures;
            pieces[manche] = [partie];
            montrer[manche] = colorer;
        }

        // Les deux revers se choisissent ensemble : c'est la même bande.
        pieces.revers = [];
        for (const nom of ['revers_gauche', 'revers_droit']) {
            const partie = trouverPartie(blouse, nom);
            if (!partie) continue;
            montrer[nom] = preparerRevers(partie, textures[nom]);
            pieces.revers.push(partie);
        }

        for (const nom of NOMS_DES_ZONES) {
            const faite = creerZone(blouse, nom, textures[`zone_${nom}`]);
            if (!faite) continue;
            proportions[`zone_${nom}`] = faite.proportion;
            pieces[`zone_${nom}`] = [faite.zone];
            montrer[`zone_${nom}`] = (oui) => montrerLaZone(faite.zone, oui);
        }

        return { proportions, manches };
    }

    /** Le canvas d'une pièce a changé. `portee` : faux si le PG l'a retirée. */
    function actualiser(nom, portee) {
        if (textures[nom]) textures[nom].needsUpdate = true;
        portees[nom] = portee;
        montrer[nom]?.(portee);
    }

    /* ---------------- Rotation, zoom, déplacement ---------------- */

    let tour = 0;
    let bascule = 0;
    let elanTour = 0;
    let elanBascule = 0;
    let distance = DISTANCE.depart;
    let cible = null; // vue demandée : on y va en douceur
    let distanceVoulue = null;
    const regard = CENTRE.clone(); // le point que regarde la caméra
    const regardVoulu = CENTRE.clone();
    let selectionActive = true;

    function arreter() {
        cible = null;
        elanTour = elanBascule = 0;
    }

    function tournerVers(tourVoulu, basculeVoulue) {
        arreter();
        cible = [parLePlusCourt(enRadians(tourVoulu), tour), parLePlusCourt(enRadians(basculeVoulue), bascule)];
        if (sansMouvement()) {
            [tour, bascule] = cible;
            cible = null;
        }
    }

    /** Une des vues du bas : toute la biaude, sous cet angle. */
    function allerALaVue(vue) {
        tournerVers(vue.tour, vue.bascule);
        voirEnEntier();
    }

    function voirEnEntier() {
        regardVoulu.copy(CENTRE);
        distanceVoulue = DISTANCE.depart;
    }

    /** Tourne la biaude vers une pièce et s'en approche. */
    function regarder(nom) {
        if (!REGARDS[nom] || !pieces[nom]?.length) return;
        const [tourVoulu, basculeVoulue, d] = REGARDS[nom];

        // Où sera la pièce une fois la biaude tournée.
        pivot.rotation.set(enRadians(basculeVoulue), enRadians(tourVoulu), 0);
        pivot.updateMatrixWorld(true);
        const boite = new THREE.Box3();
        for (const objet of pieces[nom]) boite.expandByObject(objet);
        pivot.rotation.set(bascule, tour, 0);
        pivot.updateMatrixWorld(true);

        tournerVers(tourVoulu, basculeVoulue);
        boite.getCenter(regardVoulu);
        distanceVoulue = d;
    }

    const doigts = new Map(); // pointeurs posés => dernière position
    let depart = null; // position du premier appui : un appui sans glisser est un clic
    let pincement = null; // zoom et déplacement à deux doigts
    let deplacement = null; // le pointeur qui déplace la vue (clic droit, ou Maj)

    const ecartDesDoigts = () => {
        const [a, b] = [...doigts.values()];
        return Math.hypot(a.x - b.x, a.y - b.y);
    };

    const milieuDesDoigts = () => {
        const [a, b] = [...doigts.values()];
        return { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 };
    };

    /** Ce que vaut un pixel de l'écran, en mètres, là où l'on regarde. */
    const metresParPixel = () => (2 * distance * decalage.recul * Math.tan(enRadians(camera.fov) / 2)) / cadre.clientHeight;

    /** La vue suit le pointeur, de `x` et `y` pixels. */
    function deplacerLaVue(x, y) {
        const pixel = metresParPixel();
        regard.x -= x * pixel;
        regard.y += y * pixel;
        BORDS.clampPoint(regard, regard);
        regardVoulu.copy(regard);
    }

    function appuyer(e) {
        canvas.setPointerCapture(e.pointerId);
        const deplace = e.button === 2 || e.shiftKey;
        if (doigts.size === 0 && !deplace && (poserIci(e) || prendreUnPatch(e))) return;
        doigts.set(e.pointerId, { x: e.clientX, y: e.clientY });
        arreter();
        deplacement = deplace ? e.pointerId : null;
        depart = doigts.size === 1 && !deplace ? { x: e.clientX, y: e.clientY } : null;
        pincement = doigts.size === 2 ? { ecart: ecartDesDoigts(), distance, milieu: milieuDesDoigts() } : null;
    }

    function bouger(e) {
        if (patchTenu?.doigt === e.pointerId) {
            deplacerLePatch(e);
            return;
        }
        const avant = doigts.get(e.pointerId);
        if (!avant) {
            if (aPoser) suivreLePointeur(e);
            else survoler(e);
            return;
        }
        doigts.set(e.pointerId, { x: e.clientX, y: e.clientY });
        if (pincement) {
            distanceVoulue = null;
            distance = bornerDistance((pincement.distance * pincement.ecart) / Math.max(1, ecartDesDoigts()));
            const milieu = milieuDesDoigts();
            deplacerLaVue(milieu.x - pincement.milieu.x, milieu.y - pincement.milieu.y);
            pincement.milieu = milieu;
            return;
        }
        if (deplacement === e.pointerId) {
            deplacerLaVue(e.clientX - avant.x, e.clientY - avant.y);
            return;
        }
        elanTour = (e.clientX - avant.x) * 0.01;
        elanBascule = (e.clientY - avant.y) * 0.01;
        tour += elanTour;
        bascule += elanBascule;
    }

    function relacher(e) {
        if (patchTenu?.doigt === e.pointerId) {
            const { id } = patchTenu;
            patchTenu = null;
            surChoix(id);
            return;
        }
        doigts.delete(e.pointerId);
        if (doigts.size < 2) pincement = null;
        if (deplacement === e.pointerId) deplacement = null;
        const immobile = depart && Math.hypot(e.clientX - depart.x, e.clientY - depart.y) < 6;
        if (e.type === 'pointerup' && immobile && selectionActive) {
            const { nom, uv } = pieceSous(e);
            // Sur une manche colorée, on sait aussi à quelle hauteur du bras : 0 à l'épaule, 1 au poignet.
            quitter(); // la biaude va tourner : plus rien n'est survolé
            if (nom) surChoix(nom, portees[nom] && uv ? 1 - uv.y : null);
        }
        depart = null;
    }

    /** Zoome vers le pointeur : ce qu'il montre ne bouge pas. */
    function zoomer(e) {
        e.preventDefault();
        const voulue = bornerDistance(distance * (1 + Math.max(-0.25, Math.min(0.25, e.deltaY * 0.0012))));
        const bord = canvas.getBoundingClientRect();
        const part = 1 - voulue / distance;
        const x = e.clientX - bord.left - bord.width / 2 + decalage.x;
        const y = e.clientY - bord.top - bord.height / 2 + decalage.y;
        deplacerLaVue(-x * part, -y * part);
        distanceVoulue = null;
        distance = voulue;
    }

    /** Quand on admire, un double-clic remet la biaude au milieu. */
    function recentrer() {
        if (!selectionActive) voirEnEntier();
    }

    function clavier(e) {
        const sens = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[e.key];
        if (!sens) return;
        e.preventDefault();
        arreter();
        tour += enRadians(15) * sens[0];
        bascule += enRadians(15) * sens[1];
    }

    /* ---------------- Pièce sous le pointeur ---------------- */

    const rayon = new THREE.Raycaster();
    let survolee = null;

    /** Ce que touche le pointeur, du plus proche au plus loin. */
    function sousLePointeur(e) {
        const bord = canvas.getBoundingClientRect();
        const point = new THREE.Vector2(((e.clientX - bord.left) / bord.width) * 2 - 1, 1 - ((e.clientY - bord.top) / bord.height) * 2);
        rayon.setFromCamera(point, camera);

        return rayon.intersectObject(pivot, true).filter(({ object }) => estAffiche(object));
    }

    function nomDeLaPiece(objet) {
        for (let o = objet; o; o = o.parent) {
            const nom = Object.keys(pieces).find((n) => pieces[n].includes(o));
            if (nom) return nom;
        }
        return null;
    }

    function pieceSous(e) {
        const touches = sousLePointeur(e);
        const nom = touches.length ? nomDeLaPiece(touches[0].object) : null;
        if (nom) return { nom, uv: touches[0].uv };

        // Une zone est posée à même le tissu : le rayon peut toucher le tissu juste avant elle.
        const zone = touches.find(({ object, distance: d }) => object.userData.zone && d - touches[0].distance < 0.004);
        return { nom: zone ? nomDeLaPiece(zone.object) : null, uv: null };
    }

    const lueurs = new Map(); // pièce => { voulue, actuelle }, de 0 à 1

    function eclairerPiece(nom, allumee) {
        lueurs.set(nom, { voulue: allumee ? 1 : 0, actuelle: lueurs.get(nom)?.actuelle ?? 0 });
    }

    /** Une image de plus du fondu des pièces survolées. */
    function avancerLesLueurs(temps) {
        const calme = sansMouvement();
        const battement = calme ? 0.5 : 0.5 + 0.5 * Math.sin(temps * LUEUR.vitesse);
        for (const [nom, lueur] of lueurs) {
            lueur.actuelle += (lueur.voulue - lueur.actuelle) * (calme ? 1 : 0.18);
            if (Math.abs(lueur.voulue - lueur.actuelle) < 0.01) lueur.actuelle = lueur.voulue;
            for (const objet of pieces[nom] ?? []) {
                objet.traverse(({ material }) => {
                    if (!material?.emissive) return;
                    material.emissive.setHex(lueur.actuelle ? LUEUR.couleur : 0);
                    material.emissiveIntensity = lueur.actuelle * (LUEUR.force + LUEUR.battement * battement);
                });
                if (objet.userData.zone) montrerLaZone(objet, portees[nom], lueur.actuelle);
            }
            if (!lueur.actuelle) lueurs.delete(nom);
        }
    }

    /** Allume cette pièce, et elle seule (null : aucune). */
    function designer(nom) {
        if (nom === survolee) return;
        if (survolee) eclairerPiece(survolee, false);
        if (nom) eclairerPiece(nom, true);
        survolee = nom;
    }

    function survoler(e) {
        const nom = e && selectionActive && e.pointerType !== 'touch' ? pieceSous(e).nom : null;
        designer(nom);
        const bord = canvas.getBoundingClientRect();
        surSurvol(nom, nom ? { x: e.clientX - bord.left, y: e.clientY - bord.top } : null);
    }

    const quitter = () => survoler(null);

    /** Mode Rendu : la biaude tourne toujours, mais ses pièces ne se choisissent plus. */
    function permettreLaSelection(active) {
        selectionActive = active;
        if (!active) quitter();
    }

    /* ---------------- Patchs et pins ---------------- */

    let aPoser = null; // le patch qui suit le pointeur, en attendant qu'on le pose
    let patchTenu = null; // le patch déjà posé qu'on fait glisser

    /** L'endroit de la biaude sous le pointeur, ou null à côté. */
    function surfaceSous(e) {
        const touche = sousLePointeur(e).find(({ object, face }) => face && object.parent !== patchs.groupe);
        if (!touche) return null;
        const versBiaude = pivot.matrixWorld.clone().invert();
        const normale = touche.face.normal.clone().transformDirection(touche.object.matrixWorld);
        if (normale.dot(rayon.ray.direction) > 0) normale.negate(); // toujours vers nous

        return { point: touche.point.clone().applyMatrix4(versBiaude), normale: normale.transformDirection(versBiaude) };
    }

    function ajouterUnPatch(id, image, reglages) {
        pieces[id] = [patchs.ajouter(id, image, reglages)];
    }

    function retirerUnPatch(id) {
        if (aPoser?.id === id) aPoser = null;
        if (survolee === id) survolee = null;
        patchs.retirer(id);
        delete pieces[id];
    }

    /** Le patch suit le pointeur jusqu'au prochain appui sur la biaude. */
    function commencerAPoser(id) {
        quitter();
        aPoser = { id, avant: patchs.endroit(id) };
        canvas.dataset.pose = '';
    }

    function suivreLePointeur(e) {
        const endroit = surfaceSous(e);
        if (endroit) patchs.placer(aPoser.id, endroit);
    }

    function poserIci(e) {
        const endroit = aPoser && surfaceSous(e);
        if (!endroit) return false; // à côté de la biaude : on la fait tourner
        const { id } = aPoser;
        finirDePoser();
        patchs.placer(id, endroit);
        surPose(id);

        return true;
    }

    function finirDePoser() {
        aPoser = null;
        delete canvas.dataset.pose;
    }

    /** On renonce : le patch revient où il était. Rend faux s'il n'était encore nulle part. */
    function annulerLaPose() {
        const { id, avant } = aPoser;
        finirDePoser();
        patchs.placer(id, avant);

        return avant !== null;
    }

    function prendreUnPatch(e) {
        const { nom } = selectionActive ? pieceSous(e) : {};
        if (pieces[nom]?.[0].parent !== patchs.groupe) return false;
        arreter();
        patchTenu = { id: nom, doigt: e.pointerId, x: e.clientX, y: e.clientY, bouge: false };

        return true;
    }

    function deplacerLePatch(e) {
        patchTenu.bouge ||= Math.hypot(e.clientX - patchTenu.x, e.clientY - patchTenu.y) > 4;
        const endroit = patchTenu.bouge && surfaceSous(e);
        if (endroit) patchs.placer(patchTenu.id, endroit);
    }

    const ecouteurs = {
        pointerdown: appuyer,
        pointermove: bouger,
        pointerup: relacher,
        pointercancel: relacher,
        pointerleave: quitter,
        wheel: zoomer,
        dblclick: recentrer,
        contextmenu: (e) => e.preventDefault(), // le clic droit déplace la vue
        keydown: clavier,
    };
    for (const [nom, action] of Object.entries(ecouteurs)) canvas.addEventListener(nom, action, { passive: false });

    /* ---------------- Affichage ---------------- */

    // Quand une bulle est ouverte, la biaude se décale pour ne pas être cachée.
    let decalage = { x: 0, y: 0, recul: 1 };
    let decalageVoulu = decalage;

    function decaler(x, y, recul) {
        decalageVoulu = { x, y, recul };
    }

    function mesurer() {
        const { clientWidth: largeur, clientHeight: hauteur } = cadre;
        if (!largeur || !hauteur) return;
        rendu.setSize(largeur, hauteur, false);
        camera.aspect = largeur / hauteur;
        camera.updateProjectionMatrix();
    }
    const observateur = new ResizeObserver(mesurer);
    observateur.observe(cadre);
    mesurer();

    function avancer() {
        const part = sansMouvement() ? 1 : 0.1;
        regard.lerp(regardVoulu, part);
        if (distanceVoulue !== null) {
            distance += (distanceVoulue - distance) * part;
            if (Math.abs(distanceVoulue - distance) < 0.005) distanceVoulue = null;
        }

        if (doigts.size) return;
        if (cible) {
            tour += (cible[0] - tour) * 0.12;
            bascule += (cible[1] - bascule) * 0.12;
            if (Math.abs(cible[0] - tour) + Math.abs(cible[1] - bascule) < 0.003) {
                [tour, bascule] = cible;
                cible = null;
            }
            return;
        }
        if (sansMouvement()) elanTour = elanBascule = 0;
        tour += elanTour;
        bascule += elanBascule;
        elanTour *= 0.92;
        elanBascule *= 0.92;
    }

    let image = 0;
    let detruite = false;

    function afficher(temps = 0) {
        image = requestAnimationFrame(afficher);
        avancer();
        avancerLesLueurs(temps);
        pivot.rotation.set(bascule, tour, 0);

        const part = sansMouvement() ? 1 : 0.15;
        decalage = {
            x: decalage.x + (decalageVoulu.x - decalage.x) * part,
            y: decalage.y + (decalageVoulu.y - decalage.y) * part,
            recul: decalage.recul + (decalageVoulu.recul - decalage.recul) * part,
        };
        const { clientWidth: largeur, clientHeight: hauteur } = cadre;
        camera.setViewOffset(largeur, hauteur, decalage.x, decalage.y, largeur, hauteur);

        const recul = distance * decalage.recul;
        camera.position.set(regard.x, regard.y + 0.15 + 0.06 * recul, regard.z + recul);
        camera.lookAt(regard);
        rendu.render(scene, camera);
    }
    afficher();

    /** On quitte la page : tout arrêter et rendre la mémoire de la carte graphique. */
    function detruire() {
        detruite = true;
        cancelAnimationFrame(image);
        observateur.disconnect();
        for (const [nom, action] of Object.entries(ecouteurs)) canvas.removeEventListener(nom, action);
        for (const texture of Object.values(textures)) texture.dispose();
        scene.traverse(({ geometry, material }) => {
            geometry?.dispose();
            material?.map?.dispose();
            material?.normalMap?.dispose();
            material?.dispose();
        });
        rendu.dispose();
    }

    return {
        charger,
        actualiser,
        allerALaVue,
        regarder,
        voirEnEntier,
        permettreLaSelection,
        designer,
        decaler,
        detruire,
        patchs: {
            ajouter: ajouterUnPatch,
            retirer: retirerUnPatch,
            regler: patchs.regler,
            placer: patchs.placer,
            endroit: patchs.endroit,
            commencerAPoser,
            annulerLaPose,
        },
    };
}

/** Visible, et dans rien de caché. */
function estAffiche(objet) {
    for (let o = objet; o; o = o.parent) if (!o.visible) return false;
    return true;
}

/** Un éclairage de studio : une lumière chaude en haut à gauche, un appoint froid à droite, un contre-jour. */
function eclairer(scene) {
    scene.add(new THREE.HemisphereLight(0xeef1f6, 0x2c3242, 0.62));

    const lumiere = (couleur, force, position) => {
        const source = new THREE.DirectionalLight(couleur, force);
        source.position.set(...position);
        scene.add(source);
        return source;
    };
    const principale = lumiere(0xfff0dc, 1.05, [-2.6, 4.2, 3.4]);
    lumiere(0xdce6ff, 0.38, [3.2, 1.2, 2.4]);
    lumiere(0xcfdcff, 0.55, [0.8, 2.6, -3.6]);

    principale.castShadow = true;
    principale.shadow.mapSize.set(2048, 2048);
    principale.shadow.bias = -0.0004;
    principale.shadow.normalBias = 0.025;
    Object.assign(principale.shadow.camera, { left: -1.6, right: 1.6, top: 1.6, bottom: -1.6, near: 0.5, far: 12 });

    scene.add(ombreAuSol());
}

/** Une ombre douce sous la biaude, pour qu'elle ne flotte pas. */
function ombreAuSol() {
    const canvas = creerCanvas([256, 256]);
    const dessin = canvas.getContext('2d');
    const degrade = dessin.createRadialGradient(128, 128, 0, 128, 128, 128);
    degrade.addColorStop(0, 'rgba(5, 8, 20, 0.55)');
    degrade.addColorStop(0.45, 'rgba(5, 8, 20, 0.3)');
    degrade.addColorStop(1, 'rgba(5, 8, 20, 0)');
    dessin.fillStyle = degrade;
    dessin.fillRect(0, 0, 256, 256);

    const ombre = new THREE.Mesh(
        new THREE.PlaneGeometry(1.5, 0.55),
        new THREE.MeshBasicMaterial({ map: new THREE.CanvasTexture(canvas), transparent: true, depthWrite: false, opacity: 0.62 }),
    );
    ombre.rotation.x = -Math.PI / 2;
    ombre.position.y = -0.97;
    ombre.renderOrder = -1;

    return ombre;
}
