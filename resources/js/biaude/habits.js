/*
 * Le dessin des autres tissus de la biaude : fanals, bandes des revers, poches,
 * zones grises et manches. Comme dans tissus.js, tout va dans des canvas posés ensuite sur
 * le modèle 3D (coutures.js, scene.js).
 */
import { creerCanvas, placerImage } from './tissus';

const NOIR = '#121314';

/** Place prise par le blason sur la poche. */
const PART_DU_BLASON = 0.84;

/** Le gris d'une tranche sans couleur, quand le reste de la manche en a une. */
export const GRIS_DE_LA_BLOUSE = '#8e8e8c';

/** Grain du tissu noir (dessiné une seule fois). */
let grain = null;

function peindreEnNoir(dessin, largeur, hauteur) {
    if (!grain) {
        grain = creerCanvas([256, 256]);
        const image = grain.getContext('2d').createImageData(256, 256);
        for (let i = 0; i < 256 * 256; i++) {
            const trame = ((i % 256) + Math.floor(i / 256)) % 3 ? 6 : -6;
            const gris = 128 + trame + (Math.random() - 0.5) * 14;
            image.data.set([gris, gris, gris, 26], i * 4);
        }
        grain.getContext('2d').putImageData(image, 0, 0);
    }
    dessin.fillStyle = NOIR;
    dessin.fillRect(0, 0, largeur, hauteur);
    dessin.fillStyle = dessin.createPattern(grain, 'repeat');
    dessin.fillRect(0, 0, largeur, hauteur);
}

/** Fanal : noir, avec une image au choix. `position` = angle autour du bras, `rotation` = celle de l'image, en degrés. */
export function dessinerFanal(canvas, image, { taille, position, rotation = 0 }) {
    const dessin = canvas.getContext('2d');
    const { width: largeur, height: hauteur } = canvas;
    peindreEnNoir(dessin, largeur, hauteur);

    // Surpiqûre du bas.
    dessin.strokeStyle = 'rgba(255, 255, 255, 0.1)';
    dessin.lineWidth = 3;
    dessin.setLineDash([10, 8]);
    dessin.beginPath();
    dessin.moveTo(0, hauteur - 14);
    dessin.lineTo(largeur, hauteur - 14);
    dessin.stroke();
    dessin.setLineDash([]);

    if (!image) return;
    const l = Math.min(largeur * 0.45, (hauteur * 0.72 * taille * image.width) / (100 * image.height));
    const h = (l * image.height) / image.width;
    dessin.save();
    dessin.translate(largeur * (0.5 + position / 360), hauteur * 0.42);
    dessin.rotate((rotation * Math.PI) / 180);
    dessin.drawImage(image, -l / 2, -h / 2, l, h);
    dessin.restore();
}

/** Un revers aux couleurs de la bande. `cote` 0 : première couleur (côté cœur), 1 : deuxième. */
export function dessinerRevers(canvas, bande, cote) {
    const dessin = canvas.getContext('2d');
    const { width: largeur, height: hauteur } = canvas;
    if (!bande) return;

    const [premiere, deuxieme = premiere, lisere] = bande.couleurs;
    dessin.fillStyle = cote === 0 ? premiere : deuxieme;
    dessin.fillRect(0, 0, largeur, hauteur);
    if (bande.points) {
        dessin.fillStyle = bande.points;
        for (const [x, y] of [[64, 40], [192, 104], [64, 168], [192, 232]]) {
            dessin.beginPath();
            dessin.arc(x, y, 13, 0, Math.PI * 2);
            dessin.fill();
        }
    }
    if (lisere) {
        dessin.fillStyle = lisere;
        dessin.fillRect(0, 0, 40, hauteur);
        dessin.fillRect(largeur - 40, 0, 40, hauteur);
    }
}

/**
 * Une poche : son image, ou (en haut à gauche) le tissu noir et le blason de la
 * région, au milieu. Rend vrai si quelque chose est cousu dessus.
 */
export function dessinerPoche(canvas, image, cadrage, enNoir = false, blason = null) {
    const dessin = canvas.getContext('2d');
    const { width: largeur, height: hauteur } = canvas;
    dessin.clearRect(0, 0, largeur, hauteur);

    if (enNoir) peindreEnNoir(dessin, largeur, hauteur);
    if (image) {
        placerImage(dessin, image, cadrage, largeur, hauteur);
    } else if (blason) {
        // Grand, avec un liseré de tissu noir tout autour.
        const echelle = PART_DU_BLASON * Math.min(largeur / blason.width, hauteur / blason.height);
        const [l, h] = [blason.width * echelle, blason.height * echelle];
        dessin.drawImage(blason, (largeur - l) / 2, (hauteur - h) / 2, l, h);
    }

    return Boolean(enNoir || image);
}

/** Une zone grise : une image, sinon une couleur unie, sinon rien (rend faux). */
export function dessinerZone(canvas, image, { couleur, cadrage }) {
    const dessin = canvas.getContext('2d');
    const { width: largeur, height: hauteur } = canvas;
    dessin.clearRect(0, 0, largeur, hauteur);
    if (image) {
        placerImage(dessin, image, cadrage, largeur, hauteur);
    } else {
        dessin.fillStyle = couleur ?? GRIS_DE_LA_BLOUSE;
        dessin.fillRect(0, 0, largeur, hauteur);
    }

    return Boolean(image || couleur);
}

/**
 * Une manche, de l'épaule (haut du canvas) au poignet. `coupes` : où elle est
 * découpée, entre 0 et 1. Une tranche a une `couleur`, une `image` ou rien.
 * `posees` : les images posées par-dessus, sur la manche dépliée.
 * Rend faux si la manche est toute grise.
 */
export function dessinerManche(canvas, coupes, tranches, posees) {
    if (!posees.length && !tranches.some((t) => t.couleur || t.image)) return false;

    const dessin = canvas.getContext('2d');
    const { width: largeur, height: hauteur } = canvas;
    const bords = [0, ...coupes, 1].map((b) => Math.round(b * hauteur));
    tranches.forEach(({ couleur, image }, i) => {
        const haut = bords[i];
        const h = bords[i + 1] - haut;
        dessin.fillStyle = couleur ?? GRIS_DE_LA_BLOUSE;
        dessin.fillRect(0, haut, largeur, h);
        if (!image) return;

        // L'image se répète autour du bras ; une image entière au milieu, sur le dessus.
        const l = Math.max(8, (h * image.width) / image.height);
        dessin.save();
        dessin.beginPath();
        dessin.rect(0, haut, largeur, h);
        dessin.clip();
        const depart = largeur / 2 - l / 2;
        for (let x = depart - Math.ceil(depart / l) * l; x < largeur; x += l) dessin.drawImage(image, x, haut, l, h);
        dessin.restore();
    });

    for (const { image, bras, tour, taille, rotation } of posees) {
        const l = (taille / 100) * hauteur;
        const h = (l * image.height) / image.width;
        // Trois fois : une image à cheval sur la couture continue de l'autre côté.
        for (const decalage of [-largeur, 0, largeur]) {
            dessin.save();
            dessin.translate(tour * largeur + decalage, bras * hauteur);
            dessin.rotate((rotation * Math.PI) / 180);
            dessin.drawImage(image, -l / 2, -h / 2, l, h);
            dessin.restore();
        }
    }

    return true;
}
