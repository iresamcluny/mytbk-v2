/*
 * Les tissus cousus sur la biaude, dessinés dans des canvas : moutarde (buque
 * et fam's), zados, col de prom's, rallonge (les autres : habits.js). Ces canvas sont ensuite posés sur
 * le modèle 3D (scene.js) et recopiés dans les aperçus de la page.
 */

export const TAILLES = {
    moutarde: [1040, 200],
    zados: [1024, 1797], // même forme que la plaque du dos (geometrie.js, ZADOS)
    col: [2048, 236],
    rallonge: [2048, 890],
    fanal_gauche: [1024, 512],
    fanal_droit: [1024, 512],
    revers_gauche: [256, 256],
    revers_droit: [256, 256],
    // Les poches, les manches et les zones prennent la forme du modèle, une fois chargé (donnerSaForme).
    poche_haut_gauche: [512, 512],
    poche_haut_droite: [512, 512],
    poche_bas_gauche: [512, 512],
    poche_bas_droite: [512, 512],
    manche_gauche: [512, 1024],
    manche_droite: [512, 1024],
    zone_depucelage: [1024, 1024],
    zone_dos_gauche: [1024, 1024],
    zone_dos_droit: [1024, 1024],
    zone_pectoral_gauche: [1024, 1024],
    zone_pectoral_droit: [1024, 1024],
    zone_devant_gauche: [1024, 1024],
    zone_devant_droit: [1024, 1024],
};

export function creerCanvas([largeur, hauteur]) {
    const canvas = document.createElement('canvas');
    canvas.width = largeur;
    canvas.height = hauteur;

    return canvas;
}

/** Donne au canvas la forme de sa pièce (hauteur ÷ largeur), sans dépasser 2048 pixels de haut. */
export function donnerSaForme(canvas, forme) {
    canvas.width = Math.round(Math.min(canvas.width, 2048 / forme));
    canvas.height = Math.round(canvas.width * forme);
}

/** Trame légère du tissu de la moutarde (dessinée une seule fois). */
let trame = null;

function trameDuTissu() {
    if (trame) return trame;

    const [largeur, hauteur] = TAILLES.moutarde;
    trame = creerCanvas(TAILLES.moutarde);
    const dessin = trame.getContext('2d');
    const image = dessin.createImageData(largeur, hauteur);
    for (let i = 0; i < largeur * hauteur; i++) {
        const x = i % largeur;
        const y = Math.floor(i / largeur);
        const gris = 128 + ((x + y) % 4 < 2 ? 10 : -10) + (Math.random() - 0.5) * 16;
        image.data.set([gris, gris, gris, 30], i * 4);
    }
    dessin.putImageData(image, 0, 0);

    return trame;
}

/** Choisit la police, réduite si le texte est trop large. */
function ajusterLaPolice(dessin, texte, police, largeurMax, taille) {
    dessin.font = `${taille}px "${police}"`;
    const largeur = dessin.measureText(texte).width;
    if (largeur > largeurMax) dessin.font = `${(taille * largeurMax) / largeur}px "${police}"`;
}

/** Rectangle jaune : la buque à gauche, la fam's à droite. */
export function dessinerMoutarde(canvas, { buque, fams, policeBuque, policeFams, tailleBuque, tailleFams }) {
    const dessin = canvas.getContext('2d');
    const { width: largeur, height: hauteur } = canvas;

    dessin.fillStyle = '#e9c063';
    dessin.fillRect(0, 0, largeur, hauteur);
    dessin.drawImage(trameDuTissu(), 0, 0);

    // Couture.
    dessin.strokeStyle = 'rgba(120, 90, 30, 0.55)';
    dessin.lineWidth = 2;
    dessin.setLineDash([9, 6]);
    dessin.strokeRect(10, 10, largeur - 20, hauteur - 20);
    dessin.setLineDash([]);

    dessin.fillStyle = '#16130f';
    dessin.textBaseline = 'middle';
    dessin.textAlign = 'left';
    ajusterLaPolice(dessin, buque.trim(), policeBuque, largeur * 0.6, (hauteur * 0.62 * tailleBuque) / 100);
    dessin.fillText(buque.trim(), largeur * 0.035, hauteur * 0.53);
    dessin.textAlign = 'right';
    ajusterLaPolice(dessin, fams.trim(), policeFams, largeur * 0.3, (hauteur * 0.58 * tailleFams) / 100);
    dessin.fillText(fams.trim(), largeur * 0.965, hauteur * 0.52);
}

