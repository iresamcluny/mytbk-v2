/*
 * La scène 3D : la blouse, la lumière, la caméra, et les gestes (glisser pour
 * tourner, molette ou deux doigts pour zoomer, clic droit, Maj ou deux doigts
 * pour déplacer la vue, flèches du clavier). Elle ne
 * connaît rien de la page : elle prévient par `surSurvol`, `surChoix`, `surPose` et `surPrise`.
 */
import * as THREE from 'three';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';
import { couvrirPoche, creerBoutDeManche, creerFanal, creerPocheDroite, MARGE, MARGE_DU_BLASON, preparerManche, preparerRevers, trouverPartie } from './coutures';
import { creerGalons } from './galons';
import { creerCol, creerMoutarde, creerRallonge, creerZados } from './geometrie';
import { petitEcran, rendreMate } from './matieres';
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
    galon: [-35, 6, 2.6],
    galon_epaule: [-20, 40, 2.2],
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

/** La place que prend la biaude vue de face, manches comprises, avec un peu d'air (largeur et hauteur en mètres). */
const PLACE_DE_LA_BIAUDE = [1.75, 2.05];

const GESTES = ['pointerdown', 'pointermove', 'wheel', 'keydown'];

/** Jusqu'où l'on peut déplacer la vue : la biaude ne se perd pas hors de l'écran. */
const BORDS = new THREE.Box3(new THREE.Vector3(-1.2, -1.4, -2), new THREE.Vector3(1.2, 1.3, 2));

/** La pièce survolée s'allume en fondu doré, puis bat doucement. */
const LUEUR = { couleur: 0xe9bc55, force: 0.3, battement: 0.13, vitesse: 0.0045 };

/** Netteté du rendu : au plus 1,75 pixel par point, et 1,5 sur téléphone ou sur un très grand écran (l'œil ne voit pas la différence). */
const nettete = () => Math.min(window.devicePixelRatio, petitEcran() || window.innerWidth * window.innerHeight > 2e6 ? 1.5 : 1.75);

/** Un patch est collé à même le tissu : à moins de 1,2 cm près, c'est lui qu'on attrape. */
const PRISE_DU_PATCH = 0.012;

/** Un doigt arrêté depuis ce temps (en ms) ne lance plus la biaude. */
const PAUSE = 90;

/** Les images à partager : tour, en degrés ; `actuelle` garde l'angle de l'écran. */
export const POSES = { face: 0, trois_quarts: -35, dos: 180 };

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
 * @param {{sansMouvement: () => boolean, surSurvol: Function, surChoix: Function, surPose: Function, surPrise: Function}} options
 */
