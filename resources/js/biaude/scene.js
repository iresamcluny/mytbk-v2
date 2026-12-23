/*
 * La scène 3D : la blouse, la lumière, la caméra, et les gestes (glisser pour
 * tourner, molette ou deux doigts pour zoomer, flèches du clavier). Elle ne
 * connaît rien de la page : elle prévient par `surSurvol` et `surChoix`.
 */
import * as THREE from 'three';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';
import { creerCol, creerMoutarde, creerRallonge, creerZados } from './geometrie';

const TOUR = Math.PI * 2;
const DISTANCE = { depart: 4.6, mini: 2.4, maxi: 8 };

/** Vues proposées sous la biaude : tour et bascule, en degrés. */
export const VUES = [
    { nom: 'Face', tour: 0, bascule: 0 },
    { nom: 'Trois-quarts', tour: 45, bascule: 0 },
    { nom: 'Profil', tour: 90, bascule: 0 },
    { nom: 'Dos', tour: 180, bascule: 0 },
    { nom: 'Dessus', tour: 0, bascule: 90 },
    { nom: 'Dessous', tour: 0, bascule: -90 },
];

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
 * @param {Object<string, HTMLCanvasElement>} tissus canvas de chaque pièce (moutarde, zados, col, rallonge)
 * @param {{sansMouvement: () => boolean, surSurvol: Function, surChoix: Function}} options
 */