/** Pose une image dans un tissu : « remplir » recadre, « ajuster » la montre entière, « etirer » la déforme. */
export function placerImage(dessin, image, cadrage, largeur, hauteur) {
    if (cadrage === 'etirer') {
        dessin.drawImage(image, 0, 0, largeur, hauteur);
        return;
    }
    const echelles = [largeur / image.width, hauteur / image.height];
    const echelle = cadrage === 'ajuster' ? Math.min(...echelles) : Math.max(...echelles);
    const l = image.width * echelle;
    const h = image.height * echelle;
    dessin.drawImage(image, (largeur - l) / 2, (hauteur - h) / 2, l, h);
}

export function dessinerZados(canvas, image, cadrage) {
    const dessin = canvas.getContext('2d');
    dessin.clearRect(0, 0, canvas.width, canvas.height);
    if (image) placerImage(dessin, image, cadrage, canvas.width, canvas.height);
}

/**
 * Bande (col ou rallonge) : l'image remplit la bande, sans ses marges blanches
 * ou transparentes. `rogne` = part retirée en plus en haut et en bas.
 */
export function dessinerBande(canvas, image, rogne = 0) {
    const dessin = canvas.getContext('2d');
    dessin.clearRect(0, 0, canvas.width, canvas.height);
    if (!image) return;

    const { x, y, largeur, hauteur } = sansMarges(image);
    const retrait = Math.round(hauteur * rogne);
    dessin.drawImage(image, x, y + retrait, largeur, hauteur - 2 * retrait, 0, 0, canvas.width, canvas.height);
}

/** La partie utile d'une image : on retire les lignes et colonnes vides (blanches ou transparentes) des bords. */
function sansMarges(image) {
    const { width: largeur, height: hauteur } = image;
    const canvas = creerCanvas([largeur, hauteur]);
    const dessin = canvas.getContext('2d');
    dessin.drawImage(image, 0, 0);
    const pixels = dessin.getImageData(0, 0, largeur, hauteur).data;

    const estVide = (x, y) => {
        const p = (y * largeur + x) * 4;
        return pixels[p + 3] < 20 || (pixels[p] > 235 && pixels[p + 1] > 235 && pixels[p + 2] > 235);
    };
    const ligneVide = (y) => {
        let vides = 0;
        for (let x = 0; x < largeur; x++) if (estVide(x, y)) vides++;
        return vides > largeur * 0.9;
    };
    const colonneVide = (x) => {
        let vides = 0;
        for (let y = 0; y < hauteur; y++) if (estVide(x, y)) vides++;
        return vides > hauteur * 0.9;
    };

    let haut = 0;
    let bas = hauteur - 1;
    let gauche = 0;
    let droite = largeur - 1;
    while (haut < bas && ligneVide(haut)) haut++;
    while (bas > haut && ligneVide(bas)) bas--;
    while (gauche < droite && colonneVide(gauche)) gauche++;
    while (droite > gauche && colonneVide(droite)) droite--;

    return { x: gauche, y: haut, largeur: droite - gauche + 1, hauteur: bas - haut + 1 };
}

/** Une image importée, réduite si elle est plus grande que nécessaire (rend un canvas). */
export function alleger(image, coteMax = 1024) {
    const echelle = Math.min(1, coteMax / Math.max(image.width, image.height));
    const canvas = creerCanvas([Math.max(1, Math.round(image.width * echelle)), Math.max(1, Math.round(image.height * echelle))]);
    canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);

    return canvas;
}

/** Fait tourner une image d'un quart de tour (rend un canvas). */
export function pivoter(image) {
    const canvas = creerCanvas([image.height, image.width]);
    const dessin = canvas.getContext('2d');
    dessin.translate(canvas.width, 0);
    dessin.rotate(Math.PI / 2);
    dessin.drawImage(image, 0, 0);

    return canvas;
}

/** L'image en miroir : la gauche passe à droite (rend un canvas). */
export function retourner(image) {
    const canvas = creerCanvas([image.width, image.height]);
    const dessin = canvas.getContext('2d');
    dessin.translate(canvas.width, 0);
    dessin.scale(-1, 1);
    dessin.drawImage(image, 0, 0);

    return canvas;
}

/** Recopie un tissu, en petit, dans le canvas d'aperçu de la page. */
export function copierDansLApercu(tissu, apercu, reduction = 4) {
    if (!apercu) return; // visionneuse : pas de bulle, donc pas d'aperçu
    apercu.width = tissu.width / reduction;
    apercu.height = tissu.height / reduction;
    apercu.getContext('2d').drawImage(tissu, 0, 0, apercu.width, apercu.height);
}
