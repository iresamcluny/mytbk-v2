/*
 * Un texte brodé, dessiné dans un canvas : fil satiné, contour foncé, ombre.
 * Il se pose ensuite sur la biaude comme un patch.
 */
import { creerCanvas } from './tissus';

/** Nom affiché => police (les libres sont servies par le site : polices.js). */
export const POLICES_BRODEES = {
    UnifrakturMaguntia: 'Gothique',
    Bronco: 'Western (buque)',
    Forte: 'Pinceau (fam’s)',
    Pacifico: 'Manuscrite ronde',
    'Great Vibes': 'Calligraphie',
    Oswald: 'Bâton',
    Rye: 'Saloon',
};

const CORPS = 160; // hauteur des lettres, en pixels
const LARGEUR_MAX = 2048;

/** Mélange une couleur #rrggbb avec du noir (0) ou du blanc (255). */
function meler(couleur, vers, part) {
    const composantes = [1, 3, 5].map((i) => parseInt(couleur.slice(i, i + 2), 16));

    return `rgb(${composantes.map((c) => Math.round(c + (vers - c) * part)).join(',')})`;
}

/** @param {{texte: string, police: string, fil: string, ecusson: boolean, fond: string}} choix */
export async function broder({ texte, police, fil, ecusson, fond }) {
    const lettres = `${CORPS}px "${police}"`;
    await document.fonts.load(lettres, texte).catch(() => {}); // sinon, la police du navigateur

    const marge = ecusson ? 70 : 28;
    const mesure = creerCanvas([1, 1]).getContext('2d');
    mesure.font = lettres;
    const l = Math.ceil(mesure.measureText(texte).width) + marge * 2;
    const h = Math.round(CORPS * 1.5) + marge * 2 - 40;
    const echelle = Math.min(1, LARGEUR_MAX / l);
    const taille = [Math.round(l * echelle), Math.round(h * echelle)];
    const fonce = meler(fil, 0, 0.5);
    const clair = meler(fil, 255, 0.45);

    const canvas = creerCanvas(taille);
    const dessin = canvas.getContext('2d');
    dessin.scale(echelle, echelle);
    if (ecusson) dessinerLEcusson(dessin, l, h, fond, fonce);

    const ecrire = (g, comment) => {
        g.font = lettres;
        g.textAlign = 'center';
        g.textBaseline = 'middle';
        g[comment](texte, l / 2, h / 2 + CORPS * 0.04);
    };
    dessin.shadowColor = 'rgba(0,0,0,0.45)';
    dessin.shadowBlur = 10;
    dessin.shadowOffsetY = 5;
    dessin.lineJoin = 'round';
    dessin.lineWidth = 10;
    dessin.strokeStyle = fonce;
    ecrire(dessin, 'strokeText');
    dessin.shadowColor = 'transparent';
    dessin.fillStyle = fil;
    ecrire(dessin, 'fillText');

    // Les points : des traits obliques serrés, clairs et foncés, seulement sur les lettres.
    const points = creerCanvas(taille);
    const g = points.getContext('2d');
    g.scale(echelle, echelle);
    ecrire(g, 'fillText');
    g.globalCompositeOperation = 'source-in';
    const traits = creerCanvas(taille);
    const t = traits.getContext('2d');
    t.scale(echelle, echelle);
    t.lineWidth = 2.2;
    for (let i = 0, x = -h; x < l + h; i++, x += 5) {
        t.strokeStyle = i % 2 ? clair : fonce;
        t.globalAlpha = i % 2 ? 0.55 : 0.35;
        t.beginPath();
        t.moveTo(x, 0);
        t.lineTo(x + h * 0.55, h);
        t.stroke();
    }
    g.setTransform(1, 0, 0, 1, 0, 0);
    g.drawImage(traits, 0, 0);
    dessin.setTransform(1, 0, 0, 1, 0, 0);
    dessin.drawImage(points, 0, 0);

    return canvas;
}

/** Un écusson de tissu, avec sa couture. */
function dessinerLEcusson(dessin, l, h, fond, couture) {
    const cadre = (retrait, rayon) => {
        dessin.beginPath();
        dessin.roundRect(retrait, retrait, l - retrait * 2, h - retrait * 2, rayon);
    };
    dessin.fillStyle = fond;
    cadre(8, h * 0.32);
    dessin.fill();
    dessin.lineWidth = 10;
    dessin.strokeStyle = couture;
    dessin.setLineDash([14, 9]);
    cadre(22, h * 0.26);
    dessin.stroke();
    dessin.setLineDash([]);
}