export function creerScene(canvas, tissus, { sansMouvement, surSurvol, surChoix, surPose, surPrise }) {
    const cadre = canvas.parentElement;
    const rendu = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true });
    rendu.outputEncoding = THREE.sRGBEncoding;
    rendu.shadowMap.enabled = true;
    rendu.shadowMap.type = THREE.PCFSoftShadowMap;
    rendu.shadowMap.autoUpdate = false; // la lumière ne bouge pas : recalculées seulement si la biaude change ou tourne
    rendu.setClearColor(0, 0); // transparent : le fond vient du CSS

    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(30, 1, 0.02, 50);
    const { lampes, socle } = eclairer(scene);

    const pivot = new THREE.Group();
    pivot.position.copy(CENTRE);
    scene.add(pivot);

    const textures = {};
    for (const [nom, tissu] of Object.entries(tissus)) {
        textures[nom] = new THREE.CanvasTexture(tissu);
        textures[nom].encoding = THREE.sRGBEncoding;
        textures[nom].anisotropy = 8;
    }

    let aRedessiner = true;
    const pieces = {}; // nom => ses objets 3D (à survoler et à choisir), une fois le modèle chargé
    const montrer = {}; // nom du tissu => comment le montrer ou le cacher
    const portees = { bouts: false }; // nom du tissu => est-il porté ?
    let galons = null; // une fois le modèle chargé
    let mannequin = null;
    let abbaye = null; // le décor, une fois demandé
    let decor = null; // l'heure du décor affiché, ou null
    let blouse = null;
    const galonsVoulus = new Map(); // id => { ruban, reglages }
    const patchs = creerPatchs(pivot, (objet) => estAffiche(objet) && !objet.userData.zone);

    /* ---------------- Chargement du modèle ---------------- */

    async function charger(adresse, surProgres) {
        const modele = await new Promise((reussi, rate) => {
            new GLTFLoader().load(adresse, reussi, ({ loaded }) => surProgres(loaded), rate);
        });
        if (detruite) return;
        blouse = modele.scene;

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

        galons = creerGalons(blouse, formes.pocheDroite, (cote) => pieces[cote === 'gauche' ? 'fanal_gauche' : 'fanal_droit']?.[0].visible ?? false);
        for (const [id, { ruban, reglages }] of galonsVoulus) poserUnGalon(id, ruban, reglages);
        redessiner();

        return formes;
    }

    /**
     * Les parties du modèle lui-même : fanals, poches, manches, revers, zones.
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
            const { tissu, proportion } = couvrirPoche(poche, textures[nom], nom === 'poche_haut_gauche' ? MARGE_DU_BLASON : MARGE);
            proportions[nom] = proportion;
            pieces[nom] = [poche];
            montrer[nom] = (oui) => (tissu.visible = oui);
        }
        if (pocheDroite) montrer.poche_droite = (oui) => (pocheDroite.visible = oui);

        const bouts = [];
        montrer.bouts = (oui) => bouts.forEach((bout) => (bout.visible = oui));
        for (const [manche, fanal, cote] of [['manche_gauche', 'fanal_gauche', 'gauche'], ['manche_droite', 'fanal_droit', 'droite']]) {
            const partie = trouverPartie(blouse, manche);
            if (!partie) continue;
            const epaulette = creerFanal(partie, textures[fanal], cote);
            pieces[fanal] = [epaulette];
            montrer[fanal] = (oui) => (epaulette.visible = oui);
            bouts.push(creerBoutDeManche(partie));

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

        return { proportions, manches, pocheDroite };
    }

    /** Le canvas d'une pièce a changé. `portee` : faux si le PG l'a retirée. */
    function actualiser(nom, portee) {
        if (textures[nom]) textures[nom].needsUpdate = true;
        const change = portees[nom] !== portee;
        portees[nom] = portee;
        montrer[nom]?.(portee);
        if (change && /^(fanal_|poche_droite)/.test(nom)) galons?.refaire();
        redessiner();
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
        entiere = true;
        regardVoulu.copy(CENTRE);
        const { largeur, hauteur } = mesures;
        const { haut, bas, gauche, droite } = marges;
        const x = (droite - gauche) / 2;
        if (mannequin?.estPorte()) {
            const cadrage = mannequin.cadrer(largeur, hauteur, [haut, bas]);
            regardVoulu.y = cadrage.y;
            distanceVoulue = cadrage.distance;
            decalageVoulu = { x, y: 0, recul: 1 };
            return;
        }
        const parMetre = 2 * Math.tan(enRadians(camera.fov) / 2);
        const [large, haute] = PLACE_DE_LA_BIAUDE.map((taille) => (taille * hauteur) / parMetre);
        distanceVoulue = Math.max(large / Math.max(80, largeur - gauche - droite), haute / Math.max(80, hauteur - haut - bas));
        decalageVoulu = { x, y: (bas - haut) / 2, recul: 1 };
    }

    /** On s'est approché d'une pièce : elle se met au milieu de la place libre, sans la dépasser. */
    function calerLaPiece() {
        const { hauteur } = mesures;
        const { haut, bas, gauche, droite } = marges;
        decalageVoulu = { x: (droite - gauche) / 2, y: (bas - haut) / 2, recul: Math.min(2.2, Math.max(1, (0.8 * hauteur) / Math.max(80, hauteur - haut - bas))) };
    }

    /** Ce que les boutons et la bulle couvrent sur chaque bord, en pixels : la biaude se cale dans le reste. */
    function laisserLibre(bords) {
        marges = bords;
        if (entiere) voirEnEntier();
        else calerLaPiece();
    }

    /** Tourne la biaude vers une pièce et s'en approche. */
    function regarder(nom) {
        const vue = REGARDS[nom] ?? regardDuGalon(nom);
        if (!vue || !pieces[nom]?.length) return;
        const [tourVoulu, basculeVoulue, d] = vue;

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
        entiere = false;
        calerLaPiece();
    }

    /** D'où regarder un galon : de l'autre côté s'il n'est qu'à droite. */
    function regardDuGalon(id) {
        const reglages = galonsVoulus.get(id)?.reglages;
        if (!reglages) return null;
        const [tourVoulu, ...reste] = reglages.place === 'epaule' ? REGARDS.galon_epaule : REGARDS.galon;
        return [reglages.cote === 'droite' ? -tourVoulu : tourVoulu, ...reste];
    }

    const doigts = new Map(); // pointeurs posés => dernière position
    let depart = null; // position du premier appui : un appui sans glisser est un clic
    let pincement = null; // zoom et déplacement à deux doigts
    let deplacement = null; // le pointeur qui déplace la vue (clic droit, ou Maj)
    let aDeuxDoigts = false; // pour ne rien ouvrir à la fin d'un zoom
    let dernierGeste = 0;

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
        aDeuxDoigts = doigts.size > 1;
        pincement = doigts.size === 2 ? { ecart: ecartDesDoigts(), distance, milieu: milieuDesDoigts() } : null;
    }

    function bouger(e) {
        if (patchTenu?.doigt === e.pointerId) {
            pointeur = e;
            return;
        }
        const avant = doigts.get(e.pointerId);
        if (!avant) {
            pointeur = e; // cherché une fois par image, pas à chaque mouvement
            return;
        }
        doigts.set(e.pointerId, { x: e.clientX, y: e.clientY });
        if (pincement) {
            const milieu = milieuDesDoigts();
            zoomerVers(milieu, (pincement.distance * pincement.ecart) / Math.max(1, ecartDesDoigts()));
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
        // Au doigt, un geste sur le côté fait surtout tourner : il ne penche presque pas la biaude.
        const deCote = depart && Math.abs(e.clientX - depart.x) > 1.6 * Math.abs(e.clientY - depart.y);
        if (e.pointerType === 'touch' && deCote) elanBascule *= 0.25;
        dernierGeste = performance.now();
        tour += elanTour;
        bascule += elanBascule;
    }

    function relacher(e) {
        if (patchTenu?.doigt === e.pointerId) {
            if (pointeur) suivreLePointeur();
            const { id } = patchTenu;
            patchTenu = null;
            surChoix(id);
            return;
        }
        doigts.delete(e.pointerId);
        if (doigts.size < 2) pincement = null;
        if (deplacement === e.pointerId) deplacement = null;
        if (aDeuxDoigts || performance.now() - dernierGeste > PAUSE) elanTour = elanBascule = 0;
        const immobile = depart && !aDeuxDoigts && Math.hypot(e.clientX - depart.x, e.clientY - depart.y) < 6;
        if (e.type === 'pointerup' && immobile && selectionActive) {
            const { nom, uv } = pieceSous(e);
            // Sur une manche colorée, on sait aussi à quelle hauteur du bras : 0 à l'épaule, 1 au poignet.
            quitter(); // la biaude va tourner : plus rien n'est survolé
            if (nom) surChoix(nom, portees[nom] && uv ? 1 - uv.y : null);
        }
        depart = null;
    }

    /** Zoome vers un point de l'écran : ce qu'il montre ne bouge pas. */
    function zoomerVers({ x, y }, distanceDemandee) {
        const voulue = bornerDistance(distanceDemandee);
        const bord = canvas.getBoundingClientRect();
        const part = 1 - voulue / distance;
        deplacerLaVue(-(x - bord.left - bord.width / 2 + decalage.x) * part, -(y - bord.top - bord.height / 2 + decalage.y) * part);
        distanceVoulue = null;
        distance = voulue;
        entiere = false;
    }

    function zoomer(e) {
        e.preventDefault();
        zoomerVers({ x: e.clientX, y: e.clientY }, distance * (1 + Math.max(-0.25, Math.min(0.25, e.deltaY * 0.0012))));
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
        const patch = touches.find(({ object, distance: d }) => object.parent === patchs.groupe && d - touches[0].distance < PRISE_DU_PATCH);
        if (patch) return { nom: nomDeLaPiece(patch.object), uv: null };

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

    let pointeur = null; // dernier mouvement de la souris, pas encore traité

    /** Chercher ce qu'il y a sous le pointeur coûte cher : au plus une fois par image. */
    function suivreLePointeur() {
        const e = pointeur;
        pointeur = null;
        if (patchTenu) deplacerLePatch(e);
        else if (aPoser) placerSousLePointeur(e);
        else survoler(e);
    }

    function survoler(e) {
        const nom = e && selectionActive && e.pointerType !== 'touch' ? pieceSous(e).nom : null;
        designer(nom);
        const bord = canvas.getBoundingClientRect();
        surSurvol(nom, nom ? { x: e.clientX - bord.left, y: e.clientY - bord.top } : null);
    }

    function quitter() {
        pointeur = null;
        survoler(null);
    }

    /** Mode Admirer : la biaude tourne toujours, mais ses pièces ne se choisissent plus. */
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

    function placerSousLePointeur(e) {
        const endroit = surfaceSous(e);
        if (!endroit) return;
        patchs.placer(aPoser.id, endroit);
        redessiner();
    }

    function poserIci(e) {
        const endroit = aPoser && surfaceSous(e);
        if (!endroit) return false; // à côté de la biaude : on la fait tourner
        const { id } = aPoser;
        finirDePoser();
        patchs.placer(id, endroit);
        redessiner();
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
        surPrise(nom);

        return true;
    }

    function deplacerLePatch(e) {
        patchTenu.bouge ||= Math.hypot(e.clientX - patchTenu.x, e.clientY - patchTenu.y) > 4;
        const endroit = patchTenu.bouge && surfaceSous(e);
        if (!endroit) return;
        patchs.placer(patchTenu.id, endroit);
        redessiner();
    }

    /* ---------------- Galons ---------------- */

    function poserUnGalon(id, ruban, reglages) {
        galonsVoulus.set(id, { ruban, reglages });
        if (galons) pieces[id] = galons.poser(id, ruban, reglages);
    }

    function retirerUnGalon(id) {
        if (survolee === id) survolee = null;
        galonsVoulus.delete(id);
        galons?.retirer(id);
        delete pieces[id];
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

    let mesures = { largeur: 1, hauteur: 1 };
    let marges = { haut: 0, bas: 0, gauche: 0, droite: 0 }; // ce que les boutons couvrent
    let entiere = true; // on montre toute la biaude, et non une pièce ou un zoom choisi
    let allegee = false; // appareil lent : moins net

    function mesurer() {
        const { clientWidth: largeur, clientHeight: hauteur } = cadre;
        if (!largeur || !hauteur) return;
        mesures = { largeur, hauteur };
        rendu.setPixelRatio(allegee ? Math.min(1, nettete()) : nettete());
        rendu.setSize(largeur, hauteur, false);
        camera.aspect = largeur / hauteur;
        camera.updateProjectionMatrix();
        redessiner();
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
    let vueDessinee = ''; // ce que montrait la dernière image
    let enPause = false; // pendant une vidéo, ou sous une autre fenêtre
    let enRealite = false; // réalité augmentée : la biaude seule, devant la caméra du téléphone
    let tourEnPlus = 0; // et l'angle du téléphone

    /*
     * On ne dessine que si quelque chose a changé : au repos, la carte graphique
     * se repose aussi (batterie, chaleur). Les mouvements de la vue se voient
     * tout seuls ; tout autre changement passe par `redessiner`.
     */
    function redessiner() {
        aRedessiner = true;
    }

    function afficher(temps = 0) {
        image = requestAnimationFrame(afficher);
        if (enPause) return;
        if (pointeur) suivreLePointeur();
        avancer();
        const enLueur = lueurs.size > 0;
        avancerLesLueurs(temps);
        const tourVu = tour + tourEnPlus;
        pivot.rotation.set(bascule, tourVu, 0);

        const part = sansMouvement() ? 1 : 0.15;
        decalage = {
            x: decalage.x + (decalageVoulu.x - decalage.x) * part,
            y: decalage.y + (decalageVoulu.y - decalage.y) * part,
            recul: decalage.recul + (decalageVoulu.recul - decalage.recul) * part,
        };
        const { largeur, hauteur } = mesures;
        const recul = distance * decalage.recul;

        if (aRedessiner && mannequin?.estPorte()) mannequin.habiller();
        mannequin?.avancer(temps, tourVu);
        const enMouvement = mannequin?.bouge(temps) ?? false;
        const vue = [tourVu, bascule, recul, decalage.x / 100, decalage.y / 100, ...regard.toArray()].map((v) => v.toFixed(4)).join();
        if (vue === vueDessinee && !aRedessiner && !enLueur && !enMouvement) return;
        const aTourne = !vueDessinee.startsWith(vue.split(',', 2).join());
        rendu.shadowMap.needsUpdate = aRedessiner || aTourne || (enMouvement && mannequin.ombreARefaire());
        vueDessinee = vue;
        aRedessiner = false;

        camera.setViewOffset(largeur, hauteur, decalage.x, decalage.y, largeur, hauteur);
        reculer(recul, regard);
        dessiner();
    }

    /** La caméra, à cette distance du point qu'elle regarde. */
    function reculer(recul, { x, y, z }) {
        camera.position.set(x, y + 0.15 + 0.06 * recul, z + recul);
        camera.lookAt(x, y, z);
    }

    function dessiner() {
        if (decor !== null && !selectionActive && !enRealite) abbaye.dessiner(camera);
        else rendu.render(scene, camera);
    }
    afficher();

    /* ---------------- Images et vidéo ---------------- */

    /**
     * Dessine la biaude à une autre taille, sans toucher à la vue de l'écran, et
     * rend le canvas de la scène (fond transparent) : à recopier tout de suite.
     */
    function poser({ largeur, hauteur, tour: tourVoulu, bascule: basculeVoulue, regard: vise, distance: d }) {
        pivot.rotation.set(basculeVoulue, tourVoulu, 0);
        camera.clearViewOffset();
        rendu.setPixelRatio(1);
        rendu.setSize(largeur, hauteur, false);
        camera.aspect = largeur / hauteur;
        camera.updateProjectionMatrix();
        reculer(d, vise);
        rendu.shadowMap.needsUpdate = true;
        dessiner();

        return canvas;
    }

    /** De quoi cadrer la biaude, ou le mannequin s'il la porte, dans une image de cette taille. */
    function cadrerPour(largeur, hauteur, d, sansElle) {
        if (!mannequin?.estPorte() || sansElle) return { vise: CENTRE.clone(), d };
        const cadre = mannequin.cadrer(largeur, hauteur, [40, 150]);
        return { vise: CENTRE.clone().setY(cadre.y), d: cadre.distance };
    }

    /**
     * Une image de la biaude. `pose` : une clé de POSES, ou `actuelle`. `seule` :
     * sans le mannequin (fiche). `recopier(canvas)` est appelé avant de remettre la vue.
     */
    function photographier({ largeur, hauteur, pose, seule = false, enHauteur = false }, recopier) {
        const prendre = () => {
            const actuelle = !(pose in POSES);
            let { vise, d } = actuelle ? { vise: regard.clone(), d: distance } : cadrerPour(largeur, hauteur, 4.4, seule);
            if (enHauteur) {
                // Fond d'écran : la place de l'heure en haut.
                d *= mannequin?.estPorte() ? 1.1 : 1.62;
                vise.y += d * 0.035;
            }
            recopier(poser({ largeur, hauteur, tour: actuelle ? tour + tourEnPlus : enRadians(POSES[pose]), bascule: actuelle ? bascule : 0.04, regard: vise, distance: d }));
        };
        if (seule && mannequin) mannequin.sansLui(prendre);
        else prendre();
        reprendre();
    }

    /** Une image de la vidéo : `part` du tour complet, de 0 à 1. */
    function filmer({ largeur, hauteur, part, temps }) {
        enPause = true;
        mannequin?.filmer(true);
        const angle = part * TOUR;
        mannequin?.avancer(temps, angle);
        const { vise, d } = cadrerPour(largeur, hauteur, 4.5, false);

        return poser({ largeur, hauteur, tour: angle, bascule: 0.05, regard: vise, distance: d });
    }

    /** La vue de l'écran revient comme avant. */
    function reprendre() {
        enPause = false;
        mannequin?.filmer(false);
        mesurer();
    }

    /* ---------------- Mannequin et décor ---------------- */

    async function porterLaBiaude(oui) {
        if (!oui) {
            mannequin?.retirer(selectionActive);
            voirEnEntier();
            return;
        }
        if (!blouse) return;
        const { creerMannequin } = await import('./mannequin');
        if (detruite) return;
        mannequin ??= creerMannequin({
            scene,
            rendu,
            pivot,
            blouse,
            socle,
            rallongePortee: () => portees.rallonge,
            sansMouvement,
            alleger: () => {
                allegee = true;
                mesurer();
            },
        });
        await mannequin.porter();
        if (selectionActive || enRealite) mannequin.retirer(true); // déjà parti ailleurs, le temps du téléchargement
        else if (mannequin.estPorte()) voirEnEntier();
    }

    /** Le décor à cette heure (0 : jour, 1 : coucher de soleil, 2 : nuit), ou null pour le fond de la page. */
    async function mettreLeDecor(heure) {
        if (heure !== null && !abbaye) {
            const { creerAbbaye } = await import('./abbaye');
            abbaye = creerAbbaye({ scene, rendu, pivot, sol: blouse.position.y + pivot.position.y, lampes, sansMouvement });
        }
        if (heure !== null) abbaye.changerLHeure(heure);
        decor = heure;
    }

    /** Une minute sans rien toucher, et le mannequin se calme : tout geste le réveille. */
    const reveiller = () => mannequin?.reveiller();
    for (const nom of GESTES) window.addEventListener(nom, reveiller, { passive: true, capture: true });

    /** On quitte la page : tout arrêter et rendre la mémoire de la carte graphique. */
    function detruire() {
        detruite = true;
        cancelAnimationFrame(image);
        observateur.disconnect();
        for (const [nom, action] of Object.entries(ecouteurs)) canvas.removeEventListener(nom, action);
        for (const nom of GESTES) window.removeEventListener(nom, reveiller, { capture: true });
        for (const texture of Object.values(textures)) texture.dispose();
        mannequin?.detruire();
        scene.traverse(({ geometry, material }) => {
            geometry?.dispose();
            for (const matiere of [material ?? []].flat()) {
                matiere.map?.dispose();
                matiere.normalMap?.dispose();
                matiere.dispose();
            }
        });
        rendu.dispose();
    }

    /** La même action, puis une nouvelle image. */
    const puisRedessiner = (action) => (...valeurs) => {
        redessiner();
        return action(...valeurs);
    };

    return {
        charger,
        actualiser,
        allerALaVue,
        regarder,
        voirEnEntier,
        permettreLaSelection,
        designer,
        laisserLibre,
        /** En réalité augmentée, la biaude tourne avec le téléphone (en radians). */
        realiteAugmentee: puisRedessiner((oui) => {
            enRealite = oui;
            if (oui) mannequin?.retirer(true);
            tourEnPlus = 0;
        }),
        tournerAvecLeTelephone: (angle) => (tourEnPlus = angle),
        photographier,
        filmer,
        reprendre,
        mannequin: {
            porter: puisRedessiner(porterLaBiaude),
            marcher: (oui) => mannequin?.marcher(oui),
            peutMarcher: () => mannequin?.peutMarcher() ?? true,
            estPorte: () => mannequin?.estPorte() ?? false,
        },
        mettreLeDecor: async (heure) => {
            await mettreLeDecor(heure);
            redessiner();
        },
        detruire,
        patchs: {
            ajouter: puisRedessiner(ajouterUnPatch),
            retirer: puisRedessiner(retirerUnPatch),
            regler: puisRedessiner(patchs.regler),
            placer: puisRedessiner(patchs.placer),
            changerLImage: puisRedessiner(patchs.changerLImage),
            endroit: patchs.endroit,
            commencerAPoser,
            annulerLaPose: puisRedessiner(annulerLaPose),
        },
        galons: {
            poser: puisRedessiner(poserUnGalon),
            retirer: puisRedessiner(retirerUnGalon),
        },
    };
}

/** Visible, et dans rien de caché. */
function estAffiche(objet) {
    for (let o = objet; o; o = o.parent) if (!o.visible) return false;
    return true;
}

/** Un éclairage de studio : une lumière chaude en haut à gauche, un appoint froid à droite, un contre-jour. Rend les lumières et l'ombre au sol. */
function eclairer(scene) {
    const lumiere = (couleur, force, position) => {
        const source = new THREE.DirectionalLight(couleur, force);
        source.position.set(...position);
        scene.add(source);
        return source;
    };
    const ambiance = new THREE.HemisphereLight(0xeef1f6, 0x2c3242, 0.62);
    scene.add(ambiance);
    const principale = lumiere(0xfff0dc, 1.05, [-2.6, 4.2, 3.4]);
    const douce = lumiere(0xdce6ff, 0.38, [3.2, 1.2, 2.4]);
    const contreJour = lumiere(0xcfdcff, 0.55, [0.8, 2.6, -3.6]);

    principale.castShadow = true;
    const finesse = petitEcran() ? 1024 : 2048;
    principale.shadow.mapSize.set(finesse, finesse);
    principale.shadow.bias = -0.0004;
    principale.shadow.normalBias = 0.025;
    Object.assign(principale.shadow.camera, { left: -1.6, right: 1.6, top: 1.6, bottom: -1.6, near: 0.5, far: 12 });

    const socle = ombreAuSol();
    scene.add(socle);

    return { lampes: [ambiance, principale, douce, contreJour], socle };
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
