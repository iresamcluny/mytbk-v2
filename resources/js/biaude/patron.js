/*
 * La manche dépliée : son patron vu de l'extérieur, la tête de manche en haut
 * et le poignet en bas, le dessus du bras au milieu, la couture du dessous sur
 * les deux bords. Le dessin de la manche (habits.js) y est déformé pour en
 * prendre la forme.
 */
import { GRIS_DE_LA_BLOUSE } from './habits';

/** Part de la longueur prise par la cloche de la tête de manche ; aplatissement du tour, pour voir la manche en long. */
const CLOCHE = 0.24;
const APLATI = 0.62;

const COLONNES = 24;
const LIGNES = 30;
const OR = '#e9bc55';

/**
 * @param {{longueur: number, haut: number, poignet: number}} mesures longueur de la manche, tour en haut et au poignet
 * @returns vers : (tour, bras) => point du canvas ; depuis : l'inverse ; echelle : pixels par mètre
 */
export function tracerLePatron({ longueur, haut, poignet }, largeur, hauteur) {
    const [tourHaut, tourBas] = [haut * APLATI, poignet * APLATI];
    const echelle = Math.min((largeur * 0.92) / tourHaut, (hauteur * 0.84) / longueur);
    const margeHaut = (hauteur - longueur * echelle) / 2;
    const cloche = (tour) => (longueur * CLOCHE * (1 - Math.cos(2 * Math.PI * (tour - 0.5)))) / 2;
    const largeurA = (y) => tourHaut + ((tourBas - tourHaut) * y) / longueur;

    return {
        echelle,
        vers(tour, bras) {
            const y = cloche(tour) + bras * (longueur - cloche(tour));
            return [largeur / 2 + (tour - 0.5) * largeurA(y) * echelle, margeHaut + y * echelle];
        },
        depuis(x, y) {
            const enBas = (y - margeHaut) / echelle;
            const tour = Math.min(1, Math.max(0, 0.5 + (x - largeur / 2) / echelle / largeurA(enBas)));
            return [tour, (enBas - cloche(tour)) / (longueur - cloche(tour))];
        },
    };
}

/** Pose un triangle de l'image sur un triangle du canvas (transformation affine). */
function poserUnTriangle(dessin, image, source, cible) {
    const [[x0, y0], [x1, y1], [x2, y2]] = source;
    const diviseur = x0 * (y1 - y2) + x1 * (y2 - y0) + x2 * (y0 - y1);
    const coefficients = (i) => {
        const [v0, v1, v2] = cible.map((point) => point[i]);
        return [
            (v0 * (y1 - y2) + v1 * (y2 - y0) + v2 * (y0 - y1)) / diviseur,
            (v0 * (x2 - x1) + v1 * (x0 - x2) + v2 * (x1 - x0)) / diviseur,
            (v0 * (x1 * y2 - x2 * y1) + v1 * (x2 * y0 - x0 * y2) + v2 * (x0 * y1 - x1 * y0)) / diviseur,
        ];
    };
    const [a, c, e] = coefficients(0);
    const [b, d, f] = coefficients(1);
    // Un peu plus grand que nécessaire : pas de trait clair entre deux triangles.
    const milieu = [0, 1].map((i) => (cible[0][i] + cible[1][i] + cible[2][i]) / 3);
    dessin.save();
    dessin.beginPath();
    for (const point of cible) dessin.lineTo(...point.map((v, i) => v + (v - milieu[i]) * 0.06));
    dessin.clip();
    dessin.transform(a, b, c, d, e, f);
    dessin.drawImage(image, 0, 0);
    dessin.restore();
}

/**
 * @param {HTMLCanvasElement} canvas
 * @param {?HTMLCanvasElement} manche le dessin de la manche, ou null si elle est toute grise
 * @param {string} cote gauche ou droite : dit de quel côté est le devant
 * @param {?{bras, tour, taille, rotation, proportion}} choisie l'image à entourer
 */
export function dessinerLePatron(canvas, manche, mesures, cote, choisie) {
    const dessin = canvas.getContext('2d');
    const { width: largeur, height: hauteur } = canvas;
    dessin.clearRect(0, 0, largeur, hauteur);
    const patron = tracerLePatron(mesures, largeur, hauteur);

    const contour = new Path2D();
    for (let i = 0; i <= 48; i++) contour.lineTo(...patron.vers(i / 48, 0));
    for (let i = 48; i >= 0; i--) contour.lineTo(...patron.vers(i / 48, 1));
    contour.closePath();
    dessin.fillStyle = GRIS_DE_LA_BLOUSE;
    dessin.fill(contour);

    if (manche) {
        for (let l = 0; l < LIGNES; l++) {
            for (let c = 0; c < COLONNES; c++) {
                const coins = [[c, l], [c + 1, l], [c, l + 1], [c + 1, l + 1]].map(([i, j]) => [i / COLONNES, j / LIGNES]);
                for (const triangle of [[0, 1, 2], [1, 3, 2]]) {
                    const sommets = triangle.map((i) => coins[i]);
                    poserUnTriangle(dessin, manche, sommets.map(([u, v]) => [u * manche.width, v * manche.height]), sommets.map(([u, v]) => patron.vers(u, v)));
                }
            }
        }
    }

    dessin.strokeStyle = '#f3f1ea';
    dessin.lineWidth = 3;
    dessin.stroke(contour);
    dessin.setLineDash([10, 8]);
    dessin.strokeStyle = 'rgba(255, 255, 255, 0.45)';
    dessin.lineWidth = 1.5;
    dessin.beginPath();
    dessin.moveTo(...patron.vers(0.5, 0));
    dessin.lineTo(...patron.vers(0.5, 1));
    dessin.stroke();
    dessin.setLineDash([]);

    const taille = Math.round(largeur / 32);
    dessin.fillStyle = 'rgba(255, 255, 255, 0.9)';
    dessin.textAlign = 'center';
    dessin.font = `700 ${taille}px system-ui, sans-serif`;
    dessin.fillText(cote === 'gauche' ? 'DEVANT' : 'DOS', ...patron.vers(0.22, 0.3));
    dessin.fillText(cote === 'gauche' ? 'DOS' : 'DEVANT', ...patron.vers(0.78, 0.3));
    const [milieu, sommet] = patron.vers(0.5, 0);
    dessin.fillText('Épaule', milieu, sommet - 12);
    dessin.fillText('Poignet', milieu, patron.vers(0.5, 1)[1] + taille + 6);

    if (!choisie) return;
    const l = (choisie.taille / 100) * mesures.longueur * patron.echelle;
    const h = l * choisie.proportion;
    dessin.save();
    dessin.translate(...patron.vers(choisie.tour, choisie.bras));
    dessin.rotate((choisie.rotation * Math.PI) / 180);
    dessin.strokeStyle = OR;
    dessin.lineWidth = 4;
    dessin.strokeRect((-l * APLATI) / 2, -h / 2, l * APLATI, h);
    dessin.restore();
}
