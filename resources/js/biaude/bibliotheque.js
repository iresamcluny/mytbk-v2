/*
 * La bibliothèque de patchs et de pins : des dessins faits ici, sans droits à
 * demander. Certains suivent la biaude (fam's, bande).
 */
import { dessinerDrapeau } from './drapeaux';
import { creerCanvas } from './tissus';

const COTE = 512;
const MILIEU = COTE / 2;
const NOIR = '#1b1b1d';
const OR = '#e9bc55';
const BLEU = '#1f3f8f';
const NUIT = '#151c2b';

function disque(g, fond, bord) {
    g.beginPath();
    g.arc(MILIEU, MILIEU, COTE * 0.46, 0, 7);
    g.fillStyle = fond;
    g.fill();
    g.lineWidth = COTE * 0.035;
    g.strokeStyle = bord;
    g.stroke();
    g.setLineDash([COTE * 0.03, COTE * 0.02]);
    g.lineWidth = COTE * 0.012;
    g.strokeStyle = 'rgba(255,255,255,0.55)';
    g.beginPath();
    g.arc(MILIEU, MILIEU, COTE * 0.41, 0, 7);
    g.stroke();
    g.setLineDash([]);
}

const drapeau = (cle) => (g) => {
    const cadre = [COTE * 0.06, COTE * 0.2, COTE * 0.88, COTE * 0.6, COTE * 0.05];
    g.save();
    g.beginPath();
    g.roundRect(...cadre);
    g.clip();
    g.translate(cadre[0], cadre[1]);
    dessinerDrapeau(g, cle, cadre[2], cadre[3]);
    g.restore();
    g.lineWidth = COTE * 0.03;
    g.strokeStyle = NOIR;
    g.beginPath();
    g.roundRect(...cadre);
    g.stroke();
};

function etoile(g) {
    g.beginPath();
    for (let i = 0; i < 10; i++) {
        const angle = -Math.PI / 2 + (i * Math.PI) / 5;
        const rayon = COTE * (i % 2 ? 0.2 : 0.46);
        g.lineTo(MILIEU + Math.cos(angle) * rayon, MILIEU + Math.sin(angle) * rayon);
    }
    g.closePath();
    const metal = g.createLinearGradient(0, 0, COTE, COTE);
    metal.addColorStop(0, '#ffe9a3');
    metal.addColorStop(0.5, OR);
    metal.addColorStop(1, '#a87a1e');
    g.fillStyle = metal;
    g.fill();
    g.lineWidth = COTE * 0.02;
    g.strokeStyle = '#7a5512';
    g.stroke();
}

function coeur(g) {
    const s = COTE;
    g.beginPath();
    g.moveTo(s / 2, s * 0.86);
    g.bezierCurveTo(s * 0.05, s * 0.55, s * 0.1, s * 0.12, s / 2, s * 0.32);
    g.bezierCurveTo(s * 0.9, s * 0.12, s * 0.95, s * 0.55, s / 2, s * 0.86);
    g.fillStyle = '#d6262f';
    g.fill();
    g.lineWidth = s * 0.03;
    g.strokeStyle = '#7d1218';
    g.stroke();
}

function eclair(g) {
    disque(g, NUIT, OR);
    g.beginPath();
    for (const [x, y] of [[0.58, 0.12], [0.3, 0.55], [0.48, 0.55], [0.4, 0.88], [0.72, 0.42], [0.53, 0.42]]) g.lineTo(x * COTE, y * COTE);
    g.closePath();
    g.fillStyle = '#f0c419';
    g.fill();
}