export function creerScene(canvas, tissus, { sansMouvement, surSurvol, surChoix }) {
    const cadre = canvas.parentElement;
    const rendu = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true });
    rendu.setPixelRatio(Math.min(window.devicePixelRatio, 2));
    rendu.outputEncoding = THREE.sRGBEncoding;
    rendu.shadowMap.enabled = true;
    rendu.shadowMap.type = THREE.PCFSoftShadowMap;
    rendu.setClearColor(0, 0); // transparent : le fond vient du CSS

    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(30, 1, 0.1, 50);
    eclairer(scene);

    const pivot = new THREE.Group();
    pivot.position.y = -0.15;
    scene.add(pivot);

    const textures = {};
    for (const [nom, tissu] of Object.entries(tissus)) {
        textures[nom] = new THREE.CanvasTexture(tissu);
        textures[nom].encoding = THREE.sRGBEncoding;
        textures[nom].anisotropy = 8;
    }

    const pieces = {}; // nom => objet 3D, une fois le modèle chargé
    const visibles = {}; // nom => la pièce est-elle portée ?

    /* ---------------- Chargement du modèle ---------------- */

    async function charger(adresse, surProgres) {
        const { scene: blouse } = await new Promise((reussi, rate) => {
            new GLTFLoader().load(adresse, reussi, ({ loaded }) => surProgres(loaded), rate);
        });
        if (detruite) return;

        blouse.traverse((objet) => {
            if (!objet.isMesh) return;
            objet.castShadow = true;
            if (objet.material.map) objet.material.map.anisotropy = rendu.capabilities.getMaxAnisotropy();
        });

        // Les pièces se calculent sur une blouse droite ; la boucle d'affichage la retourne ensuite.
        pivot.rotation.set(0, 0, 0);
        pivot.add(blouse);
        pivot.updateMatrixWorld(true);
        pieces.moutarde = creerMoutarde(blouse, textures.moutarde);
        pieces.zados = creerZados(blouse, textures.zados);
        pieces.rallonge = creerRallonge(blouse, textures.rallonge);
        pieces.col = creerCol(blouse, textures.col); // s'ajoute lui-même, à côté du col du modèle
        blouse.add(pieces.moutarde, pieces.zados, pieces.rallonge);
        for (const nom in pieces) pieces[nom].visible = visibles[nom] ?? true;

        // Centrée, et à l'échelle de la vue.
        const boite = new THREE.Box3().setFromObject(blouse);
        const taille = boite.getSize(new THREE.Vector3());
        const echelle = Math.min(1.85 / taille.y, 2.9 / taille.x);
        blouse.scale.setScalar(echelle);
        blouse.position.copy(boite.getCenter(new THREE.Vector3())).multiplyScalar(-echelle);
    }

    /** Le canvas d'une pièce a changé. `portee` : faux si le PG l'a retirée. */
    function actualiser(nom, portee) {
        textures[nom].needsUpdate = true;
        visibles[nom] = portee;
        if (pieces[nom]) pieces[nom].visible = portee;
    }

    /* ---------------- Rotation, zoom ---------------- */

    let tour = 0;
    let bascule = 0;
    let elanTour = 0;
    let elanBascule = 0;
    let distance = DISTANCE.depart;
    let cible = null; // vue demandée : on y va en douceur
    let selectionActive = true;

    function arreter() {
        cible = null;
        elanTour = elanBascule = 0;
    }

    function allerALaVue({ tour: t, bascule: b }) {
        arreter();
        cible = [parLePlusCourt(enRadians(t), tour), parLePlusCourt(enRadians(b), bascule)];
        if (sansMouvement()) {
            [tour, bascule] = cible;
            cible = null;
        }
    }

    const doigts = new Map(); // pointeurs posés => dernière position
    let depart = null; // position du premier appui : un appui sans glisser est un clic
    let pincement = null; // zoom à deux doigts

    const ecartDesDoigts = () => {
        const [a, b] = [...doigts.values()];
        return Math.hypot(a.x - b.x, a.y - b.y);
    };

    function appuyer(e) {
        canvas.setPointerCapture(e.pointerId);
        doigts.set(e.pointerId, { x: e.clientX, y: e.clientY });
        arreter();
        depart = doigts.size === 1 ? { x: e.clientX, y: e.clientY } : null;
        pincement = doigts.size === 2 ? { ecart: ecartDesDoigts(), distance } : null;
    }

    function bouger(e) {
        const avant = doigts.get(e.pointerId);
        if (!avant) {
            survoler(e);
            return;
        }
        doigts.set(e.pointerId, { x: e.clientX, y: e.clientY });
        if (pincement) {
            distance = bornerDistance((pincement.distance * pincement.ecart) / Math.max(1, ecartDesDoigts()));
            return;
        }
        elanTour = (e.clientX - avant.x) * 0.01;
        elanBascule = (e.clientY - avant.y) * 0.01;
        tour += elanTour;
        bascule += elanBascule;
    }

    function relacher(e) {
        doigts.delete(e.pointerId);
        if (doigts.size < 2) pincement = null;
        const immobile = depart && Math.hypot(e.clientX - depart.x, e.clientY - depart.y) < 6;
        if (e.type === 'pointerup' && immobile && selectionActive) {
            const nom = pieceSous(e);
            if (nom) surChoix(nom);
        }
        depart = null;
    }

    function zoomer(e) {
        e.preventDefault();
        distance = bornerDistance(distance * (1 + e.deltaY * 0.001));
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

    const estAffiche = (objet) => {
        for (let o = objet; o; o = o.parent) if (!o.visible) return false;
        return true;
    };

    function pieceSous(e) {
        const bord = canvas.getBoundingClientRect();
        const point = new THREE.Vector2(((e.clientX - bord.left) / bord.width) * 2 - 1, 1 - ((e.clientY - bord.top) / bord.height) * 2);
        rayon.setFromCamera(point, camera);
        const touche = rayon.intersectObject(pivot, true).find(({ object }) => estAffiche(object));
        for (let o = touche?.object; o; o = o.parent) {
            const nom = Object.keys(pieces).find((n) => pieces[n] === o);
            if (nom) return nom;
        }
        return null;
    }

    function eclairerPiece(nom, allumee) {
        pieces[nom]?.traverse(({ material }) => {
            if (!material) return;
            material.emissive.setHex(allumee ? 0xe9c063 : 0);
            material.emissiveIntensity = 0.28;
        });
    }

    function survoler(e) {
        const nom = e && selectionActive && e.pointerType !== 'touch' ? pieceSous(e) : null;
        if (nom !== survolee) {
            if (survolee) eclairerPiece(survolee, false);
            if (nom) eclairerPiece(nom, true);
            survolee = nom;
        }
        const bord = canvas.getBoundingClientRect();
        surSurvol(nom, nom ? { x: e.clientX - bord.left, y: e.clientY - bord.top } : null);
    }

    const quitter = () => survoler(null);

    /** Mode Rendu : la biaude tourne toujours, mais ses pièces ne se choisissent plus. */
    function permettreLaSelection(active) {
        selectionActive = active;
        if (!active) quitter();
    }

    const ecouteurs = {
        pointerdown: appuyer,
        pointermove: bouger,
        pointerup: relacher,
        pointercancel: relacher,
        pointerleave: quitter,
        wheel: zoomer,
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

    function afficher() {
        image = requestAnimationFrame(afficher);
        avancer();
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
        camera.position.set(0, 0.06 * recul, recul);
        camera.lookAt(0, -0.15, 0);
        rendu.render(scene, camera);
    }
    afficher();

    /** On quitte la page : tout arrêter et rendre la mémoire de la carte graphique. */
    function detruire() {
        detruite = true;
        cancelAnimationFrame(image);
        observateur.disconnect();
        for (const [nom, action] of Object.entries(ecouteurs)) canvas.removeEventListener(nom, action);
        scene.traverse(({ geometry, material }) => {
            geometry?.dispose();
            material?.map?.dispose();
            material?.dispose();
        });
        rendu.dispose();
    }

    return { charger, actualiser, allerALaVue, permettreLaSelection, decaler, detruire };
}

function eclairer(scene) {
    scene.add(new THREE.HemisphereLight(0xf2f4f6, 0x3a3f44, 0.75));

    const principale = new THREE.DirectionalLight(0xffffff, 0.95);
    principale.position.set(2.5, 4, 3.5);
    principale.castShadow = true;
    principale.shadow.mapSize.set(1024, 1024);
    Object.assign(principale.shadow.camera, { left: -2, right: 2, top: 2, bottom: -2 });
    scene.add(principale);

    const arriere = new THREE.DirectionalLight(0xbfd4ff, 0.45);
    arriere.position.set(-3, 2, -3);
    scene.add(arriere);
}