function fleurDeLys(g) {
    disque(g, BLEU, OR);
    g.fillStyle = OR;
    g.save();
    g.translate(MILIEU, MILIEU);
    g.beginPath();
    g.moveTo(0, -150);
    g.bezierCurveTo(45, -95, 45, -20, 10, 40);
    g.lineTo(-10, 40);
    g.bezierCurveTo(-45, -20, -45, -95, 0, -150);
    g.fill();
    for (const c of [-1, 1]) {
        g.beginPath();
        g.moveTo(c * 12, 30);
        g.bezierCurveTo(c * 40, -40, c * 150, -60, c * 140, 20);
        g.bezierCurveTo(c * 130, 50, c * 95, 40, c * 100, 10);
        g.bezierCurveTo(c * 70, 30, c * 50, 40, c * 20, 60);
        g.fill();
    }
    g.fillRect(-80, 40, 160, 26);
    g.beginPath();
    g.moveTo(-25, 66);
    g.lineTo(25, 66);
    g.lineTo(10, 140);
    g.lineTo(-10, 140);
    g.fill();
    g.restore();
}

function monFams(g, { fams }) {
    disque(g, NUIT, NOIR);
    const texte = fams.trim() || '?';
    let corps = COTE * 0.34;
    do {
        g.font = `900 ${corps}px Georgia, serif`;
        corps -= 8;
    } while (g.measureText(texte).width > COTE * 0.7 && corps > 40);
    g.fillStyle = OR;
    g.textAlign = 'center';
    g.textBaseline = 'middle';
    g.fillText(texte, MILIEU, MILIEU + corps * 0.05);
}

function maBande(g, { couleurs }) {
    const [a = '#8d949a', b = a] = couleurs;
    const rond = () => {
        g.beginPath();
        g.arc(MILIEU, MILIEU, COTE * 0.46, 0, 7);
    };
    g.save();
    rond();
    g.clip();
    g.fillStyle = a;
    g.fillRect(0, 0, MILIEU, COTE);
    g.fillStyle = b;
    g.fillRect(MILIEU, 0, MILIEU, COTE);
    g.restore();
    g.lineWidth = COTE * 0.035;
    g.strokeStyle = NOIR;
    rond();
    g.stroke();
}

function cluny(g) {
    const s = COTE;
    g.beginPath();
    g.moveTo(s * 0.5, s * 0.06);
    g.lineTo(s * 0.9, s * 0.2);
    g.lineTo(s * 0.9, s * 0.55);
    g.quadraticCurveTo(s * 0.9, s * 0.82, s * 0.5, s * 0.95);
    g.quadraticCurveTo(s * 0.1, s * 0.82, s * 0.1, s * 0.55);
    g.lineTo(s * 0.1, s * 0.2);
    g.closePath();
    g.fillStyle = BLEU;
    g.fill();
    g.lineWidth = s * 0.035;
    g.strokeStyle = OR;
    g.stroke();
    g.font = `italic 900 ${s * 0.36}px Georgia, serif`;
    g.fillStyle = OR;
    g.textAlign = 'center';
    g.textBaseline = 'middle';
    g.fillText('CL', MILIEU, MILIEU);
}

/** Dans l'ordre affiché. `suit` : le dessin change avec la fam's ou la bande. */
export const MODELES = [
    { nom: 'France', genre: 'patch', dessiner: drapeau('fr') },
    { nom: 'Europe', genre: 'patch', dessiner: drapeau('eu') },
    { nom: '10%/15%', genre: 'patch', dessiner: drapeau('arc_en_ciel') },
    { nom: 'Étoile', genre: 'pin', dessiner: etoile },
    { nom: 'Cœur', genre: 'patch', dessiner: coeur },
    { nom: 'Éclair', genre: 'patch', dessiner: eclair },
    { nom: 'Fleur de lys', genre: 'patch', dessiner: fleurDeLys },
    { nom: 'Ma fam’s', genre: 'patch', suit: true, dessiner: monFams },
    { nom: 'Ma bande', genre: 'patch', suit: true, dessiner: maBande },
    { nom: 'CL', genre: 'patch', dessiner: cluny },
];

/** @param {{fams: string, couleurs: string[]}} biaude ce que suivent « Ma fam's » et « Ma bande » */
export function dessinerLeModele({ dessiner }, biaude) {
    const canvas = creerCanvas([COTE, COTE]);
    dessiner(canvas.getContext('2d'), biaude);

    return canvas;
}
